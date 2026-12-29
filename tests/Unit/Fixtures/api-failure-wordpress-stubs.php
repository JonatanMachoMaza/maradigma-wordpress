<?php

declare(strict_types=1);

/**
 * WordPress functions that the API client, its cache, a boat shortcode and the
 * wrapper of a Gutenberg block use; loaded in a separate process only.
 *
 * The HTTP transport and the transients are in memory. Transients expire
 * against a clock the test moves, so "the cache has expired" needs no waiting.
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__, 3) . DIRECTORY_SEPARATOR);
}

// One test turns the plugin cache off before loading this file.
defined('MARADIGMA_CACHE_ENABLED') || define('MARADIGMA_CACHE_ENABLED', true);
define('MARADIGMA_PLUGIN_DEBUG', false);
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);

$GLOBALS['maradigmaTest'] = [
    'now'            => 1_800_000_000,
    /** @var array<string,array{0:mixed,1:int}> name => [value, expires at (0: never)] */
    'transients'     => [],
    /** @var (callable(string,array<string,mixed>):mixed)|null */
    'http'           => null,
    /** @var list<array{url:string,args:array<string,mixed>}> */
    'httpCalls'      => [],
    'options'        => [],
    'uploadDir'      => '',
    'nocacheHeaders' => 0,
    /** @var array<string,array<string,mixed>> block slug => what register_block_type() got */
    'blocks'         => [],
    /** Whether the request is one of the admin area (admin-ajax.php included). */
    'isAdmin'        => false,
    /** @var list<string> What the current user may do. */
    'capabilities'   => [],
];

final class WP_Error
{
    public function __construct(private string $code = '', private string $message = '')
    {
    }

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }
}

function is_wp_error(mixed $thing): bool
{
    return $thing instanceof WP_Error;
}

/**
 * @param array<string,mixed> $args
 */
function wp_remote_request(string $url, array $args = []): mixed
{
    $GLOBALS['maradigmaTest']['httpCalls'][] = ['url' => $url, 'args' => $args];

    return ($GLOBALS['maradigmaTest']['http'])($url, $args);
}

function wp_remote_retrieve_response_code(mixed $response): int|string
{
    return is_array($response) ? ($response['response']['code'] ?? '') : '';
}

function wp_remote_retrieve_body(mixed $response): string
{
    return is_array($response) ? (string) ($response['body'] ?? '') : '';
}

function wp_remote_retrieve_header(mixed $response, string $header): string
{
    return is_array($response) ? (string) ($response['headers'][$header] ?? '') : '';
}

function get_transient(string $transient): mixed
{
    $entry = $GLOBALS['maradigmaTest']['transients'][$transient] ?? null;
    if ($entry === null) {
        return false;
    }

    if ($entry[1] !== 0 && $entry[1] <= $GLOBALS['maradigmaTest']['now']) {
        unset($GLOBALS['maradigmaTest']['transients'][$transient]);
        return false;
    }

    return $entry[0];
}

function set_transient(string $transient, mixed $value, int $expiration = 0): bool
{
    $GLOBALS['maradigmaTest']['transients'][$transient] = [
        $value,
        $expiration > 0 ? $GLOBALS['maradigmaTest']['now'] + $expiration : 0,
    ];

    return true;
}

function delete_transient(string $transient): bool
{
    $existed = isset($GLOBALS['maradigmaTest']['transients'][$transient]);
    unset($GLOBALS['maradigmaTest']['transients'][$transient]);

    return $existed;
}

function wp_json_encode(mixed $value, int $flags = 0, int $depth = 512): string|false
{
    return json_encode($value, $flags, $depth);
}

function wp_strip_all_tags(string $text): string
{
    return trim(strip_tags($text));
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_url_raw(string $url): string
{
    return $url;
}

function wp_kses_post(string $text): string
{
    return $text;
}

function get_locale(): string
{
    return 'es_ES';
}

/** @return array{basedir:string,error:bool} */
function wp_upload_dir(): array
{
    return ['basedir' => (string) $GLOBALS['maradigmaTest']['uploadDir'], 'error' => false];
}

function trailingslashit(string $value): string
{
    return rtrim($value, '/\\') . '/';
}

function wp_mkdir_p(string $path): bool
{
    return is_dir($path) || mkdir($path, 0777, true);
}

function wp_delete_file(string $path): void
{
    if (is_file($path)) {
        unlink($path);
    }
}

function nocache_headers(): void
{
    $GLOBALS['maradigmaTest']['nocacheHeaders']++;
}

function maradigma_debug_log(mixed $message): void
{
}

// What a boat shortcode needs on top of the cache.

/**
 * @param array<string,mixed> $pairs
 * @param mixed               $atts
 * @return array<string,mixed>
 */
function shortcode_atts(array $pairs, $atts, string $shortcode = ''): array
{
    $atts = (array) $atts;
    $out  = [];

    foreach ($pairs as $name => $default) {
        $out[$name] = array_key_exists($name, $atts) ? $atts[$name] : $default;
    }

    return $out;
}

function has_filter(string $hook): bool
{
    return false;
}

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    return $value;
}

function get_option(string $option, mixed $default = false): mixed
{
    return $GLOBALS['maradigmaTest']['options'][$option] ?? $default;
}

function sanitize_key(string $value): string
{
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower($value)) ?? '';
}

function sanitize_title(string $value): string
{
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');
}

function remove_accents(string $value): string
{
    return $value;
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function home_url(string $path = ''): string
{
    return 'https://charter.example.test' . $path;
}

function wp_parse_url(string $url, int $component = -1): mixed
{
    return parse_url($url, $component);
}

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

// What the wrapper of a Gutenberg block needs on top of that.

/**
 * @param array<string,mixed> $args
 */
function register_block_type(string $blockDir, array $args = []): void
{
    $GLOBALS['maradigmaTest']['blocks'][basename($blockDir)] = $args;
}

function is_admin(): bool
{
    return (bool) $GLOBALS['maradigmaTest']['isAdmin'];
}

function current_user_can(string $capability): bool
{
    return in_array($capability, $GLOBALS['maradigmaTest']['capabilities'], true);
}

/**
 * @return array<string,array<string,bool>>
 */
function wp_kses_allowed_html(string $context = ''): array
{
    return [];
}

/**
 * @param array<string,mixed> $allowedHtml
 */
function wp_kses(string $content, array $allowedHtml): string
{
    return $content;
}

function sanitize_html_class(string $class): string
{
    return preg_replace('/[^A-Za-z0-9_-]/', '', $class) ?? '';
}

function esc_attr(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_html__(string $text, string $domain = 'default'): string
{
    return esc_html($text);
}

function sanitize_url(string $url): string
{
    return $url;
}

function wp_unslash(mixed $value): mixed
{
    return $value;
}
