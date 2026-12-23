<?php

declare(strict_types=1);

namespace Maradigma\Tests\Unit;

use Maradigma\SettingsPage;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SettingsBoatBindingTest extends TestCase
{
    protected function setUp(): void
    {
        require_once __DIR__ . '/Fixtures/settings-wordpress-stubs.php';
    }

    /**
     * WordPress sanitizes a new option twice: in update_option() and again in add_option().
     */
    public function testTheFirstSaveKeepsTheChosenContentTypes(): void
    {
        $saved = SettingsPage::sanitizeSettings([
            'boat_binding_post_types_present' => '1',
            'boat_binding_post_types' => ['page', 'product'],
        ]);

        self::assertSame(['page', 'product'], $saved['boat_binding_post_types']);
        self::assertSame(['page', 'product'], SettingsPage::sanitizeSettings($saved)['boat_binding_post_types']);
    }

    public function testTheFirstSaveKeepsAnEmptyChoice(): void
    {
        $saved = SettingsPage::sanitizeSettings(['boat_binding_post_types_present' => '1']);

        self::assertSame([], $saved['boat_binding_post_types']);
        self::assertSame([], SettingsPage::sanitizeSettings($saved)['boat_binding_post_types']);
    }

    public function testUnknownContentTypesAreRejected(): void
    {
        $saved = SettingsPage::sanitizeSettings(['boat_binding_post_types' => ['product', 'attachment', 'other']]);

        self::assertSame(['product'], $saved['boat_binding_post_types']);
    }

    public function testAFormWithoutTheFieldKeepsTheSavedChoice(): void
    {
        $GLOBALS['maradigmaTestOptions']['maradigma_settings'] = ['boat_binding_post_types' => ['product']];

        self::assertSame(['product'], SettingsPage::sanitizeSettings([])['boat_binding_post_types']);
    }
}
