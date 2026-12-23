<?php

declare(strict_types=1);

namespace Maradigma\Support;

/**
 * Cleans the booking choices a visitor sends before they reach the external API.
 *
 * The API prices and validates everything again. This class only keeps the known
 * fields with the expected types, and leaves out what is empty or malformed, so the
 * quote and the booking always describe the same selection.
 */
final class BookingSelection
{
    public const TYPE_HOURLY = 'hourly';
    public const TYPE_TICKETS = 'ticketed_departure';

    private const MAX_PASSENGERS = 500;
    private const MAX_PASSENGER_EXTRAS = 50;
    private const MAX_TICKET_LINES = 50;
    private const MAX_DISCOUNT_CODE_LENGTH = 64;

    /**
     * Fields for GET /booking/service-price: party, discount code, menus and hours.
     *
     * @param array<mixed> $params Visitor payload.
     * @return array<string,int|string>
     */
    public static function quoteFields(array $params): array
    {
        $fields = [];

        foreach (['pax', 'pax_children'] as $key) {
            $value = self::integer($params[$key] ?? null, 0, self::MAX_PASSENGERS);
            if ($value !== null) {
                $fields[$key] = $value;
            }
        }

        $discountCode = self::discountCode($params['discount_code'] ?? null);
        if ($discountCode !== '') {
            $fields['discount_code'] = $discountCode;
        }

        $choices = self::passengerChoices($params['passenger_choices'] ?? null);
        if ($choices !== []) {
            // The query string takes the menus as JSON text.
            $fields['passenger_choices'] = (string) \json_encode($choices);
        }

        return $fields + self::hourlyFields($params);
    }

    /**
     * Fields to add to booking[...] in POST /booking/online.
     *
     * A ticketed departure carries its own passengers and prices, and the API refuses
     * it with a discount code or menus, so those are left out.
     *
     * @param array<mixed> $params Visitor payload.
     * @return array<string,mixed>
     */
    public static function bookingFields(array $params): array
    {
        if (self::isTicketBooking($params)) {
            return [
                'reservation_type' => self::TYPE_TICKETS,
                'ticket_selection' => self::ticketSelection($params['ticket_selection'] ?? null) ?? [],
            ];
        }

        $fields = [];
        $discountCode = self::discountCode($params['discount_code'] ?? null);
        if ($discountCode !== '') {
            $fields['discount_code'] = $discountCode;
        }

        $choices = self::passengerChoices($params['passenger_choices'] ?? null);
        if ($choices !== []) {
            $fields['passenger_choices'] = $choices;
        }

        return $fields + self::hourlyFields($params);
    }

    /** @param array<mixed> $params Visitor payload. */
    public static function isTicketBooking(array $params): bool
    {
        return ($params['reservation_type'] ?? null) === self::TYPE_TICKETS;
    }

    public static function discountCode(mixed $raw): string
    {
        if (!\is_string($raw) && !\is_int($raw)) {
            return '';
        }

        $code = \trim((string) \preg_replace('/[\x00-\x1F\x7F<>]+/', '', (string) $raw));

        return \strlen($code) <= self::MAX_DISCOUNT_CODE_LENGTH ? $code : '';
    }

    /**
     * Menu chosen by each passenger, by catalogue extra ID.
     *
     * @return array<int,list<array{type:string,position:int,option:int}>>
     */
    public static function passengerChoices(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }

        $clean = [];
        foreach ($raw as $extraId => $rows) {
            $extraId = self::integer($extraId, 1);
            if ($extraId === null || !\is_array($rows) || \count($clean) >= self::MAX_PASSENGER_EXTRAS) {
                continue;
            }

            $choices = [];
            foreach ($rows as $row) {
                if (!\is_array($row)) {
                    continue;
                }

                $type = $row['type'] ?? null;
                $position = self::integer($row['position'] ?? null, 1, self::MAX_PASSENGERS);
                $option = self::integer($row['option'] ?? null, 1);
                if (!\in_array($type, ['adult', 'child'], true) || $position === null || $option === null) {
                    continue;
                }

                $choices[$type . ':' . $position] = ['type' => $type, 'position' => $position, 'option' => $option];
            }

            if ($choices !== []) {
                $clean[$extraId] = \array_values($choices);
            }
        }

