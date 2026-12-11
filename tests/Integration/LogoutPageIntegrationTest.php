<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/LogoutPageHarness.php';

use FrontendLoginRegister\LogoutPage;
use ProcessWire\User;

/**
 * Integration coverage for LogoutPage:
 * - Opening the page (or just creating the object) does not log the visitor out - other websites
 *   or link previews could otherwise log visitors out. The page shows a logout button (form with
 *   CSRF protection) and the visitor is logged out after this form has been submitted.
 */
final class LogoutPageIntegrationTest extends IntegrationTestCase
{
    private ?User $createdUser = null;

    protected function tearDown(): void
    {
        if (FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown();
            return;
        }
        $this->wire('users')->setCurrentUser($this->wire('users')->getGuestUser());
        if ($this->createdUser && $this->createdUser->id) {
            $this->wire('users')->delete($this->createdUser);
        }
        $this->createdUser = null;

        parent::tearDown();
    }

    public function testCreatingTheLogoutPageDoesNotLogTheVisitorOut(): void
    {
        $user = $this->loginTestUser();

        new LogoutPage();

        $this->assertSame($user->id, $this->wire('user')->id);
        $this->assertTrue($this->wire('user')->isLoggedin());
    }

    public function testOpeningTheLogoutPageShowsTheLogoutButtonOnly(): void
    {
        $this->loginTestUser();

        $page = new LogoutPageHarness();
        $markup = $page->render();

        $this->assertSame(0, $page->logoutCalls);
        $this->assertStringContainsString('<form', $markup);
        $this->assertStringContainsString('<button', $markup);
    }

    public function testSubmittingTheLogoutFormLogsTheVisitorOutOnce(): void
    {
        $this->loginTestUser();

        $page = (new LogoutPageHarness())->simulateSubmission();
        $page->render();

        $this->assertSame(1, $page->logoutCalls);
    }

    private function loginTestUser(): User
    {
        $user = new User();
        $user->of(false);
        $user->name = 'flr-integration-test-' . bin2hex(random_bytes(4));
        $user->email = $user->name . '@example.com';
        $user->pass = bin2hex(random_bytes(12));
        $guestRole = $this->wire('roles')->get('guest');
        if ($guestRole->id) {
            $user->addRole($guestRole);
        }
        $user->save();
        $this->createdUser = $user;
        $this->wire('users')->setCurrentUser($user);
        return $user;
    }
}
