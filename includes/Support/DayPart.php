<?php

declare(strict_types=1);

namespace Maradigma\Support;

final class DayPart
{
    public const VALUES = ['full_day', 'morning', 'afternoon'];

    public static function isHalf(mixed $part): bool
    {
        return $part === 'morning' || $part === 'afternoon';
    }

    public static function matches(mixed $slot, string $part): bool
    {
        if (!is_array($slot) || ($slot['slot_type'] ?? null) !== $part) {
            return false;
        }

        foreach (['id', 'duration'] as $field) {
            $value = $slot[$field] ?? null;
            if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9]\d*$/D', (string) $value)) {
                return false;
            }
        }

        return (int) $slot['duration'] <= 1440 && is_string($slot['start_time'] ?? null)
            && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D', $slot['start_time']) === 1;
    }

    /** @return array<string,string> */
    public static function labels(): array
    {
        return [
            'full_day' => __('Full day', 'maradigma'),
            'morning' => __('Morning', 'maradigma'),
            'afternoon' => __('Afternoon', 'maradigma'),
        ];
    }

    public static function queryValue(string $key): string
    {
        // Public search fields are read-only and intentionally shareable.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $value = $_GET['md_' . $key] ?? $_GET[$key] ?? '';
        return is_string($value) ? sanitize_text_field(wp_unslash($value)) : '';
    }

    public static function control(?string $value = null): string
    {
        if ($value === null) {
            \Maradigma\AssetsManager::enqueueArchiveFiltersAssets();
            $value = self::queryValue('day_part');
        }

        $label = esc_html__('Time of day', 'maradigma');
        $html = '<label class="md-field maradigma-filter maradigma-search-field maradigma-search-form__field">'
            . '<span class="screen-reader-text">' . $label . '</span>'
            . '<select class="md-input" name="md_day_part" data-md-day-part>';
        foreach (self::labels() as $key => $text) {
            $html .= '<option value="' . esc_attr($key) . '"' . ($key === $value ? ' selected' : '')
                . '>' . esc_html($text) . '</option>';
        }

        return $html . '</select></label>';
    }
}