        return $clean;
    }

    /**
     * Departure and tickets for the ticket quote and booking.
     *
     * @return array<string,mixed>|null Null when the selection is incomplete.
     */
    public static function ticketSelection(mixed $raw): ?array
    {
        if (!\is_array($raw)) {
            return null;
        }

        $group = self::integer($raw['id_group'] ?? null, 1);
        $boat = self::integer($raw['id_group_item'] ?? null, 1);
        $departure = self::integer($raw['id_departure_template'] ?? null, 1);
        $date = self::date($raw['service_date'] ?? null);
        if ($group === null || $boat === null || $departure === null || $date === null) {
            return null;
        }

        $lines = [];
        foreach (\is_array($raw['lines'] ?? null) ? $raw['lines'] : [] as $row) {
            if (!\is_array($row) || \count($lines) >= self::MAX_TICKET_LINES) {
                continue;
            }

            $ticketType = self::integer($row['id_ticket_type'] ?? null, 1);
            $quantity = self::integer($row['quantity'] ?? null, 1, self::MAX_PASSENGERS);
            if ($ticketType === null || $quantity === null) {
                continue;
            }

            $line = ['id_ticket_type' => $ticketType, 'quantity' => $quantity];
            $participants = self::integer($row['participants'] ?? null, 1, self::MAX_PASSENGERS);
            if ($participants !== null) {
                $line['participants'] = $participants;
            }
            $lines[] = $line;
        }
        if ($lines === []) {
            return null;
        }

        $selection = [
            'id_group' => $group,
            'id_group_item' => $boat,
            'id_departure_template' => $departure,
            'service_date' => $date,
            'currency' => \is_string($raw['currency'] ?? null) && \preg_match('/^[A-Za-z]{3}$/', $raw['currency']) === 1
                ? \strtoupper($raw['currency'])
                : 'EUR',
            'occurrence_version' => self::integer($raw['occurrence_version'] ?? null, 0) ?? 0,
            'lines' => $lines,
        ];

        $occurrence = self::integer($raw['id_occurrence'] ?? null, 1);
        if ($occurrence !== null) {
            $selection['id_occurrence'] = $occurrence;
        }

        $key = $raw['idempotency_key'] ?? null;
        if (\is_string($key) && \preg_match('/^[A-Za-z0-9._:-]{16,64}$/', $key) === 1) {
            $selection['idempotency_key'] = $key;
        }

        return $selection;
    }

    /**
     * First step of POST /booking/online for a ticket quote. It creates nothing and returns
     * the amount to charge, which the ticket quote lacks: some extras are mandatory.
     *
     * @param array<string,mixed> $selection Clean ticket selection.
     * @param array<mixed>        $quote     Result of the ticket quote.
     * @return array<string,mixed>
     */
    public static function ticketTotalsRequest(array $selection, array $quote, string $returnUrl): array
    {
        return [
            'step' => 1,
            'return_url_after_payment' => $returnUrl,
            'booking' => [
                'execute' => '0',
                'id_group' => (string) ($selection['id_group'] ?? ''),
                'id_group_item' => (string) ($selection['id_group_item'] ?? ''),
                'date_start' => (string) ($selection['service_date'] ?? ''),
                'date_end' => (string) ($selection['service_date'] ?? ''),
                'time_start' => (string) ($quote['time_start'] ?? ''),
                'time_end' => (string) ($quote['time_end'] ?? ''),
                'pax' => (string) ($quote['pax'] ?? ''),
                'pax_children' => (string) ($quote['pax_children'] ?? ''),
                'reservation_type' => self::TYPE_TICKETS,
                'ticket_selection' => $selection,
            ],
        ];
    }

    /**
     * Amounts of a ticket booking: whole, to pay online now and to pay later.
     *
     * @param array<mixed> $response Response of the first booking step.
     * @return array{total:array<string,float>,now:array<string,float>,later:array<string,float>}|null
     */
    public static function ticketTotals(array $response): ?array
    {
        $result = $response['result'] ?? null;
        $summary = \is_array($result) ? ($result['summary_booking'] ?? null) : null;
        if (!\is_array($summary)) {
            return null;
        }

        $totals = [];
        $sources = ['total' => 'summary_with_additionals', 'now' => 'summary_prepaid', 'later' => 'summary_prepaid_pending'];
        foreach ($sources as $name => $source) {
            $amounts = $summary[$source] ?? null;
            if (!\is_array($amounts) || !\is_numeric($amounts['total'] ?? null)) {
                return null;
            }

            foreach (['base', 'vat', 'total', 'vat_percent'] as $key) {
                $totals[$name][$key] = \is_numeric($amounts[$key] ?? null) ? (float) $amounts[$key] : 0.0;
            }
        }

        return $totals;
    }

    /**
     * Keeps the departure fields the booking window shows. The API board also returns
     * the owner company and how many bookings each departure has.
     *
     * @param array<mixed> $departures
     * @return list<array<string,mixed>>
     */
    public static function publicDepartures(array $departures): array
    {
        $keep = \array_flip([
            'service_date',
            'id_group',
            'id_group_item',
            'id_departure_template',
            'id_occurrence',
            'occurrence_version',
            'occurrence_status',
            'time_start',
            'time_end',
            'capacity_kind',
            'configured_pricing_mode',
            'available_units',
            'is_full',
            'ticket_types',
        ]);

        $clean = [];
        foreach ($departures as $departure) {
            if (\is_array($departure)) {
                $clean[] = \array_intersect_key($departure, $keep);
            }
        }

        return $clean;
    }

    public static function date(mixed $raw): ?string
    {
        if (!\is_string($raw) || \preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $parts) !== 1) {
            return null;
        }

        return \checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $raw : null;
    }

    /**
     * @param array<mixed> $params
     * @return array<string,int|string>
     */
    private static function hourlyFields(array $params): array
    {
        if (($params['reservation_type'] ?? null) !== self::TYPE_HOURLY) {
            return [];
        }

        $fields = ['reservation_type' => self::TYPE_HOURLY];
        $duration = self::integer($params['duration_minutes'] ?? null, 1, 1440);
        if ($duration !== null) {
            $fields['duration_minutes'] = $duration;
        }

        foreach (['time_start', 'time_end'] as $key) {
            $time = $params[$key] ?? null;
            if (\is_string($time) && \preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1) {
                $fields[$key] = $time;
            }
        }

        return $fields;
    }

    private static function integer(mixed $raw, int $min, int $max = PHP_INT_MAX): ?int
    {
        if (!\is_int($raw) && !\is_string($raw)) {
            return null;
        }

        $value = \filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return $value === false ? null : $value;
    }
}
