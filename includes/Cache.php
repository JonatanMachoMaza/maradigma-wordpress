<?php

declare(strict_types=1);

namespace Maradigma;

use Maradigma\Support\Debugger;

/**
 * Caching layer around ExternalApiClient.
 *
 * Cache toggle:
 * - If MARADIGMA_CACHE_ENABLED is defined and true => uses WP transients.
 * - Otherwise => always calls ExternalApiClient directly (no transients).
 *
 * Two ways of reading:
 * - new Cache(): strict. An API failure is the caller's to handle (the client
 *   throws) and only answers within their lifetime are served. Sync, booking
 *   and admin code rely on that: they must never act on old data.
 * - Cache::forRendering(): for painting public pages. An API failure never
 *   throws: the last good answer is served even after its lifetime ended and,
 *   when there is none, the result carries 'unavailable' => true so the block
 *   is left out.
 */
final class Cache
{
    /** How long the last good answer stays at hand to cover an API failure. */
    private const STALE_TTL = 7 * 86400;

    /** Listings depend on what each visitor searches: their copies are kept for less time. */
    private const STALE_LIST_TTL = 86400;

    /** A read that could not reach the API is not asked again for this long. */
    private const HOLD_SECONDS = 60;

    /** Left by a read that could not reach the API: the next read finds out whether it is down. */
    private const OUTAGE_TRANSIENT = 'maradigma_api_outage';

    /** While the API is down, one read at a time checks whether it is back, this often. */
    private const PROBE_TRANSIENT = 'maradigma_api_probe';
    private const PROBE_SECONDS = 30;

    /** One error line per kind of failure reaches the log this often, plugin debugging on or off. */
    private const LOG_TRANSIENT_PREFIX = 'maradigma_api_logged_';
    private const LOG_SECONDS = 900;

    private ExternalApiClient $client;

    /** Whether an API failure degrades (true) or is left to the caller (false). */
    private bool $rendering = false;

    /** Reads in a row that could not reach the API in this request: two settle that it is down. */
    private static int $unreachableInARow = 0;

    /** Whether a recent read left the outage mark (null: not looked up yet). */
    private static ?bool $outageMarked = null;

    /** Whether the turn to check if the API is back is taken (null: not looked up yet). */
    private static ?bool $probeTaken = null;

    /** Page caches were already told not to keep this response. */
    private static bool $pageKeptOutOfCaches = false;

    /** Reads of this request that had nothing to give: the API failed and no earlier answer was at hand. */
    private static int $unavailableReads = 0;

    /**
     * Initializes the cache.
     */
    public function __construct(?ExternalApiClient $client = null)
    {
        if ($client !== null) {
            $this->client = $client;
            return;
        }

        $settings     = SettingsPage::getSettings();
        $this->client = ExternalApiClient::fromSettings($settings);
    }

    /**
     * Cache for painting public pages: an API failure degrades instead of throwing.
     */
    public static function forRendering(?ExternalApiClient $client = null): self
    {
        $cache = new self($client);
        $cache->rendering = true;

        return $cache;
    }

    /**
     * True when a result of this class has no data because the API failed and
     * no earlier answer was at hand: the block that needed it is left out.
     *
     * @param mixed $result
     */
    public static function isUnavailable($result): bool
    {
        return \is_array($result) && !empty($result['unavailable']);
    }

    /**
     * True when a result of this class is the last good answer, served because
     * the API failed: good to paint, not to keep as if it were current.
     *
     * @param mixed $result
     */
    public static function isStale($result): bool
    {
        return \is_array($result) && !empty($result['stale']);
    }

    /**
     * How many reads of this request came back with nothing because of a
     * failure. A block that painted nothing compares the count before and after
     * its render to tell that failure from content that is really empty, which
     * lets an editor say why the block is blank. Visitors are told nothing.
     */
    public static function unavailableReads(): int
    {
        return self::$unavailableReads;
    }

