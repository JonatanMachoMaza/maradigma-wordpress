<?php

declare(strict_types=1);

/** Minimal WordPress functions for SettingsPage::sanitizeSettings(); loaded in a separate process only. */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__, 3) . DIRECTORY_SEPARATOR);
}

$GLOBALS['maradigmaTestOptions'] = [];

final class WP_Post_Type
{
    public bool $show_ui = true;
    public object $labels;
    public string $label = '';

    public function __construct(public string $name)
    {
        $this->labels = (object) ['singular_name' => $name];
    }
}

function get_option(string $option, mixed $default = false): mixed
{
    return $GLOBALS['maradigmaTestOptions'][$option] ?? $default;
}

function get_post_types(mixed ...$args): mixed
{
    return array_combine(
        ['page', 'post', 'product', 'attachment'],
        array_map(static fn(string $name): WP_Post_Type => new WP_Post_Type($name), ['page', 'post', 'product', 'attachment'])
    );
}

function apply_filters(string $hook, mixed $value): mixed
{
    return $value;
}

function has_filter(string $hook): bool
{
    return false;
}

function add_settings_error(mixed ...$args): void
{
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function sanitize_key(string $value): string
{
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)) ?? '';
}

function sanitize_text_field(string $value): string
{
    return trim($value);
}

function sanitize_textarea_field(string $value): string
{
    return trim($value);
}

function sanitize_title(string $value): string
{
    return sanitize_key($value);
}

function wp_strip_all_tags(string $value): string
{
    return trim(strip_tags($value));
}

function wp_unslash(mixed $value): mixed
{
    return $value;
}

function __(string $text): string
{
    return $text;
}
