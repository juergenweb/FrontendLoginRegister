<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/DeleteAccountPageHarness.php';

use ProcessWire\Page;
use ProcessWire\User;

use function ProcessWire\wire;

/**
 * Integration coverage for DeleteAccountPage:
 * - A submission is only processed if the deletion form (password + confirmation) has actually
 *   been built for the account of the logged-in user. Before, render() called isValid() in every
 *   case, so a submitted empty form could delete the account the code belongs to - also a
 *   foreign one - without its password.
 * - Superuser accounts cannot be deleted on the frontend.
 */
final class DeleteAccountPageIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

    private ?Page $originalPage = null;

    protected function tearDown(): void
    {
        if (FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown();
            return;
        }
        if ($this->originalPage !== null) {
            wire()->wire('page', $this->originalPage);
            $this->originalPage = null;
        }
        // log out again (the tests act as a logged-in user)
        $this->wire('users')->setCurrentUser($this->wire('users')->getGuestUser());
        foreach ($this->createdUsers as $user) {
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    public function testValidCodeOfTheLoggedInUserBuildsTheFormAndDeletesAfterSubmission(): void
    {
        $code = $this->newCode();
        $user = $this->createUserWithDeletionCode($code);
        $this->loginAs($user);

        $page = new DeleteAccountPageHarness($code);
        $this->assertTrue($page->isDeletionAllowed());

        $page->simulateSubmission()->render();

        $this->assertFalse($this->userExists($user));
    }

    public function testSubmissionWithTheCodeOfAnotherAccountDeletesNothing(): void
    {
        $victimCode = $this->newCode();
        $victim = $this->createUserWithDeletionCode($victimCode);
        $attacker = $this->createUserWithDeletionCode($this->newCode());
        $this->loginAs($attacker);

        $page = new DeleteAccountPageHarness($victimCode);
        $this->assertFalse($page->isDeletionAllowed());

        $markup = $page->simulateSubmission()->render();

        $this->assertTrue($this->userExists($victim));
        $this->assertTrue($this->userExists($attacker));
        $this->assertStringNotContainsString('<form', $markup);
    }

    public function testSubmissionWithAnUnknownCodeDeletesNothing(): void
    {
        $user = $this->createUserWithDeletionCode($this->newCode());
        $this->loginAs($user);

        $page = new DeleteAccountPageHarness($this->newCode());
        $this->assertFalse($page->isDeletionAllowed());

        $page->simulateSubmission()->render();

        $this->assertTrue($this->userExists($user));
    }

    public function testSubmissionWithAnExpiredCodeDeletesNothing(): void
    {
        $code = $this->newCode();
        $user = $this->createUserWithDeletionCode($code, time() - 3600);
        $this->loginAs($user);

        $page = new DeleteAccountPageHarness($code);
        $this->assertFalse($page->isDeletionAllowed());

        $page->simulateSubmission()->render();

        $this->assertTrue($this->userExists($user));
    }

    public function testSuperuserCannotDeleteTheOwnAccount(): void
    {
        $code = $this->newCode();
        $superuser = $this->createUserWithDeletionCode($code, null, true);
        $this->loginAs($superuser);

        $page = new DeleteAccountPageHarness($code);
        $this->assertFalse($page->isDeletionAllowed());

        $markup = $page->simulateSubmission()->render();

        $this->assertTrue($this->userExists($superuser));
        $this->assertStringContainsString($page->callSuperuserDeletionText(), $markup);
        $this->assertStringNotContainsString('<form', $markup);
    }

    public function testAccountDeletionIsOnlyForbiddenForSuperusers(): void
    {
        $user = $this->createUserWithDeletionCode($this->newCode());
        $superuser = $this->createUserWithDeletionCode($this->newCode(), null, true);
        $this->loginAs($user);

        $page = new DeleteAccountPageHarness($this->newCode());

        $this->assertFalse($page->callAccountDeletionForbidden($user));
        $this->assertTrue($page->callAccountDeletionForbidden($superuser));
    }

    /**
     * Regression test: with output formatting turned off, $page->body is a LanguagesPageFieldValue
     * object on multi-language sites (or null), and prependBody() failed with a TypeError
     */
    public function testPrependBodyReturnsAStringWithOutputFormattingTurnedOff(): void
    {
        $deletePage = $this->wire('pages')->get('template=fl_deleteaccountpage,include=all');
        if (!$deletePage->id) {
            $this->markTestSkipped('No page with template fl_deleteaccountpage found.');
        }
        $this->originalPage = $this->wire('page');
        $deletePage->of(false);
        wire()->wire('page', $deletePage);

        $page = new DeleteAccountPageHarness($this->newCode());
        $body = $page->callPrependBody();

        $expected = $deletePage->hasField('body') ? (string)$deletePage->getFormatted('body') : '';
        $this->assertSame($expected, $body);
    }

    private function newCode(): string
    {
        return 'flrtest' . bin2hex(random_bytes(16));
    }

    private function createUserWithDeletionCode(string $code, ?int $codeCreated = null, bool $superuser = false): User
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
        if ($superuser) {
            $user->addRole($this->wire('roles')->get('superuser'));
        }
        $user->fl_deleteaccount = $code;
        $user->fl_deleteaccountdatetime = $codeCreated ?? time();
        $user->save();
        $this->createdUsers[] = $user;
        return $user;
    }

    private function loginAs(User $user): void
    {
        $this->wire('users')->setCurrentUser($user);
    }

    private function userExists(User $user): bool
    {
        $this->wire('pages')->uncache($user);
        return $this->wire('users')->get($user->id)->id > 0;
    }
}