    /**
     * Records a failure that reached a block of a public page in spite of the
     * rendering cache, so the block can be left out without hiding the cause.
     *
     * @param array<string,mixed> $context Identifiers only, never personal data.
     */
    public static function logRenderFailure(string $operation, \Throwable $e, array $context = []): void
    {
        self::$unavailableReads++;

        Debugger::error('external-api', 'render_data_failed', ['operation' => $operation] + $context + [
            // Cut short: the message of a failed request can carry the whole response body.
            'detail' => self::describeThrowable($e),
        ]);
    }

    /**
     * Forgets what this request learned about the API. A PHP process that
     * serves many requests (tests, long-running workers) starts each one clean.
     */
    public static function resetRequestState(): void
    {
        self::$unreachableInARow = 0;
        self::$outageMarked = null;
        self::$probeTaken = null;
        self::$pageKeptOutOfCaches = false;
        self::$unavailableReads = 0;
    }

    /**
     * Global cache toggle.
     */
    private function isCacheEnabled(): bool
    {
        return \defined('MARADIGMA_CACHE_ENABLED') && MARADIGMA_CACHE_ENABLED === true;
    }

    /**
     * Small helper for "no-cache" mode or unexpected returns.
     *
     * @param mixed $result
     * @return array<string,mixed>
     */
    private function normalizeResult($result, string $mode = 'success'): array
    {
        if (\is_array($result)) {
            return $result;
        }

        // Keep your different payload conventions
        if ($mode === 'status') {
            return ['status' => 'error', 'data' => []];
        }

        return ['success' => false, 'data' => []];
    }

    /**
     * Generic transient getter used by REST/rendering helpers.
     *
     * @return mixed
     */
    public function get(string $key)
    {
        if (!$this->isCacheEnabled()) {
            return false;
        }

        return \get_transient($key);
    }

    /**
     * Generic transient setter used by REST/rendering helpers.
     *
     * @param mixed $value
     */
    public function set(string $key, $value, int $ttl): bool
    {
        if (!$this->isCacheEnabled()) {
            return false;
        }

        return \set_transient($key, $value, $ttl);
    }

