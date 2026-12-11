<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

// Loaded directly instead of relying on Composer's classmap autoloading - same as the other
// helper tests in this directory.
require_once __DIR__ . '/../../helpers/PageTrackingHelper.php';

use FrontendLoginRegister\PageTrackingHelper;
use PHPUnit\Framework\TestCase;

/*
 * Unit tests for FrontendLoginRegister\PageTrackingHelper.
 * These need no ProcessWire bootstrap at all - PageTrackingHelper is pure PHP.
 */
final class PageTrackingHelperTest extends TestCase
{
    /**
     * Arguments for a normal, trackable frontend request - each test changes one of them
     */
    private function args(array $overrides = []): array
    {
        return array_values(array_merge([
            'renderedPageId' => 1050,
            'requestedPageId' => 1050,
            'rootParentId' => 1020,
            'templateName' => 'basic-page',
            'isAjax' => false,
            'http404PageId' => 27,
            'storedPageId' => null,
        ], $overrides));
    }

    public function testTracksTheRequestedFrontendPage(): void
    {
        $this->assertTrue(PageTrackingHelper::shouldTrack(...$this->args()));
    }

    /**
     * Regression test: a page rendered inside another page (fe $child->render() in a template)
     * overwrote the previously visited page.
     */
    public function testDoesNotTrackAPageRenderedInsideAnotherPage(): void
    {
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args(['requestedPageId' => 1001])));
    }

    public function testDoesNotTrackIfThereIsNoRequestedPage(): void
    {
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args(['renderedPageId' => 0, 'requestedPageId' => 0])));
    }

    public function testDoesNotTrackAjaxRequests(): void
    {
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args(['isAjax' => true])));
    }

    public function testDoesNotTrackThe404Page(): void
    {
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args([
            'renderedPageId' => 27,
            'requestedPageId' => 27,
        ])));
    }

    public function testDoesNotTrackAdminPages(): void
    {
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args(['rootParentId' => 2])));
    }

    public function testDoesNotTrackTheLoginAndLogoutPages(): void
    {
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args(['templateName' => 'fl_loginpage'])));
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args(['templateName' => 'fl_logoutpage'])));
    }

    public static function modulePageTemplateProvider(): array
    {
        $templates = [
            'fl_registerpage', 'fl_profilepage', 'fl_forgotlogindatapage', 'fl_recoverylogindatapage',
            'fl_activationpage', 'fl_deleterequestpage', 'fl_deleteaccountpage', 'fl_unlockaccountpage',
        ];
        return array_combine($templates, array_map(fn (string $template): array => [$template], $templates));
    }

    /**
     * Regression test: after login, "redirect to the previous page" led to fe the activation page
     * (without code), which redirected to the homepage at once
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('modulePageTemplateProvider')]
    public function testDoesNotTrackAnyPageOfTheModule(string $template): void
    {
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args(['templateName' => $template])));
    }

    public function testTracksTemplatesWhichOnlyContainTheModulePrefix(): void
    {
        $this->assertTrue(PageTrackingHelper::shouldTrack(...$this->args(['templateName' => 'shop_fl_page'])));
    }

    public function testDoesNotWriteTheSamePageAgain(): void
    {
        $this->assertFalse(PageTrackingHelper::shouldTrack(...$this->args(['storedPageId' => 1050])));
        $this->assertTrue(PageTrackingHelper::shouldTrack(...$this->args(['storedPageId' => 1040])));
    }
}
