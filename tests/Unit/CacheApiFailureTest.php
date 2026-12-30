<?php

declare(strict_types=1);

namespace Maradigma\Tests\Unit;

use Maradigma\Cache;
use Maradigma\ExternalApiClient;
use Maradigma\ShortcodeRegistry;
use Maradigma\Support\Debugger;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What a public page gets from the cache layer when the Maradigma API fails:
 * never an exception, the last good answer when there is one, and no data at
 * all (so the block is left out) when there is none.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CacheApiFailureTest extends TestCase
{
    private const PUBLIC_KEY = 'pk_test_public_key';
    private const SECRET_KEY = 'sk_test_secret_key';
    private const TIMEOUT    = 'cURL error 28: Operation timed out after 10001 milliseconds';
    private const PORTFOLIO  = '12345678-1234-4321-8123-000000000012';

    private const BOAT   = ['status' => 'success', 'data' => ['id' => 2410, 'service_name' => 'Pardo 38']];
    private const VIDEOS = ['status' => 'success', 'data' => [['url' => 'https://video.example.test/1']]];

    private string $uploadDir = '';

    protected function setUp(): void
    {
        if ($this->name() === 'testWithTheCacheOffAPageStillDoesNotBreak') {
            define('MARADIGMA_CACHE_ENABLED', false);
        }

        require_once __DIR__ . '/Fixtures/api-failure-wordpress-stubs.php';

        $this->uploadDir = sys_get_temp_dir() . '/maradigma-api-failure-' . bin2hex(random_bytes(6));
        $GLOBALS['maradigmaTest']['uploadDir'] = $this->uploadDir;
        $GLOBALS['maradigmaTest']['options']['maradigma_settings'] = [
            'external_api_key' => self::PUBLIC_KEY,
            'api_secret'       => self::SECRET_KEY,
        ];
    }

    protected function tearDown(): void
    {
        $logs = $this->uploadDir . '/maradigma/logs';
        foreach (is_dir($logs) ? (array) scandir($logs) : [] as $file) {
            if (is_file($logs . '/' . $file)) {
                unlink($logs . '/' . $file);
            }
        }
        foreach ([$logs, $this->uploadDir . '/maradigma', $this->uploadDir] as $dir) {
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    // ------------------------------------------------------------------
    // The two cases of the report: API down with an empty cache and with an expired one
    // ------------------------------------------------------------------

    public function testApiDownWithAnEmptyCacheGivesNoDataInsteadOfThrowing(): void
    {
        $this->apiDown();

        $result = Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        self::assertSame('error', $result['status']);
        self::assertSame([], $result['data']);
        self::assertTrue(Cache::isUnavailable($result));
        self::assertSame(1, $this->httpCalls());
    }

    public function testApiDownWithAnExpiredCacheServesTheLastGoodAnswer(): void
    {
        $this->apiAnswers(self::BOAT);
        $cache = Cache::forRendering($this->client());

        self::assertSame(self::BOAT, $cache->getBoatDetails('2410', 'ES'));
        self::assertSame(self::BOAT, $cache->getBoatDetails('2410', 'ES'), 'Second read comes from the cache.');
        self::assertSame(1, $this->httpCalls());

        $this->laterRequest(2 * 3600);
        $this->apiDown();

        $result = Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        self::assertSame(self::BOAT['data'], $result['data']);
        self::assertSame('success', $result['status']);
        self::assertTrue(Cache::isStale($result));
        self::assertFalse(Cache::isUnavailable($result));
        self::assertSame(2, $this->httpCalls(), 'The expired answer was asked for again before falling back.');
    }

    public function testBoatFieldShortcodePaintsNothingWhenTheApiIsDownAndTheCacheIsEmpty(): void
    {
        $this->apiDown();

        self::assertSame('', ShortcodeRegistry::renderBoatField(['id' => '2410', 'field' => 'service_name']));

        // What the author wrote for a missing value still applies.
        $this->laterRequest(5);
        self::assertSame(
            'Ask us',
            ShortcodeRegistry::renderBoatField(['id' => '2410', 'field' => 'service_name', 'fallback' => 'Ask us'])
        );
    }

    public function testBoatFieldShortcodeKeepsItsLastGoodValueWhenTheCacheHasExpired(): void
    {
        $atts = ['id' => '2410', 'field' => 'service_name'];

        $this->apiAnswers(self::BOAT);
        self::assertSame('Pardo 38', ShortcodeRegistry::renderBoatField($atts));

        $this->laterRequest(2 * 3600);
        $this->apiDown();

        self::assertSame('Pardo 38', ShortcodeRegistry::renderBoatField($atts));
    }

    public function testWithTheCacheOffAPageStillDoesNotBreak(): void
    {
        $this->apiDown();
        $cache = Cache::forRendering($this->client());

        self::assertTrue(Cache::isUnavailable($cache->getBoatDetails('2410', 'ES')));
        self::assertTrue(Cache::isUnavailable($cache->getBoatsList(['limit_services' => 10])));

        // Two reads in a row could not reach the API: this request asks nothing else.
        self::assertTrue(Cache::isUnavailable($cache->getServiceVideos('boats', '2410', 'ES')));
        self::assertSame(2, $this->httpCalls());

        // Nothing is cached or held; only the note that keeps the log from filling up.
        self::assertSame(['maradigma_api_logged_api_unreachable'], $this->transientNames('maradigma_'));
    }

    // ------------------------------------------------------------------
    // What is kept, and for how long
    // ------------------------------------------------------------------

    public function testTheLastGoodAnswerIsNotKeptForever(): void
    {
        $this->apiAnswers(self::BOAT);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        $this->laterRequest(8 * 86400);
        $this->apiDown();

        self::assertTrue(Cache::isUnavailable(Cache::forRendering($this->client())->getBoatDetails('2410', 'ES')));
    }

    public function testABoatTheApiNoLongerHasIsNotBroughtBackByALaterFailure(): void
    {
        $this->apiAnswers(self::BOAT);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        // The owner takes the boat off the catalogue: the API says so, and that is the answer.
        $this->laterRequest(2 * 3600);
        $gone = ['status' => 'error', 'message' => 'Service not found'];
        $this->apiAnswers($gone, 404);

        $result = Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');
        self::assertSame($gone, $result);
        self::assertFalse(Cache::isUnavailable($result));

        $this->laterRequest(600);
        $this->apiDown();

        self::assertTrue(Cache::isUnavailable(Cache::forRendering($this->client())->getBoatDetails('2410', 'ES')));
    }

    public function testARefusalThatMayPassDoesNotThrowTheLastGoodAnswerAway(): void
    {
        $this->apiAnswers(self::BOAT);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        // A rejected signature is the API's answer for now, not a boat that is gone.
        $this->laterRequest(2 * 3600);
        $refused = ['status' => 'error', 'message' => 'Invalid signature'];
        $this->apiAnswers($refused, 401);

        self::assertSame($refused, Cache::forRendering($this->client())->getBoatDetails('2410', 'ES'));

        $this->laterRequest(600);
        $this->apiDown();

        $result = Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');
        self::assertSame(self::BOAT['data'], $result['data']);
        self::assertTrue(Cache::isStale($result));
    }

    public function testDayPartCacheSeparatesSlotsAndPagesAndRejectsLegacyAvailability(): void
    {
        $date = ['date_start' => '2027-07-01', 'date_end' => '2027-07-01', 'limit_services' => 1];
        $cache = Cache::forRendering($this->client());
        $this->apiAnswers(['status' => 'success', 'data' => [
            'search_result' => [['id' => 10, 'summary' => ['summary_total' => 650]]], 'total_results' => 1,
        ]]);
        self::assertTrue($cache->getBoatsList($date)['success']);
        self::assertTrue($cache->getBoatsList($date + ['day_part' => 'full_day'])['success']);
        $morning = $date + ['day_part' => 'morning'];
        self::assertFalse($cache->getBoatsList($morning)['success']);

        foreach ([['morning', 0, 3], ['afternoon', 0, 7], ['morning', 1, 21]] as [$part, $offset, $id]) {
            $slot = ['id' => $id, 'start_time' => '09:30:00', 'duration' => 210, 'slot_type' => $part];
            $row = ['id' => $id, 'selected_time_slot' => $slot, 'base_price_total' => 999,
                'summary' => ['found_price_daterange' => true, 'summary_total' => 180 + $id]];
            $this->apiAnswers(['status' => 'success', 'data' => ['search_result' => [$row], 'total_results' => 2]]);
            $page = $cache->getBoatsList($date + ['day_part' => $part, 'offset_services' => $offset]);
            self::assertSame([$row], $page['data']['search_result']);
            self::assertSame(2, $page['data']['total_results']);
        }

        $this->apiDown();
        self::assertSame(3, $cache->getBoatsList($morning + ['offset_services' => 0])['data']['search_result'][0]['id']);
        $this->laterRequest(3600);
        self::assertFalse(Cache::forRendering($this->client())->getBoatsList($morning + ['offset_services' => 0])['success']);
    }

    public function testExplicitDayPartUsesTheDatedTotalEvenWithoutTheLegacyFlag(): void
    {
        $client = $this->client();
        $range = ['date_start' => '2027-07-14', 'date_end' => '2027-07-14'];
        $row = ['id' => 12, 'base_price_total' => 999];
        foreach ([['summary_total' => 650], [], ['summary_total' => 'abc'],
            ['summary_total' => 650, 'found_price_daterange' => false]] as $summary) {
            $this->apiAnswers(['status' => 'success', 'data' => [
                'search_result' => [$row + ['summary' => $summary]], 'total_results' => 1,
            ]]);
            $plain = $client->getBoatsList($range);
            self::assertSame($summary, $plain['data']['search_result'][0]['summary']);
            $page = $client->getBoatsList($range + ['day_part' => 'full_day']);
            if ($summary === ['summary_total' => 650]) {
                $price = $page['data']['search_result'][0]['summary'];
                self::assertTrue($price['found_price_daterange']);
                self::assertSame(650, $price['summary_total']);
            } else {
                self::assertFalse($page['success']);
            }
        }
    }

    public function testDayPartOnlyTravelsWithDatesAndCalendarAvailability(): void
    {
        $client = $this->client();
        $this->apiAnswers(['status' => 'success', 'data' => ['search_result' => [], 'total_results' => 0]]);
        $range = ['date_start' => '2027-07-01', 'date_end' => '2027-07-08'];
        foreach ([$range, ['day_part' => 'morning'], ['day_part' => 'full_day'] + $range,
            ['day_part' => 'afternoon', 'date_end' => '2027-07-01'] + $range] as $i => $filters) {
            self::assertTrue($client->getBoatsList($filters)['success']);
            $call = $GLOBALS['maradigmaTest']['httpCalls'][$i];
            self::assertStringEndsWith('/search-services', $call['url']);
            self::assertSame('POST', $call['args']['method']);
            parse_str($call['args']['body'], $body);
            self::assertSame('boats', $body['id_group']);
            if ($i < 2) {
                self::assertArrayNotHasKey('day_part', $body);
            } else {
                self::assertSame($filters['day_part'], $body['day_part']);
                self::assertSame($filters['date_end'], $body['date_end']);
                self::assertSame('1', $body['only_calendarization']);
            }
        }
        self::assertFalse($client->getBoatsList(['day_part' => 'full_day', 'date_start' => '2027-07-01'])['success']);
        self::assertSame(4, $this->httpCalls());
    }

    public function testHalfDaysRequireOneDateAndMatchingValidSlot(): void
    {
        $client = $this->client();
        $filters = ['day_part' => 'afternoon', 'date_start' => '2027-07-01'];
        foreach (['', '2027-07-02', '2027-02-30'] as $end) {
            self::assertFalse($client->getBoatsList($filters + ['date_end' => $end])['success']);
        }
        self::assertSame(0, $this->httpCalls());

        $slot = ['id' => 42, 'start_time' => '15:30:00', 'duration' => 180, 'slot_type' => 'afternoon'];
        foreach ([['slot_type' => 'morning'], ['id' => 0], ['start_time' => '29:01:00'], ['duration' => -5]] as $bad) {
            $this->apiAnswers(['status' => 'success', 'data' => [
                'search_result' => [['selected_time_slot' => $bad + $slot, 'summary' => ['summary_total' => 200]]], 'total_results' => 1,
            ]]);
            self::assertFalse($client->getBoatsList($filters + ['date_end' => '2027-07-01'])['success']);
        }
    }

    public function testAListingFallsBackToItsLastGoodAnswerButADatedSearchDoesNot(): void
    {
        $filters = ['id_group' => 'boats', 'limit_services' => 10, 'offset_services' => 0, 'term' => 'visitor words'];
        $dated   = $filters + ['date_start' => '2027-07-01', 'date_end' => '2027-07-08'];

        $this->apiAnswers(['status' => 'success', 'data' => [
            'search_result' => [['id' => 2410], ['id' => 3159]],
            'total_results' => 2,
        ]]);
        $cache = Cache::forRendering($this->client());
        $listing = $cache->getBoatsList($filters);
        $cache->getBoatsList($dated);
        self::assertTrue($listing['success']);

        $this->laterRequest(3600);
        $this->apiDown();
        $cache = Cache::forRendering($this->client());

        $old = $cache->getBoatsList($filters);
        self::assertSame($listing['data'], $old['data']);
        self::assertTrue(Cache::isStale($old));

        // Which boats are free on given dates changes with every booking.
        $result = $cache->getBoatsList($dated);
        self::assertFalse($result['success']);
        self::assertTrue(Cache::isUnavailable($result));

        self::assertStringNotContainsString('visitor words', Debugger::read('external-api'));
    }

    public function testAPortfolioListingFallsBackToItsLastGoodScan(): void
    {
        $member = static fn (int $id): array => [
            'uuid_portfolio' => self::PORTFOLIO, 'id_group' => 2, 'id_group_item' => $id, 'position' => null,
        ];
        $this->apiRoutes([
            '/group-portfolio/' . self::PORTFOLIO . '/items' => [
                'status' => 'success', 'data' => [$member(3), $member(1), $member(2)],
                'pagination' => ['limit' => 100, 'offset' => 0],
            ],
            '/group-portfolio/' . self::PORTFOLIO => ['status' => 'success', 'data' => ['uuid' => self::PORTFOLIO, 'id_group' => 2]],
            '/search-services' => ['status' => 'success', 'data' => [
                'search_result' => [['id' => 1], ['id' => 2], ['id' => 3]],
                'total_results' => 3, 'limit' => 100, 'offset' => 0,
            ]],
        ]);
        $firstPage  = ['portfolio' => self::PORTFOLIO, 'limit_services' => 2, 'offset_services' => 0];
        $secondPage = ['portfolio' => self::PORTFOLIO, 'limit_services' => 2, 'offset_services' => 2];

        $fresh = Cache::forRendering($this->client())->getBoatsList($firstPage);
        self::assertSame([3, 1], array_column($fresh['data']['search_result'], 'id'));
        $calls = $this->httpCalls();

        $this->laterRequest(3600);
        $this->apiDown();
        $cache = Cache::forRendering($this->client());

        $old = $cache->getBoatsList($firstPage);
        self::assertSame([3, 1], array_column($old['data']['search_result'], 'id'));
        self::assertTrue(Cache::isStale($old));
        self::assertSame($calls + 1, $this->httpCalls());

        // The other pages of the listing come from the same scan, without asking.
        $rest = $cache->getBoatsList($secondPage);
        self::assertSame([2], array_column($rest['data']['search_result'], 'id'));
        self::assertSame($calls + 1, $this->httpCalls());
    }

    public function testAListingOfChosenBoatsBuiltFromOldAnswersIsNotKeptAsCurrent(): void
    {
        $search = new \ReflectionMethod(ShortcodeRegistry::class, 'searchSelectedBoats');
        $filters = ['id_group' => 'boats', 'limit_services' => 10, 'offset_services' => 0];
        $ids = static fn (array $result): array => array_column($result['data']['search_result'] ?? [], 'id');

        $this->apiAnswers(['status' => 'success', 'data' => [
            'search_result' => [['id' => 2410], ['id' => 3159], ['id' => 236]],
            'total_results' => 3,
        ]]);
        $chosen = $search->invoke(null, Cache::forRendering($this->client()), $filters, [236, 2410], 'es');
        self::assertSame([236, 2410], $ids($chosen));
        self::assertCount(1, $this->transientNames('maradigma_boats_selected_'), 'A current scan is kept for ten minutes.');

        $this->laterRequest(3600);
        $this->apiDown();
        $chosen = $search->invoke(null, Cache::forRendering($this->client()), $filters, [236, 2410], 'es');

        // The visitor still gets the boats, from the last good listing...
        self::assertSame([236, 2410], $ids($chosen));
        // ...but that listing is not stored again: it would outlive the failure, out of sight of the cache layer.
        self::assertSame([], $this->transientNames('maradigma_boats_selected_'));
    }

    // ------------------------------------------------------------------
    // Not waiting again and again for an API that does not answer
    // ------------------------------------------------------------------

    public function testAnOutageCostsAPageTwoAttemptsAtMost(): void
    {
        $this->apiAnswers(self::BOAT);
        $cache = Cache::forRendering($this->client());
        $cache->getBoatDetails('2410', 'ES');
        $cache->getBoatDetails('2410', 'ES', ['expand' => ['service_prices']]);
        $cache->getBoatDetails('2410', 'ES', ['expand' => ['service_equipments']]);
        self::assertSame(3, $this->httpCalls());

        $this->laterRequest(2 * 3600);
        $this->apiDown();
        $cache = Cache::forRendering($this->client());

        // The first block waits for the API; the second finds out that it is not just that read.
        self::assertTrue(Cache::isStale($cache->getBoatDetails('2410', 'ES')));
        self::assertTrue(Cache::isStale($cache->getBoatDetails('2410', 'ES', ['expand' => ['service_prices']])));
        self::assertSame(5, $this->httpCalls());

        // From there on the page answers from what it has: an old copy, or nothing.
        self::assertTrue(Cache::isStale($cache->getBoatDetails('2410', 'ES', ['expand' => ['service_equipments']])));
        self::assertTrue(Cache::isUnavailable($cache->getServiceVideos('boats', '2410', 'ES')));
        self::assertSame(5, $this->httpCalls());
    }

    public function testWhileTheApiIsDownOneReadEveryHalfMinuteChecksAndTheRestDoNotWait(): void
    {
        $this->apiAnswers(self::BOAT);
        $cache = Cache::forRendering($this->client());
        foreach (['2410', '3159', '236', '2791'] as $boat) {
            $cache->getBoatDetails($boat, 'ES');
        }
        self::assertSame(4, $this->httpCalls());

        // The outage starts: one page view settles it with two attempts.
        $this->laterRequest(2 * 3600);
        $this->apiDown();
        $cache = Cache::forRendering($this->client());
        $cache->getBoatDetails('2410', 'ES');
        $cache->getBoatDetails('3159', 'ES');
        self::assertSame(6, $this->httpCalls());

        // Other visitors, in the next seconds: old copies, and no waiting.
        foreach ([5, 10, 10] as $seconds) {
            $this->laterRequest($seconds);
            $cache = Cache::forRendering($this->client());
            self::assertTrue(Cache::isStale($cache->getBoatDetails('236', 'ES')));
            self::assertTrue(Cache::isStale($cache->getBoatDetails('2791', 'ES')));
        }
        self::assertSame(6, $this->httpCalls());

        // Half a minute after the last check, one read checks again...
        $this->laterRequest(10);
        $cache = Cache::forRendering($this->client());
        self::assertTrue(Cache::isStale($cache->getBoatDetails('236', 'ES')));
        self::assertSame(7, $this->httpCalls());

        // ...and it is the only one that does.
        self::assertTrue(Cache::isStale($cache->getBoatDetails('2791', 'ES')));
        $this->laterRequest(5);
        self::assertTrue(Cache::isStale(Cache::forRendering($this->client())->getBoatDetails('2791', 'ES')));
        self::assertSame(7, $this->httpCalls());
    }

    public function testThePageIsBackToNormalWithTheFirstAnswer(): void
    {
        $this->apiAnswers(self::BOAT);
        $cache = Cache::forRendering($this->client());
        $cache->getBoatDetails('2410', 'ES');
        $cache->getBoatDetails('3159', 'ES');
        $cache->getBoatDetails('236', 'ES');

        $this->laterRequest(2 * 3600);
        $this->apiDown();
        $cache = Cache::forRendering($this->client());
        $cache->getBoatDetails('2410', 'ES');
        $cache->getBoatDetails('3159', 'ES');
        self::assertSame(5, $this->httpCalls());

        // The API comes back. The read whose turn it is to check gets current data...
        $this->laterRequest(31);
        $newer = ['status' => 'success', 'data' => ['id' => 236, 'service_name' => 'Abacus 61 (2027)']];
        $this->apiAnswers($newer);
        $cache = Cache::forRendering($this->client());

        self::assertSame($newer, $cache->getBoatDetails('236', 'ES'));
        self::assertSame(6, $this->httpCalls());

        // ...and so does a boat nobody had asked for before, right away.
        self::assertSame($newer, $cache->getBoatDetails('3113', 'ES'));
        self::assertSame(7, $this->httpCalls());
        self::assertSame([], $this->transientNames('maradigma_api_outage'));
        self::assertSame([], $this->transientNames('maradigma_api_probe'));

        // The reads that had failed are asked again once their minute is over.
        $this->laterRequest(40);
        self::assertSame($newer, Cache::forRendering($this->client())->getBoatDetails('2410', 'ES'));
        self::assertSame(8, $this->httpCalls());
    }

    public function testOneFailingReadDoesNotHoldBackTheRestOfThePage(): void
    {
        // The videos of this boat time out; everything else answers.
        $this->apiRoutes(['/videos' => null, '/services/boats/' => self::BOAT]);
        $cache = Cache::forRendering($this->client());

        self::assertTrue(Cache::isUnavailable($cache->getServiceVideos('boats', '2410', 'ES')));
        self::assertSame(self::BOAT, $cache->getBoatDetails('2410', 'ES'));
        self::assertSame(self::BOAT, $cache->getBoatDetails('2410', 'ES', ['expand' => ['service_prices']]));
        self::assertSame(self::BOAT, $cache->getBoatDetails('2410', 'ES', ['expand' => ['service_equipments']]));
        self::assertSame(4, $this->httpCalls());
    }

    public function testAReadThatKeepsFailingIsAskedOnceAMinute(): void
    {
        $this->apiRoutes(['/videos' => null, '/services/boats/' => self::BOAT]);

        Cache::forRendering($this->client())->getServiceVideos('boats', '2410', 'ES');
        self::assertSame(1, $this->httpCalls());

        // The same page, viewed again and again: its videos are left alone.
        foreach ([10, 20, 20] as $seconds) {
            $this->laterRequest($seconds);
            self::assertTrue(Cache::isUnavailable(
                Cache::forRendering($this->client())->getServiceVideos('boats', '2410', 'ES')
            ));
        }
        self::assertSame(1, $this->httpCalls());

        $this->laterRequest(11);
        Cache::forRendering($this->client())->getServiceVideos('boats', '2410', 'ES');
        self::assertSame(2, $this->httpCalls());
    }

    public function testOneReadThatAlwaysFailsDoesNotLeaveTheRestOfTheSiteOnOldData(): void
    {
        $name = 'Pardo 38';
        $GLOBALS['maradigmaTest']['http'] = static function (string $url) use (&$name) {
            if (str_contains($url, '/videos')) {
                return new \WP_Error('http_request_failed', self::TIMEOUT);
            }

            return [
                'response' => ['code' => 200],
                'headers'  => [],
                'body'     => (string) json_encode(['status' => 'success', 'data' => ['id' => 236, 'service_name' => $name]]),
            ];
        };

        // One page is viewed every 30 seconds for three hours, and its videos time out every time.
        // Another boat is renamed in Maradigma meanwhile.
        $seen = [];
        for ($view = 0; $view < 360; $view++) {
            $this->laterRequest(30);
            if ($view === 200) {
                $name = 'Pardo 38 (renamed)';
            }

            Cache::forRendering($this->client())->getServiceVideos('boats', '2410', 'ES');

            $this->laterRequest(0);
            $other = Cache::forRendering($this->client())->getBoatDetails('236', 'ES');
            $seen[$other['data']['service_name']] = ($seen[$other['data']['service_name']] ?? 0) + (Cache::isStale($other) ? 0 : 1);
        }

        // The other page was never served an old copy, and picked up the new name
        // when its cached answer ran out.
        self::assertSame(['Pardo 38' => 240, 'Pardo 38 (renamed)' => 120], $seen);

        // The failing read cost one wait a minute, not one per page view.
        self::assertSame(180 + 3, $this->httpCalls());
    }

    public function testAServerErrorOnOneReadFallsBackWithoutHoldingTheOthers(): void
    {
        $this->apiAnswers(self::BOAT);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        $this->laterRequest(2 * 3600);
        $this->apiAnswers(['status' => 'error', 'message' => 'Internal error'], 500);
        $cache = Cache::forRendering($this->client());

        self::assertTrue(Cache::isStale($cache->getBoatDetails('2410', 'ES')));

        // The API answered: the same read is asked again by the next visitor, and so are the others.
        $this->laterRequest(5);
        $cache = Cache::forRendering($this->client());
        self::assertTrue(Cache::isStale($cache->getBoatDetails('2410', 'ES')));
        $this->apiAnswers(self::VIDEOS);
        self::assertSame(self::VIDEOS, $cache->getServiceVideos('boats', '2410', 'ES'));
        self::assertSame(4, $this->httpCalls());
    }

    public function testABoatWithoutTheRequiredDataDoesNotMakeEveryVisitorWaitDuringAnOutage(): void
    {
        // A boat with no prices: its answer is never good enough to be a cache hit,
        // so every page view asks the API again.
        $noPrices = ['status' => 'success', 'data' => ['id' => 2410, 'prices' => []]];
        $this->apiAnswers($noPrices);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES', [], ['prices']);
        $this->laterRequest(30);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES', [], ['prices']);
        self::assertSame(2, $this->httpCalls());

        $this->laterRequest(30);
        $this->apiDown();

        // The first visitor of the outage waits for the API; the block gets what it always got.
        $result = Cache::forRendering($this->client())->getBoatDetails('2410', 'ES', [], ['prices']);
        self::assertSame($noPrices['data'], $result['data']);
        self::assertSame(3, $this->httpCalls());

        // The next ones do not.
        $this->laterRequest(10);
        $result = Cache::forRendering($this->client())->getBoatDetails('2410', 'ES', [], ['prices']);
        self::assertSame($noPrices['data'], $result['data']);
        self::assertSame(3, $this->httpCalls());
    }

    // ------------------------------------------------------------------
    // The strict cache: sync, booking and admin code
    // ------------------------------------------------------------------

    public function testStrictCacheStillThrowsAndNeverServesAnOldAnswer(): void
    {
        $this->apiAnswers(self::BOAT);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        $this->laterRequest(2 * 3600);
        $this->apiDown();

        // Sync and booking code must know that the API failed.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP request error: ' . self::TIMEOUT);

        (new Cache($this->client()))->getBoatDetails('2410', 'ES');
    }

    public function testStrictCacheIsNotHeldBackByAnOutageSeenWhileRendering(): void
    {
        $this->apiDown();
        $cache = Cache::forRendering($this->client());
        $cache->getBoatDetails('2410', 'ES');
        $cache->getBoatDetails('3159', 'ES');

        $this->apiAnswers(self::BOAT);

        self::assertSame(self::BOAT, (new Cache($this->client()))->getBoatDetails('2410', 'ES'));
    }

    // ------------------------------------------------------------------
    // The trace a failure leaves
    // ------------------------------------------------------------------

    public function testTheFailureIsLoggedWithoutCredentialsOrResponseBodies(): void
    {
        $this->apiDown();
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        $this->laterRequest(1800);
        $this->apiAnswersRaw('<html><body><h1>502 Bad Gateway</h1><p>upstream-secret-marker</p></body></html>', 502);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        $entries = $this->logEntries();

        self::assertCount(2, $entries);
        self::assertSame('error', $entries[0]['level']);
        self::assertSame('api_unreachable', $entries[0]['message']);
        self::assertSame('boat_details', $entries[0]['context']['operation']);
        self::assertSame('2410', $entries[0]['context']['boat']);
        self::assertSame('ES', $entries[0]['context']['language']);
        self::assertSame(ExternalApiClient::FAILURE_UNREACHABLE, $entries[0]['context']['kind']);
        self::assertSame('HTTP request error: ' . self::TIMEOUT, $entries[0]['context']['detail']);
        self::assertSame(502, $entries[1]['context']['status_code']);
        self::assertSame('Invalid JSON response (502)', $entries[1]['context']['detail']);

        $log = Debugger::read('external-api');
        self::assertStringNotContainsString(self::PUBLIC_KEY, $log);
        self::assertStringNotContainsString(self::SECRET_KEY, $log);
        self::assertStringNotContainsString('upstream-secret-marker', $log);
        self::assertStringNotContainsString(hash_hmac('sha256', '', self::SECRET_KEY), $log);
    }

    public function testAFailureThatLastsIsNotLoggedOnEveryPageView(): void
    {
        $this->apiDown();

        // Ten minutes of page views with the API down.
        for ($request = 0; $request < 60; $request++) {
            Cache::forRendering($this->client())->getBoatDetails((string) (2000 + $request), 'ES');
            $this->laterRequest(10);
        }

        self::assertCount(1, $this->logEntries());

        // It is still down a quarter of an hour later: one more line.
        $this->laterRequest(600);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        self::assertCount(2, $this->logEntries());
    }

    public function testAFailureOfTheApiItselfLeavesATraceWithDebuggingOff(): void
    {
        $this->apiAnswersRaw('<b>Fatal error</b>: Uncaught TypeError in /var/www/api/controller.php', 500);

        $result = Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');
        $this->laterRequest(5);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        self::assertTrue(Cache::isUnavailable($result));

        $entries = $this->logEntries();
        self::assertCount(1, $entries);
        self::assertSame('error', $entries[0]['level']);
        self::assertSame('api_request_failed', $entries[0]['message']);
        self::assertSame(ExternalApiClient::FAILURE_SERVER_ERROR, $entries[0]['context']['kind']);
        self::assertSame('Invalid JSON response (500)', $entries[0]['context']['detail']);
        self::assertStringNotContainsString('controller.php', Debugger::read('external-api'));
        self::assertSame(2, $this->httpCalls(), 'It answered, so the next visitor asks again.');
    }

    public function testAPageThatCouldNotGetItsDataIsKeptOutOfPageCaches(): void
    {
        $this->apiAnswers(self::BOAT);
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        self::assertFalse(defined('DONOTCACHEPAGE'), 'A normal render is cacheable.');

        $this->laterRequest(2 * 3600);
        $this->apiDown();
        Cache::forRendering($this->client())->getBoatDetails('2410', 'ES');

        self::assertTrue(defined('DONOTCACHEPAGE') && DONOTCACHEPAGE);
        self::assertTrue(headers_sent() || $GLOBALS['maradigmaTest']['nocacheHeaders'] === 1);
    }

    public function testAReadThatHadNothingToGiveIsCountedSoABlankBlockCanTellWhy(): void
    {
        $this->apiAnswers(self::BOAT);
        $cache = Cache::forRendering($this->client());
        $cache->getBoatDetails('2410', 'ES');

        self::assertSame(0, Cache::unavailableReads(), 'A good answer is not a failure.');

        $this->laterRequest(2 * 3600);
        $this->apiDown();
        $cache = Cache::forRendering($this->client());
        $cache->getBoatDetails('2410', 'ES');

        self::assertSame(0, Cache::unavailableReads(), 'The last good answer was at hand: the block is painted.');

        $cache->getBoatDetails('9999', 'ES');
        self::assertSame(1, Cache::unavailableReads());

        // Held back without asking the API: still a read with nothing to give.
        $cache->getServiceVideos('boats', '9999', 'ES');
        $cache->getServiceVideos('boats', '9999', 'ES');
        self::assertSame(3, Cache::unavailableReads());

        // A failure that reached the block as an exception leaves it blank as well.
        Cache::logRenderFailure('boat_details', new RuntimeException('Broken underneath'), ['boat' => '2410']);
        self::assertSame(4, Cache::unavailableReads());

        $this->laterRequest(5);
        self::assertSame(0, Cache::unavailableReads(), 'Each request counts its own.');
    }

    public function testAStrictReadThatFailsIsNotCountedAsABlankBlock(): void
    {
        $this->apiDown();

        try {
            (new Cache($this->client()))->getBoatDetails('2410', 'ES');
            self::fail('The strict cache leaves the failure to its caller.');
        } catch (RuntimeException $e) {
            self::assertSame(0, Cache::unavailableReads());
        }
    }

    public function testClientTellsAFailureFromAnAnswer(): void
    {
        $client = $this->client();

        $this->apiAnswers(self::BOAT);
        $client->getServiceByIdOrSlug('boats', '2410');
        $afterSuccess = $client->getLastFailure();

        $this->apiAnswers(['status' => 'error', 'message' => 'Service not found'], 404);
        $client->getServiceByIdOrSlug('boats', '9999');
        $afterNotFound = $client->getLastFailure();

        $this->apiAnswers(['status' => 'error'], 500);
        $client->getServiceByIdOrSlug('boats', '2410');
        $afterServerError = $client->getLastFailure();

        $this->apiAnswers(['message' => 'Service Unavailable'], 503);
        $client->getServiceByIdOrSlug('boats', '2410');
        $afterGatewayError = $client->getLastFailure();

        $this->apiAnswers(['message' => 'Too Many Requests'], 429);
        $client->getServiceByIdOrSlug('boats', '2410');
        $afterRateLimit = $client->getLastFailure();

        $this->apiDown();
        $failedList = $client->getBoatsList(['limit_services' => 1]);
        $afterTimeout = $client->getLastFailure();

        // A listing that makes no request must not inherit the failure of the previous one.
        $invalidList = $client->getBoatsList(['portfolio' => 'not-a-uuid']);
        $afterNoRequest = $client->getLastFailure();

        self::assertNull($afterSuccess);
        self::assertNull($afterNotFound, 'A boat that does not exist is an answer.');
        self::assertSame(
            ['kind' => ExternalApiClient::FAILURE_SERVER_ERROR, 'status' => 500, 'detail' => 'HTTP 500'],
            $afterServerError,
            'One request failing does not mean that the API is down.'
        );
        self::assertSame(
            ['kind' => ExternalApiClient::FAILURE_UNREACHABLE, 'status' => 503, 'detail' => 'HTTP 503'],
            $afterGatewayError
        );
        self::assertSame(
            ['kind' => ExternalApiClient::FAILURE_UNREACHABLE, 'status' => 429, 'detail' => 'HTTP 429'],
            $afterRateLimit,
            'Asked to slow down, the plugin holds back.'
        );
        self::assertFalse($failedList['success']);
        self::assertSame(
            ['kind' => ExternalApiClient::FAILURE_UNREACHABLE, 'status' => 0, 'detail' => 'HTTP request error: ' . self::TIMEOUT],
            $afterTimeout
        );
        self::assertFalse($invalidList['success']);
        self::assertNull($afterNoRequest);
    }

    private function client(): ExternalApiClient
    {
        return new ExternalApiClient(
            'https://api.example.test/v1',
            self::PUBLIC_KEY,
            self::SECRET_KEY,
            'charter.example.test',
            'es_ES'
        );
    }

    private function apiDown(): void
    {
        $GLOBALS['maradigmaTest']['http'] = static fn (): \WP_Error => new \WP_Error('http_request_failed', self::TIMEOUT);
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function apiAnswers(array $payload, int $status = 200): void
    {
        $this->apiAnswersRaw((string) json_encode($payload), $status);
    }

    private function apiAnswersRaw(string $body, int $status): void
    {
        $GLOBALS['maradigmaTest']['http'] = static fn (): array => [
            'response' => ['code' => $status],
            'headers'  => ['content-type' => 'application/json'],
            'body'     => $body,
        ];
    }

    /**
     * Answers by the first URL fragment that matches: a payload, or null for a request that times out.
     *
     * @param array<string,array<string,mixed>|null> $routes
     */
    private function apiRoutes(array $routes): void
    {
        $GLOBALS['maradigmaTest']['http'] = static function (string $url) use ($routes) {
            foreach ($routes as $fragment => $payload) {
                if (!str_contains($url, $fragment)) {
                    continue;
                }

                return $payload === null
                    ? new \WP_Error('http_request_failed', self::TIMEOUT)
                    : ['response' => ['code' => 200], 'headers' => [], 'body' => (string) json_encode($payload)];
            }

            return ['response' => ['code' => 404], 'headers' => [], 'body' => '{"status":"error","message":"Not found"}'];
        };
    }

    private function httpCalls(): int
    {
        return count($GLOBALS['maradigmaTest']['httpCalls']);
    }

    /**
     * @return list<string>
     */
    private function transientNames(string $prefix): array
    {
        return array_values(array_filter(
            array_keys($GLOBALS['maradigmaTest']['transients']),
            static fn (string $name): bool => str_starts_with($name, $prefix)
        ));
    }

    /**
     * A later page view: the clock moves on and nothing of the previous request is remembered.
     */
    private function laterRequest(int $secondsLater): void
    {
        $GLOBALS['maradigmaTest']['now'] += $secondsLater;
        Cache::resetRequestState();
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function logEntries(): array
    {
        $entries = [];
        foreach (preg_split('/\R/', trim(Debugger::read('external-api'))) ?: [] as $line) {
            if ($line !== '') {
                $entries[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            }
        }

        return $entries;
    }
}