    /**
     * Cached boats list for a given filter set.
     *
     * IMPORTANT:
     * - $filters must already be normalized/canonical (use Support\Sanitizer::normalizeBoatsSearchAtts()).
     * - Cache key is stable because filters are expected sorted (ksort).
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function getBoatsList(array $filters = []): array
    {
        $isPortfolio = isset($filters['portfolio']) && \trim((string) $filters['portfolio']) !== '';
        if ($isPortfolio) {
            // Validate before looking up transients: cached numeric selections must also fail closed.
            $uuid = \Maradigma\Support\PortfolioCatalog::normalizeUuid((string) $filters['portfolio']);
            if ($uuid === null) {
                return ['success' => false, 'data' => [], 'error' => 'Invalid portfolio UUID.'];
            }
            $filters['portfolio'] = $uuid;
        }

        $isGood = static fn ($result): bool => \is_array($result)
            && !empty($result['success'])
            && \is_array($result['data'] ?? null);
        $logContext = ['language' => $this->client->getLanguage()];

        // No-cache mode => direct call
        if (!$this->isCacheEnabled() || self::isPriceDebugEnabled()) {
            return $this->readThrough(
                'boats_list',
                '',
                0,
                0,
                fn () => $this->client->getBoatsList($filters),
                $isGood,
                'success',
                $logContext
            );
        }

        // Ensure stable cache key
        \ksort($filters);

        $keyFilters = $filters;
        if ($isPortfolio) {
            // One scan serves every listing page of this portfolio/filter combination.
            unset($keyFilters['limit_services'], $keyFilters['offset_services']);
        }

        $keyData = [
            'filters'  => $keyFilters,
            'language' => \method_exists($this->client, 'getLanguage') ? $this->client->getLanguage() : '',
            // Another API key answers for another catalogue.
            'source'   => $this->client->getSourceFingerprint(),
        ];
        if ($isPortfolio) {
            // Do not reuse scans produced by the earlier ID-or-UUID contract.
            $keyData['portfolio_contract'] = 'uuid-v1';
        }

        $json         = \wp_json_encode($keyData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $transientKey = 'maradigma_boats_list_' . \md5($json ?: \serialize($keyData));

        // A search with dates answers "what is free then": an old answer would mislead.
        $hasDates = \trim((string) ($filters['date_start'] ?? '')) !== ''
            || \trim((string) ($filters['date_end'] ?? '')) !== '';

        $result = $this->readThrough(
            'boats_list',
            $transientKey,
            10 * MINUTE_IN_SECONDS,
            $hasDates ? 0 : self::STALE_LIST_TTL,
            fn () => $this->client->getBoatsList($isPortfolio
                ? \array_merge($filters, ['limit_services' => PHP_INT_MAX, 'offset_services' => 0])
                : $filters),
            $isGood,
            'success',
            $logContext
        );

        return $isPortfolio ? self::portfolioPage($result, $filters) : $result;
    }

    /**
     * @param array<string,mixed> $result
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private static function portfolioPage(array $result, array $filters): array
    {
        if (empty($result['success'])) {
            return $result;
        }
        $offset = \max(0, (int) ($filters['offset_services'] ?? 0));
        $limit = \max(1, (int) ($filters['limit_services'] ?? 10));
        $result['data']['search_result'] = \array_slice($result['data']['search_result'] ?? [], $offset, $limit);
        $result['data']['limit'] = $limit;
        $result['data']['offset'] = $offset;
        $result['data']['calculated_page'] = (int) \floor($offset / $limit) + 1;
        return $result;
    }

    public function getSourceFingerprint(): string
    {
        return $this->client->getSourceFingerprint();
    }

    /**
     * Determines whether server-side price diagnostics are enabled.
     */
    private static function isPriceDebugEnabled(): bool
    {
        if (!\defined('MARADIGMA_PLUGIN_DEBUG')) {
            return false;
        }

        return (bool) \constant('MARADIGMA_PLUGIN_DEBUG');
    }

    /**
     * @param array<string,mixed> $options
     * @param array<int,string>   $requiredDataKeys  Keys que deben existir en result['data'] (ej: ['descriptions'])
     * @param bool                $forceRefresh      Si true, ignora caché
     * @return array<string,mixed>
     */
    public function getBoatDetails(
        string $boatIdOrSlug,
        string $language,
        array $options = [],
        array $requiredDataKeys = [],
        bool $forceRefresh = false
    ): array {
        $fetch = fn () => $this->client->getBoatDetails(
            $boatIdOrSlug,
            array_merge(['language' => $language], $options)
        );
        $logContext = ['boat' => $boatIdOrSlug, 'language' => $language];

        if (!$this->isCacheEnabled()) {
            return $this->readThrough('boat_details', '', 0, 0, $fetch, self::isSuccessStatus(...), 'status', $logContext);
        }

        // Normalizamos options para que la key sea estable
        $normalizedOptions = $options;

        if (isset($normalizedOptions['expand']) && is_array($normalizedOptions['expand'])) {
            $normalizedOptions['expand'] = array_values(array_unique(array_filter(array_map('trim', $normalizedOptions['expand']))));
            sort($normalizedOptions['expand']);
        }

        ksort($normalizedOptions);

        $keyData = [
            'boat'     => $boatIdOrSlug,
            'language' => $language,
            'options'  => $normalizedOptions,
            'source'   => $this->client->getSourceFingerprint(),
        ];

        $transientKey = 'maradigma_boat_' . md5(wp_json_encode($keyData) ?: serialize($keyData));

        // ✅ Helper: valida si el payload tiene lo que necesitamos (y que no sea null/vacío)
        $hasRequired = static function (array $result) use ($requiredDataKeys): bool {
            if ($requiredDataKeys === []) return true;
            if (!is_array($result['data'] ?? null)) return false;

            foreach ($requiredDataKeys as $k) {
                if (!array_key_exists($k, $result['data'])) return false;

                $v = $result['data'][$k];

                // clave existe pero no sirve
                if ($v === null) return false;
                if (is_array($v) && $v === []) return false;
            }
            return true;
        };

        $ttl = 60 * MINUTE_IN_SECONDS;
        $staleTtl = self::STALE_TTL;
        $expand = ExternalApiClient::normalizeBoatDetailsExpandOptions($options['expand'] ?? []);
        if (array_intersect($expand, ['service_unavailability_dates', 'service_real_unavailable_dates']) !== []) {
            // Availability changes with every booking, as in getServiceCalendar():
            // short lifetime, and no old copy to fall back on.
            $ttl = 2 * MINUTE_IN_SECONDS;
            $staleTtl = 0;
        }

        return $this->readThrough(
            'boat_details',
            $transientKey,
            $ttl,
            $staleTtl,
            $fetch,
            self::isSuccessStatus(...),
            'status',
            $logContext,
            $forceRefresh,
            $hasRequired
        );
    }

