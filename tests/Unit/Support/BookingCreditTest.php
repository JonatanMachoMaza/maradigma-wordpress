<?php

declare(strict_types=1);

namespace Maradigma\Tests\Unit\Support;

use Maradigma\Support\BookingCredit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingCreditTest extends TestCase
{
    #[DataProvider('languages')]
    public function testLinksToTheSpanishSiteOnlyForSpanish(string $language, string $url): void
    {
        self::assertSame(
            '<a href="' . $url . '" target="_blank" rel="nofollow noopener">Maradigma</a>',
            BookingCredit::link($language)
        );
    }

    /**
     * @return iterable<string,array{string,string}>
     */
    public static function languages(): iterable
    {
        yield 'Spanish' => ['es', 'https://maradigma.com/es/'];
        yield 'Spanish locale' => ['es_ES', 'https://maradigma.com/es/'];
        yield 'Spanish regional slug' => ['ES-mx', 'https://maradigma.com/es/'];
        yield 'English' => ['en', 'https://maradigma.com/en/'];
        yield 'Catalan' => ['ca', 'https://maradigma.com/en/'];
        yield 'Estonian is not Spanish' => ['est', 'https://maradigma.com/en/'];
        yield 'Unknown' => ['', 'https://maradigma.com/en/'];
    }
}
