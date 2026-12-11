<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use ProcessWire\HookEvent;
use ProcessWire\Page;

/**
 * Integration coverage for FrontendLoginRegister::setPageVisitedSession(), which is hooked after
 * Page::render and stores the last visited frontend page in the session ("prevPage") for the
 * redirect after login.
 *
 * The $page API variable and the session value are restored in tearDown().
 */
final class PageTrackingIntegrationTest extends IntegrationTestCase
{
    private bool $stateSaved = false;

    private mixed $originalPage = null;

    private mixed $originalPrevPage = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalPage = $this->wire('page');
        $this->originalPrevPage = $this->wire('session')->get('prevPage');
        $this->stateSaved = true;
    }

    protected function tearDown(): void
    {
        if ($this->stateSaved) {
            \ProcessWire\wire()->wire('page', $this->originalPage);
            if ($this->originalPrevPage === null) {
                $this->wire('session')->remove('prevPage');
            } else {
                $this->wire('session')->set('prevPage', $this->originalPrevPage);
            }
            $this->stateSaved = false;
        }
        parent::tearDown();
    }

    public function testStoresTheRequestedPage(): void
    {
        $requested = $this->findFrontendPageOrSkip();
        $this->setRequestedPage($requested);
        $this->wire('session')->remove('prevPage');

        $this->track($requested);

        $this->assertSame($requested->id, (int)$this->wire('session')->get('prevPage'));
    }

    /**
     * Regression test: rendering another page inside a template ($otherPage->render()) overwrote
     * the stored page with the partially rendered page.
     */
    public function testDoesNotStoreAPageRenderedInsideTheRequestedPage(): void
    {
        $requested = $this->findFrontendPageOrSkip();
        $other = $this->wire('pages')->get(1);
        if ($other->id === $requested->id) {
            $this->markTestSkipped('No second frontend page found.');
        }
        $this->setRequestedPage($requested);
        $this->wire('session')->set('prevPage', $requested->id);

        $this->track($other);

        $this->assertSame($requested->id, (int)$this->wire('session')->get('prevPage'));
    }

    private function track(Page $renderedPage): void
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        $module->setPageVisitedSession(new HookEvent(['object' => $renderedPage]));
    }

    private function setRequestedPage(Page $page): void
    {
        \ProcessWire\wire()->wire('page', $page);
    }

    private function findFrontendPageOrSkip(): Page
    {
        // pages of this module are never tracked - take the first other page
        $candidates = $this->wire('pages')->find(
            'parent=1, template!=admin, id!=' . (int)$this->wire('config')->http404PageID . ', include=hidden'
        );
        $page = new \ProcessWire\NullPage();
        foreach ($candidates as $candidate) {
            if (!str_starts_with((string)$candidate->template->name, 'fl_')) {
                $page = $candidate;
                break;
            }
        }
        if (!$page->id) {
            $this->markTestSkipped('No frontend page below the homepage found.');
        }
        return $page;
    }
}