    /**
     * Cached service images for a specific service.
     *
     * @return array<string,mixed>
     */
    public function getServiceImages(
        string $group,
        string $identifier,
        string $language,
        bool $forceRefresh = false
    ): array {
        $transientKey = '';
        if ($this->isCacheEnabled()) {
            $transientKey = $this->buildTransientKey('maradigma_service_images_', [
                'group' => $group,
                'identifier' => $identifier,
                'language' => $language,
            ]);
        }

        return $this->readThrough(
            'service_images',
            $transientKey,
            60 * MINUTE_IN_SECONDS,
            self::STALE_TTL,
            fn () => $this->client->getServiceImages($group, $identifier),
            self::isSuccessStatus(...),
            'status',
            ['group' => $group, 'boat' => $identifier, 'language' => $language],
            $forceRefresh
        );
    }

    /**
     * Cached service videos for a specific service.
     *
     * @return array<string,mixed>
     */
    public function getServiceVideos(
        string $group,
        string $identifier,
        string $language,
        bool $forceRefresh = false
    ): array {
        $transientKey = '';
        if ($this->isCacheEnabled()) {
            $transientKey = $this->buildTransientKey('maradigma_service_videos_', [
                'group'      => $group,
                'identifier' => $identifier,
                'language'   => $language,
            ]);
        }

        return $this->readThrough(
            'service_videos',
            $transientKey,
            60 * MINUTE_IN_SECONDS,
            self::STALE_TTL,
            fn () => $this->client->getServiceVideos($group, $identifier),
            self::isSuccessStatus(...),
            'status',
            ['group' => $group, 'boat' => $identifier, 'language' => $language],
            $forceRefresh
        );
    }

    /**
     * Cached calendar (unavailability) for a service.
     *
     * @return array<string,mixed>
     */
    public function getServiceCalendar(string $group, string $identifier, string $language, array $query = [], bool $forceRefresh = false): array
    {
        $transientKey = '';
        if ($this->isCacheEnabled()) {
            ksort($query);

            $transientKey = $this->buildTransientKey('maradigma_service_calendar_', [
                'group'     => $group,
                'id'        => $identifier,
                'language'  => $language,
                'query'     => $query,
            ]);
        }

        return $this->readThrough(
            'service_calendar',
            $transientKey,
            // Calendarios cambian, pero no cada segundo: 2 min OK
            2 * MINUTE_IN_SECONDS,
            // Free and taken days change with every booking: no old copy to fall back on.
            0,
            fn () => $this->client->getServiceCalendar($group, $identifier, $query),
            self::isSuccessStatus(...),
            'status',
            ['group' => $group, 'boat' => $identifier, 'language' => $language],
            $forceRefresh
        );
    }

