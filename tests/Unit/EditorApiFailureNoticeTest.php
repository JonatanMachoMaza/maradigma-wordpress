<?php

declare(strict_types=1);

namespace Maradigma\Tests\Unit;

use Maradigma\Cache;
use Maradigma\Integrations\Gutenberg\GutenbergIntegration;
use Maradigma\ShortcodeRegistry;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * What the block editor shows when the Maradigma API fails and a block has
 * nothing to paint: its author is told why it is blank, a visitor is not.
 *
 * The block under test is registered the way every Maradigma block is, and
 * paints through a shortcode renderer, as nearly all of them do.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EditorApiFailureNoticeTest extends TestCase
{
    private const TIMEOUT = 'cURL error 28: Operation timed out after 10001 milliseconds';
    private const NOTICE  = 'Unable to load boat data from Maradigma.';
    private const BOAT    = ['status' => 'success', 'data' => ['id' => 2410, 'service_name' => 'Pardo 38']];

    protected function setUp(): void
    {
        require_once __DIR__ . '/Fixtures/api-failure-wordpress-stubs.php';

        $GLOBALS['maradigmaTest']['options']['maradigma_settings'] = [
            'external_api_key' => 'pk_test_public_key',
            'api_secret'       => 'sk_test_secret_key',
        ];

        GutenbergIntegration::registerBlock(
            dirname(__DIR__, 2) . '/integrations/Gutenberg/Blocks/boat-title',
            static fn (array $attributes): string => ShortcodeRegistry::renderBoatField($attributes)
        );
    }

    public function testTheEditorIsToldWhyABlockIsBlankWhenTheApiIsDown(): void
    {
        $this->apiDown();
        $this->inTheEditor();

        $html = $this->renderBlock(['id' => '2410', 'field' => 'service_name']);

        self::assertStringContainsString(self::NOTICE, $html);
        self::assertStringContainsString('maradigma-gutenberg-notice', $html);
        self::assertStringContainsString('maradigma-gutenberg-block--boat-title', $html, 'Inside the wrapper of the block.');
    }

    public function testTheBlockPreviewOfTheEditorIsToldAsWell(): void
    {
        // The preview of a dynamic block is a REST request, not an admin page.
        define('REST_REQUEST', true);
        $_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/block-renderer/maradigma/boat-title?context=edit&post_id=2015';
        $GLOBALS['maradigmaTest']['capabilities'] = ['edit_posts'];
        $this->apiDown();

        self::assertStringContainsString(self::NOTICE, $this->renderBlock(['id' => '2410', 'field' => 'service_name']));
    }

    public function testAVisitorGetsNoBlockAndNoNotice(): void
    {
        $this->apiDown();

        self::assertSame('', $this->renderBlock(['id' => '2410', 'field' => 'service_name']));
        self::assertSame(1, Cache::unavailableReads(), 'The read did fail.');
    }

    public function testAVisitorIsNotToldThroughAdminAjaxEither(): void
    {
        // admin-ajax.php is the admin area for anyone, signed in or not.
        $GLOBALS['maradigmaTest']['isAdmin'] = true;
        $this->apiDown();

        self::assertSame('', $this->renderBlock(['id' => '2410', 'field' => 'service_name']));
    }

    public function testAnEditorBrowsingThePublicPageGetsNoNoticeEither(): void
    {
        $GLOBALS['maradigmaTest']['capabilities'] = ['edit_posts'];
        $this->apiDown();

        self::assertSame('', $this->renderBlock(['id' => '2410', 'field' => 'service_name']));
    }

    public function testWhatTheAuthorWroteForAMissingValueIsNotReplacedByTheNotice(): void
    {
        $this->apiDown();
        $this->inTheEditor();

        $html = $this->renderBlock(['id' => '2410', 'field' => 'service_name', 'fallback' => 'Ask us']);

        self::assertStringContainsString('Ask us', $html);
        self::assertStringNotContainsString(self::NOTICE, $html);
    }

    public function testABlockThatIsReallyEmptyStaysBlankInTheEditor(): void
    {
        $this->apiAnswers(self::BOAT);
        $this->inTheEditor();

        self::assertSame('', $this->renderBlock(['id' => '2410', 'field' => 'boat_alias']));
    }

    public function testABlockWithItsLastGoodAnswerShowsItInTheEditor(): void
    {
        $this->apiAnswers(self::BOAT);
        $this->inTheEditor();

        self::assertStringContainsString('Pardo 38', $this->renderBlock(['id' => '2410', 'field' => 'service_name']));

        $GLOBALS['maradigmaTest']['now'] += 2 * 3600;
        Cache::resetRequestState();
        $this->apiDown();

        $html = $this->renderBlock(['id' => '2410', 'field' => 'service_name']);

        self::assertStringContainsString('Pardo 38', $html);
        self::assertStringNotContainsString(self::NOTICE, $html);
    }

    public function testAFailureOfAnotherBlockDoesNotExplainThisOne(): void
    {
        $this->inTheEditor();

        // An earlier block of the same request could not get its data...
        $this->apiDown();
        self::assertStringContainsString(self::NOTICE, $this->renderBlock(['id' => '9999', 'field' => 'service_name']));

        // ...and this one has its boat, with nothing in the field it shows.
        $this->apiAnswers(self::BOAT);
        self::assertSame('', $this->renderBlock(['id' => '2410', 'field' => 'boat_alias']));
    }

    /**
     * @param array<string,mixed> $attributes
     */
    private function renderBlock(array $attributes): string
    {
        return (string) ($GLOBALS['maradigmaTest']['blocks']['boat-title']['render_callback'])($attributes, '', null);
    }

    private function inTheEditor(): void
    {
        $GLOBALS['maradigmaTest']['isAdmin']      = true;
        $GLOBALS['maradigmaTest']['capabilities'] = ['edit_posts'];
    }

    private function apiDown(): void
    {
        $GLOBALS['maradigmaTest']['http'] = static fn (): \WP_Error => new \WP_Error('http_request_failed', self::TIMEOUT);
    }

    /**
     * @param array<string,mixed> $payload
     */
    private function apiAnswers(array $payload): void
    {
        $GLOBALS['maradigmaTest']['http'] = static fn (): array => [
            'response' => ['code' => 200],
            'headers'  => ['content-type' => 'application/json'],
            'body'     => (string) json_encode($payload),
        ];
    }
}
