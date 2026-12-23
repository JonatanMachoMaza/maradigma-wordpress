<?php

declare(strict_types=1);

namespace Maradigma\Tests\Unit\Support;

use Maradigma\Support\BookingSelection;
use PHPUnit\Framework\TestCase;

final class BookingSelectionTest extends TestCase
{
    private const CHOICES = ['22' => [
        ['type' => 'adult', 'position' => 1, 'option' => 11],
        ['type' => 'child', 'position' => '1', 'option' => '12'],
    ]];

    public function testQuoteKeepsPartyDiscountMenusAndHours(): void
    {
        $fields = BookingSelection::quoteFields([
            'pax' => 4,
            'pax_children' => '1',
            'discount_code' => ' SUMMER10 ',
            'passenger_choices' => self::CHOICES,
            'reservation_type' => 'hourly',
            'duration_minutes' => 120,
            'time_start' => '10:00',
            'time_end' => '12:00',
            'id_customer' => 7,
        ]);

        self::assertSame([
            'pax' => 4,
            'pax_children' => 1,
            'discount_code' => 'SUMMER10',
            'passenger_choices' => '{"22":[{"type":"adult","position":1,"option":11},{"type":"child","position":1,"option":12}]}',
            'reservation_type' => 'hourly',
            'duration_minutes' => 120,
            'time_start' => '10:00',
            'time_end' => '12:00',
        ], $fields);
    }

    public function testQuoteLeavesOutEmptyAndMalformedValues(): void
    {
        self::assertSame([], BookingSelection::quoteFields([
            'pax' => ['4'],
            'pax_children' => -1,
            'discount_code' => '  ',
            'passenger_choices' => ['x' => [['type' => 'adult']], '22' => [['type' => 'pet', 'position' => 1, 'option' => 1], 'text']],
            'reservation_type' => 'full_day',
            'duration_minutes' => 120,
        ]));
        self::assertSame(['reservation_type' => 'hourly'], BookingSelection::quoteFields([
            'reservation_type' => 'hourly',
            'duration_minutes' => 5000,
            'time_start' => '25:00',
            'time_end' => ['12:00'],
        ]));
        self::assertSame('', BookingSelection::discountCode(str_repeat('A', 65)));
    }

    public function testBookingSendsMenusAsNestedFields(): void
    {
        self::assertSame([
            'discount_code' => 'SUMMER10',
            'passenger_choices' => [22 => [
                ['type' => 'adult', 'position' => 1, 'option' => 11],
                ['type' => 'child', 'position' => 1, 'option' => 12],
            ]],
        ], BookingSelection::bookingFields(['discount_code' => 'SUMMER10', 'passenger_choices' => self::CHOICES]));
    }

    public function testTicketBookingNeverCarriesDiscountOrMenus(): void
    {
        $fields = BookingSelection::bookingFields([
            'reservation_type' => 'ticketed_departure',
            'discount_code' => 'SUMMER10',
            'passenger_choices' => self::CHOICES,
            'ticket_selection' => self::ticket(),
        ]);

        self::assertSame(['reservation_type', 'ticket_selection'], array_keys($fields));
        self::assertSame([['id_ticket_type' => 1, 'quantity' => 2]], $fields['ticket_selection']['lines']);
    }

    public function testTicketSelectionIsCleaned(): void
    {
        $selection = BookingSelection::ticketSelection(self::ticket() + ['id_tenant' => 9, 'price' => 1]);

        self::assertSame([
            'id_group' => 2,
            'id_group_item' => 2978,
            'id_departure_template' => 5,
            'service_date' => '2027-06-01',
            'currency' => 'EUR',
            'occurrence_version' => 3,
            'lines' => [['id_ticket_type' => 1, 'quantity' => 2]],
            'id_occurrence' => 8,
            'idempotency_key' => 'wp-0123456789abcdef',
        ], $selection);

        self::assertNull(BookingSelection::ticketSelection(['lines' => []] + self::ticket()));
        self::assertNull(BookingSelection::ticketSelection(['service_date' => '2027-02-30'] + self::ticket()));
        self::assertNull(BookingSelection::ticketSelection('text'));
        self::assertArrayNotHasKey('idempotency_key', (array) BookingSelection::ticketSelection(['idempotency_key' => 'short'] + self::ticket()));
    }

    public function testTicketTotalsComeFromTheFirstBookingStep(): void
    {
        $selection = (array) BookingSelection::ticketSelection(self::ticket());
        $request = BookingSelection::ticketTotalsRequest(
            $selection,
            ['time_start' => '11:00', 'time_end' => '13:00', 'pax' => 2, 'pax_children' => 0],
            'https://example.com/'
        );
        self::assertSame(1, $request['step']);
        self::assertSame('0', $request['booking']['execute']);
        self::assertSame(['2027-06-01', '11:00', '2'], [
            $request['booking']['date_end'],
            $request['booking']['time_start'],
            $request['booking']['pax'],
        ]);
        self::assertSame($selection, $request['booking']['ticket_selection']);

        $amounts = ['base' => 243.4, 'vat' => '51.12', 'total' => 294.52, 'vat_percent' => 21.0025, 'pformat' => []];
        $summary = ['summary_with_additionals' => $amounts, 'summary_prepaid' => $amounts, 'summary_prepaid_pending' => ['total' => 0]];
        $totals = BookingSelection::ticketTotals(['status' => 'success', 'result' => ['summary_booking' => $summary]]);
        self::assertSame(['base' => 243.4, 'vat' => 51.12, 'total' => 294.52, 'vat_percent' => 21.0025], $totals['total'] ?? null);
        self::assertSame(0.0, $totals['later']['total'] ?? null);

        unset($summary['summary_prepaid']);
        self::assertNull(BookingSelection::ticketTotals(['result' => ['summary_booking' => $summary]]));
        self::assertNull(BookingSelection::ticketTotals(['status' => 'error']));
    }

    public function testDeparturesHideInternalFields(): void
    {
        self::assertSame(
            [['service_date' => '2027-06-01', 'available_units' => 4]],
            BookingSelection::publicDepartures([
                ['service_date' => '2027-06-01', 'id_tenant_owner' => 30, 'booking_count' => 2, 'held_units' => 1, 'available_units' => 4],
                'text',
            ])
        );
    }

    /** @return array<string,mixed> */
    private static function ticket(): array
    {
        return [
            'id_group' => 2,
            'id_group_item' => 2978,
            'id_departure_template' => 5,
            'id_occurrence' => 8,
            'service_date' => '2027-06-01',
            'currency' => 'eur',
            'occurrence_version' => 3,
            'idempotency_key' => 'wp-0123456789abcdef',
            'lines' => [
                ['id_ticket_type' => 1, 'quantity' => 2],
                ['id_ticket_type' => 2, 'quantity' => 0],
            ],
        ];
    }
}