    /**
     * Cached service types (e.g. getServiceTypes('boats')).
     *
     * @return array<string,mixed>
     */
    public function getServiceTypes(string $scope = 'boats', bool $forceRefresh = false): array
    {
        $transientKey = '';
        if ($this->isCacheEnabled()) {
            $transientKey = $this->buildTransientKey('maradigma_service_types_', [
                'scope'    => $scope,
                'language' => $this->client->getLanguage(),
                'source'   => $this->client->getSourceFingerprint(),
            ]);
        }

        return $this->readThrough(
            'service_types',
            $transientKey,
            // Esto cambia muy poco => cache largo
            12 * HOUR_IN_SECONDS,
            self::STALE_TTL,
            fn () => $this->client->getServiceTypes($scope),
            fn ($result): bool => $this->isOkResultWithData($result),
            'success',
            ['scope' => $scope, 'language' => $this->client->getLanguage()],
            $forceRefresh
        );
    }

    /**
     * Cached boat builders list.
     *
     * @return array<string,mixed>
     */
    public function getBoatBuilders(bool $forceRefresh = false): array
    {
        $transientKey = '';
        if ($this->isCacheEnabled()) {
            $transientKey = $this->buildTransientKey('maradigma_boat_builders_', [
                'language' => $this->client->getLanguage(),
                'source'   => $this->client->getSourceFingerprint(),
            ]);
        }

        return $this->readThrough(
            'boat_builders',
            $transientKey,
            12 * HOUR_IN_SECONDS,
            self::STALE_TTL,
            fn () => $this->client->getBoatBuilders(),
            fn ($result): bool => $this->isOkResultWithData($result),
            'success',
            ['language' => $this->client->getLanguage()],
            $forceRefresh
        );
    }


    /**
     * Cached boat base ports list.
     *
     * @return array<string,mixed>
     */
    public function getBoatBasePorts(bool $forceRefresh = false): array
    {
        $transientKey = '';
        if ($this->isCacheEnabled()) {
            $transientKey = $this->buildTransientKey('maradigma_boat_base_ports_', [
                'language' => $this->client->getLanguage(),
                'source'   => $this->client->getSourceFingerprint(),
            ]);
        }

        return $this->readThrough(
            'boat_base_ports',
            $transientKey,
            12 * HOUR_IN_SECONDS,
            self::STALE_TTL,
            fn () => $this->client->getBoatBasePorts(),
            fn ($result): bool => $this->isOkResultWithData($result),
            'success',
            ['language' => $this->client->getLanguage()],
            $forceRefresh
        );
    }

