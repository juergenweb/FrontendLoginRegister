<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use FrontendLoginRegister\FrontendSwitchHelper;
use ProcessWire\Fieldgroup;
use ProcessWire\FrontendLoginRegister;
use ProcessWire\HookEvent;
use ProcessWire\InputfieldToggle;
use ProcessWire\InputfieldWrapper;
use ProcessWire\Page;
use ProcessWire\Template;
use ReflectionMethod;

/**
 * Integration coverage for the main switch of the frontend component (input_frontend_enabled):
 * - the switch is the first field of the module configuration and switched on by default
 * - switching off hides the visible pages and marks them, already hidden pages stay unmarked
 * - switching on makes only the marked pages visible again
 * - the save hooks only react to configs of this module that contain the switch
 * - visitors cannot view the pages of the module, superusers can and see a notice
 *
 * The hide/restore tests use pages of a temporary test template, so the real pages of the
 * module are never changed.
 */
final class FrontendSwitchIntegrationTest extends IntegrationTestCase
{
    /** @var Page[] */
    private array $createdPages = [];

    private ?Template $template = null;

    private ?Fieldgroup $fieldgroup = null;

    protected function tearDown(): void
    {
        if (FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown();
            return;
        }
        foreach ($this->createdPages as $page) {
            $this->wire('pages')->uncache($page);
            $fresh = $this->wire('pages')->get('id=' . $page->id . ', include=all');
            if ($fresh->id) {
                $fresh->meta()->remove(FrontendSwitchHelper::HIDDEN_MARK);
                $this->wire('pages')->delete($fresh, true);
            }
        }
        $this->createdPages = [];
        if ($this->template) {
            $this->wire('templates')->delete($this->template);
            $this->template = null;
        }
        if ($this->fieldgroup) {
            $this->wire('fieldgroups')->delete($this->fieldgroup);
            $this->fieldgroup = null;
        }
        parent::tearDown();
    }

    public function testTheSwitchIsTheFirstFieldOfTheConfiguration(): void
    {
        $wrapper = new InputfieldWrapper();
        $this->wire('modules')->get('FrontendLoginRegister')->getModuleConfigInputfields($wrapper);
        $first = $wrapper->children()->first();

        $this->assertInstanceOf(InputfieldToggle::class, $first);
        $this->assertSame('input_frontend_enabled', $first->attr('name'));
        $this->assertNotSame('', trim((string)$first->description));
    }

    public function testTheSwitchIsOnByDefault(): void
    {
        $this->assertSame(1, FrontendLoginRegister::getDefaultData()['input_frontend_enabled']);
    }

    public function testSwitchingOffHidesVisiblePagesAndKeepsHiddenPagesUnmarked(): void
    {
        $visible = $this->createPage();
        $hidden = $this->createPage(true);

        $this->assertSame(1, $this->invokeModuleMethod('hideFrontendPages', [$visible, $hidden]));

        $visible = $this->reloadPage($visible);
        $this->assertTrue($visible->hasStatus(Page::statusHidden));
        $this->assertNotEmpty($visible->meta(FrontendSwitchHelper::HIDDEN_MARK));
        $this->assertEmpty($this->reloadPage($hidden)->meta(FrontendSwitchHelper::HIDDEN_MARK));
    }

    public function testSwitchingOnMakesOnlyThePagesHiddenByTheSwitchVisibleAgain(): void
    {
        $visible = $this->createPage();
        $hidden = $this->createPage(true);
        $this->invokeModuleMethod('hideFrontendPages', [$visible, $hidden]);

        $count = $this->invokeModuleMethod('restoreFrontendPages', [$this->reloadPage($visible), $this->reloadPage($hidden)]);

        $this->assertSame(1, $count);
        $visible = $this->reloadPage($visible);
        $this->assertFalse($visible->hasStatus(Page::statusHidden));
        $this->assertEmpty($visible->meta(FrontendSwitchHelper::HIDDEN_MARK));
        $this->assertTrue($this->reloadPage($hidden)->hasStatus(Page::statusHidden));
    }

    public function testAPageMadeVisibleManuallyInTheMeantimeIsSkipped(): void
    {
        $page = $this->createPage();
        $this->invokeModuleMethod('hideFrontendPages', [$page]);
        $page = $this->reloadPage($page);
        $page->of(false);
        $page->removeStatus(Page::statusHidden);
        $page->save();

        $this->assertSame(0, $this->invokeModuleMethod('restoreFrontendPages', [$this->reloadPage($page)]));
        $this->assertEmpty($this->reloadPage($page)->meta(FrontendSwitchHelper::HIDDEN_MARK));
    }

