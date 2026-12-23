<?php

declare(strict_types=1);

namespace Maradigma\Support;

use Maradigma\SettingsPage;

/**
 * Renders the optional "Bookings powered by Maradigma" line at the bottom of the booking modal.
 *
 * It stays off until the site owner enables it: WordPress.org does not allow
 * public credits or links without the owner's explicit permission.
 */
final class BookingCredit
{
    public const SETTING_KEY = 'show_booking_credit';

    /**
     * Returns the credit line, or an empty string while the owner has not enabled it.
     */
    public static function render(): string
    {
        if (empty(SettingsPage::getSettings()[self::SETTING_KEY])) {
            return '';
        }

        return '<div class="maradigma-booking-credit">' . \sprintf(
            /* translators: %s: Maradigma, linked to its website. */
            \esc_html__('Bookings powered by %s', 'maradigma'),
            self::link(RuntimeContext::detectCurrentLanguage())
        ) . '</div>';
    }

    /**
     * Returns the link to Maradigma for a language. The website only has Spanish and English.
     *
     * It is nofollow because Google's spam policies cover links that a widget
     * spreads across many websites, even visible and optional ones.
     */
    public static function link(string $language): string
    {
        $url = \preg_match('/^es(?:[-_]|$)/i', \trim($language)) === 1
            ? 'https://maradigma.com/es/'
            : 'https://maradigma.com/en/';

        return '<a href="' . $url . '" target="_blank" rel="nofollow noopener">Maradigma</a>';
    }
}