    /**
     * Clears every cache entry managed by the plugin.
     */
    public static function flushAll(): void
    {
        global $wpdb;

        // 1) Single-site transients (wp_options)
        // Supports both legacy keys (maradigma_*) and CachePolicy keys (maradigma:*).
        $likeLegacy = $wpdb->esc_like('_transient_maradigma_') . '%';
        $likePolicy = $wpdb->esc_like('_transient_maradigma:') . '%';

        $rows = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $likeLegacy,
                $likePolicy
            )
        );

        if (is_array($rows) && $rows) {
            foreach ($rows as $optionName) {
                // option_name: _transient_{key}  OR  _transient_timeout_{key}
                if (strpos($optionName, '_transient_timeout_') === 0) {
                    $key = substr($optionName, strlen('_transient_timeout_'));
                    delete_transient($key);
                } elseif (strpos($optionName, '_transient_') === 0) {
                    $key = substr($optionName, strlen('_transient_'));
                    delete_transient($key);
                }
            }
        }

        // 2) Multisite: site transients (sitemeta)
        if (is_multisite()) {
            $likeSiteLegacy = $wpdb->esc_like('_site_transient_maradigma_') . '%';
            $likeSitePolicy = $wpdb->esc_like('_site_transient_maradigma:') . '%';

            $sitemeta = $wpdb->sitemeta;
            $rowsSite = $wpdb->get_col(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core-owned table identifier; %i requires WordPress 6.2, while the plugin supports 6.0.
                    "SELECT meta_key FROM {$sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
                    $likeSiteLegacy,
                    $likeSitePolicy
                )
            );

            if (is_array($rowsSite) && $rowsSite) {
                foreach ($rowsSite as $metaKey) {
                    if (strpos($metaKey, '_site_transient_timeout_') === 0) {
                        $key = substr($metaKey, strlen('_site_transient_timeout_'));
                        delete_site_transient($key);
                    } elseif (strpos($metaKey, '_site_transient_') === 0) {
                        $key = substr($metaKey, strlen('_site_transient_'));
                        delete_site_transient($key);
                    }
                }
            }
        }

        // 3) Opcional: si quieres limpiar TODO el object cache (ojo: global)
        // Si tu WP usa Redis Object Cache, esto vacía muchísimo más que Maradigma.
        // wp_cache_flush();
    }


    // -------------------------
    // Internals
    // -------------------------

    /**
     * Answers from the cache or, failing that, from the API.
     *
     * Strict reading: exactly what each method did before this helper existed.
     * Reading for rendering: the API call cannot break the page, and its last
     * good answer covers for it.
     *
     * @param string                              $operation    Name of the read, for the log.
     * @param string                              $transientKey Empty when the cache is off.
     * @param int                                 $ttl          Lifetime of a good answer.
     * @param int                                 $staleTtl     How long that answer may cover a failure (0: never).
     * @param callable():mixed                    $fetch        The API call.
     * @param callable(mixed):bool                $isGood       Whether an answer is worth keeping.
     * @param string                              $mode         Result convention: 'status' or 'success'.
     * @param array<string,mixed>                 $logContext   Identifiers for the log, never personal data.
     * @param (callable(array<string,mixed>):bool)|null $accepts Whether a cached answer is enough, or worth asking again.
     * @return array<string,mixed>
     */
    private function readThrough(
        string $operation,
        string $transientKey,
        int $ttl,
        int $staleTtl,
        callable $fetch,
        callable $isGood,
        string $mode,
        array $logContext = [],
        bool $forceRefresh = false,
        ?callable $accepts = null
    ): array {
        $useCache = $transientKey !== '';

        if ($useCache && !$forceRefresh) {
            $cached = \get_transient($transientKey);
            if (\is_array($cached)) {
                if ($accepts === null || $accepts($cached)) {
                    return $cached;
                }

                // Cache existe pero NO cumple requisitos => invalidamos
                \delete_transient($transientKey);
                \maradigma_debug_log('[Maradigma Cache] invalidated (missing/empty required keys): ' . $transientKey);
            }
        }

        if (!$this->rendering) {
            $result = $fetch();

            if ($useCache && $isGood($result)) {
                \set_transient($transientKey, $result, $ttl);
            }

            return $this->normalizeResult($result, $mode);
        }

        $staleKey = ($useCache && $staleTtl > 0) ? self::staleKey($transientKey) : '';
        $holdKey  = $useCache ? self::holdKey($transientKey) : '';
        $logContext = ['operation' => $operation] + $logContext;

        $held = self::holdReason($holdKey);
        if ($held !== '') {
            $stale = self::readStale($staleKey);

            return $stale !== null
                ? $this->serveStale($stale, $logContext, $held)
                : $this->serveNothing(null, $mode, $logContext, $held);
        }

        $result = null;
        try {
            $result  = $fetch();
            $failure = $this->client->getLastFailure();
        } catch (\Throwable $e) {
            $failure = $this->client->getLastFailure() ?? [
                'kind'   => ExternalApiClient::FAILURE_SERVER_ERROR,
                'status' => 0,
                'detail' => self::describeThrowable($e),
            ];
        }

        if ($failure === null) {
            self::noteApiAnswered();

            if ($useCache && $isGood($result)) {
                \set_transient($transientKey, $result, $ttl);

                if ($staleKey !== '') {
                    \set_transient($staleKey, $result, $staleTtl);
                }
            } elseif ($staleKey !== '' && \in_array($this->client->getLastStatusCode(), [404, 410], true)) {
                // The API says that this is gone (a boat taken off the catalogue):
                // its old copy must not come back in a later failure. Any other
                // refusal (a rejected signature, say) may pass, and keeps the copy.
                \delete_transient($staleKey);
            }

            return $this->normalizeResult($result, $mode);
        }

        if ($failure['kind'] === ExternalApiClient::FAILURE_UNREACHABLE) {
            self::noteApiUnreachable($holdKey);
        } else {
            // It failed, but it answered: there is nothing to wait for.
            self::noteApiAnswered();
        }

        self::logFailure($failure, $logContext);

        $stale = self::readStale($staleKey);

        return $stale !== null
            ? $this->serveStale($stale, $logContext, $failure['kind'])
            : $this->serveNothing($result, $mode, $logContext, $failure['kind']);
    }

    /**
     * @param mixed $result
     */
    private static function isSuccessStatus($result): bool
    {
        return \is_array($result)
            && ($result['status'] ?? '') === 'success'
            && \is_array($result['data'] ?? null);
    }

    /**
     * Key of the copy that outlives the cached answer. It keeps the plugin
     * prefix, so flushAll() and the uninstaller remove it with the rest.
     */
    private static function staleKey(string $transientKey): string
    {
        return 'maradigma_stale_' . \md5($transientKey);
    }

    private static function holdKey(string $transientKey): string
    {
        return 'maradigma_hold_' . \md5($transientKey);
    }

    /**
     * The last good answer to this very request, whatever it held: a copy that
     * lacks some data (a boat without prices) is what the page showed before
     * the failure, and asking for a fuller one is not possible right now.
     *
     * @return array<string,mixed>|null
     */
    private static function readStale(string $staleKey): ?array
    {
        if ($staleKey === '') {
            return null;
        }

        $stale = \get_transient($staleKey);

        return \is_array($stale) ? $stale : null;
    }

    /**
     * @param array<string,mixed> $stale
     * @param array<string,mixed> $logContext
     * @return array<string,mixed>
     */
    private function serveStale(array $stale, array $logContext, string $reason): array
    {
        self::keepPageOutOfPageCaches();
        Debugger::log('external-api', 'stale_data_served', $logContext + ['reason' => $reason]);

        $stale['stale'] = true;

        return $stale;
    }

    /**
     * @param mixed               $result     What the API answered, when it answered at all.
     * @param array<string,mixed> $logContext
     * @return array<string,mixed>
     */
    private function serveNothing($result, string $mode, array $logContext, string $reason): array
    {
        self::keepPageOutOfPageCaches();
        self::$unavailableReads++;
        Debugger::log('external-api', 'no_data_to_serve', $logContext + ['reason' => $reason]);

        $result = $this->normalizeResult($result, $mode);
        $result['unavailable'] = true;

        return $result;
    }

    /**
     * Why a read must answer from what it has instead of asking the API, or ''
     * when it may ask.
     *
     * A read that cannot reach the API costs its whole timeout and keeps a PHP
     * worker busy meanwhile, so it is not repeated blindly:
     * - the read that failed is left alone for a minute, since it may be the
     *   only thing failing (one slow endpoint, one broken boat);
     * - the next read of anything else finds out whether the API answers at
     *   all. If it does, nothing else is held back;
     * - if it does not, the API is down: one read every half minute checks
     *   again, and every other read answers from what it has.
     */
    private static function holdReason(string $holdKey): string
    {
        if (self::$unreachableInARow >= 2) {
            // This request has waited twice already.
            return 'api_on_hold';
        }

        if ($holdKey === '') {
            // Cache off: nothing is shared between requests.
            return '';
        }

        if (\get_transient($holdKey) !== false) {
            return 'read_on_hold';
        }

        if (self::$outageMarked === null) {
            self::$outageMarked = \get_transient(self::OUTAGE_TRANSIENT) !== false;
        }

        if (!self::$outageMarked) {
            return '';
        }

        if (self::$probeTaken === null) {
            self::$probeTaken = \get_transient(self::PROBE_TRANSIENT) !== false;
        }

        if (self::$probeTaken) {
            return 'api_on_hold';
        }

        // This read takes the turn to check.
        \set_transient(self::PROBE_TRANSIENT, 1, self::PROBE_SECONDS);
        self::$probeTaken = true;

        return '';
    }

    private static function noteApiUnreachable(string $holdKey): void
    {
        ++self::$unreachableInARow;

        if ($holdKey === '') {
            return;
        }

        \set_transient($holdKey, 1, self::HOLD_SECONDS);
        \set_transient(self::OUTAGE_TRANSIENT, 1, self::HOLD_SECONDS);
        self::$outageMarked = true;
    }

    /**
     * The API answered, even if it was to say no: nothing is held back any more.
     */
    private static function noteApiAnswered(): void
    {
        self::$unreachableInARow = 0;

        if (self::$outageMarked !== true) {
            return;
        }

        \delete_transient(self::OUTAGE_TRANSIENT);
        \delete_transient(self::PROBE_TRANSIENT);
        self::$outageMarked = false;
        self::$probeTaken = null;
        Debugger::log('external-api', 'api_reachable_again');
    }

    /**
     * @param array{kind:string,status:int,detail:string} $failure
     * @param array<string,mixed>                         $logContext
     */
    private static function logFailure(array $failure, array $logContext): void
    {
        $message = $failure['kind'] === ExternalApiClient::FAILURE_UNREACHABLE
            ? 'api_unreachable'
            : 'api_request_failed';

        $context = $logContext + [
            'kind'        => $failure['kind'],
            'status_code' => $failure['status'],
            'detail'      => $failure['detail'],
        ];

        // A failing API fails on every page view. One line of each kind per
        // quarter of an hour is written whether plugin debugging is on or off,
        // so the failure leaves a trace; the rest only with it on.
        $throttle = self::LOG_TRANSIENT_PREFIX . $message;
        if (\get_transient($throttle) === false) {
            \set_transient($throttle, 1, self::LOG_SECONDS);
            Debugger::error('external-api', $message, $context + ['next_error_line_in_seconds' => self::LOG_SECONDS]);

            return;
        }

        Debugger::log('external-api', $message, $context);
    }

    /**
     * A page painted without its data, or with an old copy of it, is not for a
     * page cache to keep: it would outlive the failure.
     */
    private static function keepPageOutOfPageCaches(): void
    {
        if (self::$pageKeptOutOfCaches) {
            return;
        }

        self::$pageKeptOutOfCaches = true;

        if (!\defined('DONOTCACHEPAGE')) {
            \define('DONOTCACHEPAGE', true);
        }

        if (\function_exists('nocache_headers') && !\headers_sent()) {
            \nocache_headers();
        }
    }

    private static function describeThrowable(\Throwable $e): string
    {
        $message = \trim(\wp_strip_all_tags($e->getMessage()));
        $message = \function_exists('mb_substr') ? \mb_substr($message, 0, 200) : \substr($message, 0, 200);

        return $e::class . ($message !== '' ? ': ' . $message : '');
    }

    /**
     * @param string $prefix
     * @param array<string,mixed> $keyData
     */
    private function buildTransientKey(string $prefix, array $keyData): string
    {
        $json = \wp_json_encode($keyData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $prefix . \md5($json ?: \serialize($keyData));
    }

    /**
     * True when result is a "successful" payload and data is array.
     *
     * @param mixed $result
     */
    private function isOkResultWithData($result): bool
    {
        if (!\is_array($result)) {
            return false;
        }

        $ok = false;

        if (isset($result['success'])) {
            $ok = ($result['success'] === true || $result['success'] === 1 || $result['success'] === '1');
        } elseif (isset($result['status'])) {
            $ok = ((string)$result['status'] === 'success');
        }

        return $ok && \is_array($result['data'] ?? null);
    }
}