    public function testTheSaveHooksOnlyReactToTheSwitchOfThisModule(): void
    {
        $this->assertNull($this->invokeModuleMethod('savedFrontendSwitch', $this->saveConfigEvent('OtherModule', ['input_frontend_enabled' => 0])));
        $this->assertNull($this->invokeModuleMethod('savedFrontendSwitch', $this->saveConfigEvent('FrontendLoginRegister', ['input_selectlogin' => 'email'])));
        $this->assertFalse($this->invokeModuleMethod('savedFrontendSwitch', $this->saveConfigEvent('FrontendLoginRegister', ['input_frontend_enabled' => 0])));
        $this->assertTrue($this->invokeModuleMethod('savedFrontendSwitch', $this->saveConfigEvent('FrontendLoginRegister', ['input_frontend_enabled' => 1])));
    }

    public function testThePagesOfTheModuleAreOnlyViewableForSuperusersIfSwitchedOff(): void
    {
        $loginPage = $this->loginPage();
        $originalUser = $this->wire('user');
        try {
            $this->wire('users')->setCurrentUser($this->wire('users')->getGuestUser());
            $this->assertFalse($this->viewable($loginPage));
            // pages of other templates are not affected
            $this->assertTrue($this->viewable($this->wire('pages')->get(1)));

            $this->wire('users')->setCurrentUser($this->superuser());
            $this->assertTrue($this->viewable($loginPage));
        } finally {
            $this->wire('users')->setCurrentUser($originalUser);
        }
    }

    public function testSuperusersSeeANoticeOnThePagesOfTheModuleIfSwitchedOff(): void
    {
        $loginPage = $this->loginPage();
        $originalUser = $this->wire('user');
        $originalPage = $this->wire('page');
        $html = '<html><body><p>content</p></body></html>';
        try {
            $this->wire('pages')->wire('page', $loginPage);

            $this->wire('users')->setCurrentUser($this->superuser());
            $event = new HookEvent(['object' => $loginPage, 'return' => $html]);
            $this->invokeModuleMethod('addFrontendDisabledNotice', $event);
            $this->assertStringContainsString('<body><div class="flr-frontend-disabled-notice"', $event->return);

            $this->wire('users')->setCurrentUser($this->wire('users')->getGuestUser());
            $event = new HookEvent(['object' => $loginPage, 'return' => $html]);
            $this->invokeModuleMethod('addFrontendDisabledNotice', $event);
            $this->assertSame($html, $event->return);
        } finally {
            $this->wire('users')->setCurrentUser($originalUser);
            if ($originalPage) {
                $this->wire('pages')->wire('page', $originalPage);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function viewable(Page $page): bool
    {
        $event = new HookEvent(['object' => $page, 'return' => true]);
        $this->invokeModuleMethod('blockDisabledFrontendPage', $event);
        return (bool)$event->return;
    }

    private function saveConfigEvent(string $className, array $data): HookEvent
    {
        return new HookEvent(['arguments' => [$className, $data]]);
    }

    private function loginPage(): Page
    {
        $page = $this->wire('pages')->get('template=fl_loginpage, include=all');
        if (!$page->id) {
            $this->markTestSkipped('The login page of the module does not exist.');
        }
        return $page;
    }

    private function superuser()
    {
        $user = $this->wire('users')->get('roles=superuser, sort=id');
        if (!$user->id) {
            $this->markTestSkipped('No superuser found.');
        }
        return $user;
    }

    private function createPage(bool $hidden = false): Page
    {
        if (!$this->template) {
            $name = 'flr-test-switch-' . bin2hex(random_bytes(3));
            $this->fieldgroup = new Fieldgroup();
            $this->fieldgroup->name = $name;
            $this->fieldgroup->add($this->wire('fields')->get('title'));
            $this->fieldgroup->save();
            $this->template = new Template();
            $this->template->name = $name;
            $this->template->fieldgroup = $this->fieldgroup;
            $this->template->save();
        }
        $page = new Page();
        $page->template = $this->template;
        $page->parent = $this->wire('pages')->get(1);
        $page->name = 'flr-test-switch-page-' . bin2hex(random_bytes(4));
        $page->title = $page->name;
        if ($hidden) {
            $page->addStatus(Page::statusHidden);
        }
        $page->save();
        $this->createdPages[] = $page;
        return $page;
    }

    private function reloadPage(Page $page): Page
    {
        $this->wire('pages')->uncache($page);
        return $this->wire('pages')->get('id=' . $page->id . ', include=all');
    }

    private function invokeModuleMethod(string $methodName, mixed ...$arguments): mixed
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        $method = new ReflectionMethod($module, $methodName);
        $method->setAccessible(true);
        return $method->invoke($module, ...$arguments);
    }
}
