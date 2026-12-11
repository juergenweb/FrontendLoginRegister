<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ActivationPageHarness.php';

use FrontendLoginRegister\ActivationPage;
use ProcessWire\HookEvent;
use ProcessWire\User;

use function ProcessWire\wire;

/**
 * Integration coverage for ActivationPage:
 * - Opening the activation link (or the "I have not registered" link) must not change anything
 *   on its own - mail scanners open every link inside an email automatically. The page only
 *   shows a confirmation form; the account is activated/deleted after that form is submitted.
 * - Deleting the account goes through the Users API ($users->delete()), so hooks on
 *   Users::delete run, the same way as in DeleteAccountPage and the LazyCron jobs.
 * - An expired activation link no longer works, even if the LazyCron job has not deleted the
 *   account yet; the account is deleted so the visitor can register again.
 * - render() can be called more than once: the action runs once, the markup stays the same.
 * - The redirect target is the homepage in the visitor's language.
 */
final class ActivationPageIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

    /** @var string[] */
    private array $hookIds = [];

    protected function tearDown(): void
    {
        if (FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown();
            return;
        }
        foreach ($this->hookIds as $hookId) {
            wire()->removeHook($hookId);
        }
        $this->hookIds = [];
        foreach ($this->createdUsers as $user) {
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    public function testOpeningTheActivationLinkDoesNotActivateTheAccount(): void
    {
        $code = $this->newCode();
        $user = $this->createPendingUser($code);

        $page = new ActivationPageHarness(true, $code);
        $markup = $page->render();

        $fresh = $this->reloadUser($user);
        $this->assertSame($code, (string)$fresh->getUnformatted('fl_activation'));
        $this->assertEmpty($fresh->getUnformatted('fl_activationdatetime'));
        $this->assertStringContainsString('<form', $markup);
        $this->assertStringContainsString('activationcode=' . $code, $markup);
    }

    public function testOpeningTheNotRegisteredLinkDoesNotDeleteTheAccount(): void
    {
        $code = $this->newCode();
        $user = $this->createPendingUser($code);

        $page = new ActivationPageHarness(false, $code);
        $markup = $page->render();

        $this->assertSame($user->id, $this->reloadUser($user)->id);
        $this->assertStringContainsString('<form', $markup);
        $this->assertStringContainsString('notregisteredcode=' . $code, $markup);
    }

    public function testUnknownCodeShowsNoFormAndChangesNothing(): void
    {
        $page = new ActivationPageHarness(true, $this->newCode());

        $this->assertFalse($page->isUserFound());
        $this->assertStringNotContainsString('<form', $page->render());
    }

    public function testConfirmedActivationActivatesTheAccount(): void
    {
        $code = $this->newCode();
        $user = $this->createPendingUser($code);

        $page = new ActivationPageHarness(true, $code);
        $this->assertTrue($page->isUserFound());
        $this->assertTrue($page->callPerformConfirmedAction());

        $fresh = $this->reloadUser($user);
        $this->assertSame('', (string)$fresh->getUnformatted('fl_activation'));
        $this->assertNotEmpty($fresh->getUnformatted('fl_activationdatetime'));
    }

    public function testConfirmedDeletionDeletesTheAccountThroughTheUsersApi(): void
    {
        $code = $this->newCode();
        $user = $this->createPendingUser($code);
        $userId = $user->id;

        $deletedViaUsersApi = [];
        $this->hookIds[] = wire()->addHookBefore(
            'Users::delete',
            function (HookEvent $event) use (&$deletedViaUsersApi) {
                $deletedViaUsersApi[] = $event->arguments(0)->id;
            }
        );

        $page = new ActivationPageHarness(false, $code);
        $this->assertTrue($page->isUserFound());
        $this->assertTrue($page->callPerformConfirmedAction());

        $this->wire('pages')->uncache($user);
        $this->assertSame(0, $this->wire('users')->get($userId)->id);
        $this->assertContains($userId, $deletedViaUsersApi);
    }

    public function testExpiredActivationLinkDoesNotActivateAndDeletesTheAccount(): void
    {
        $code = $this->newCode();
        // reminder sent 3 days ago, deletion 1 day after the reminder -> expired
        $user = $this->createPendingUser($code, time() - 3 * 86400);
        $userId = $user->id;

        $page = new ActivationPageHarness(true, $code, ['input_remind' => 1, 'input_delete' => 1]);
        $markup = $page->render();

        $this->assertFalse($page->isUserFound());
        $this->assertStringNotContainsString('<form', $markup);
        $this->assertSame(0, $page->actionCalls);
        // the visitor is told why the account is gone and that a new registration is required
        $this->assertStringContainsString($page->callExpiredAccountDeletedText(), $markup);
        $registerPage = $this->wire('pages')->get('template=fl_registerpage');
        if ($registerPage->id) {
            $this->assertStringContainsString($registerPage->url, $markup);
        }
        $this->wire('pages')->uncache($user);
        $this->assertSame(0, $this->wire('users')->get($userId)->id);
    }

    public function testActivationLinkExpiresEvenIfTheReminderWasNeverSent(): void
    {
        $code = $this->newCode();
        // registered 3 days ago, no reminder sent (fe rejected by the mail server):
        // reminder due after 1 day, deletion 1 day later -> expired
        $user = $this->createPendingUser($code);
        $user->of(false);
        $user->created = time() - 3 * 86400;
        $this->wire('pages')->save($user, ['quiet' => true]);
        $userId = $user->id;

        $page = new ActivationPageHarness(true, $code, ['input_remind' => 1, 'input_delete' => 1]);
        $page->render();

        $this->assertFalse($page->isUserFound());
        $this->assertSame(0, $page->actionCalls);
        $this->wire('pages')->uncache($user);
        $this->assertSame(0, $this->wire('users')->get($userId)->id);
    }

    public function testActivationLinkWithinTheActivationPeriodStillShowsTheForm(): void
    {
        $code = $this->newCode();
        // reminder sent 1 hour ago, deletion 1 day after the reminder -> not expired yet
        $user = $this->createPendingUser($code, time() - 3600);

        $page = new ActivationPageHarness(true, $code, ['input_remind' => 1, 'input_delete' => 1]);

        $this->assertTrue($page->isUserFound());
        $this->assertStringContainsString('<form', $page->render());
        $this->assertSame($code, (string)$this->reloadUser($user)->getUnformatted('fl_activation'));
    }

    public function testNotRegisteredLinkStillWorksAfterTheActivationPeriod(): void
    {
        $code = $this->newCode();
        $user = $this->createPendingUser($code, time() - 3 * 86400);

        $page = new ActivationPageHarness(false, $code, ['input_remind' => 1, 'input_delete' => 1]);

        $this->assertTrue($page->isUserFound());
        $this->assertSame($user->id, $this->reloadUser($user)->id);
    }

    public function testRenderingTwiceRunsTheConfirmedActionOnlyOnce(): void
    {
        $code = $this->newCode();
        $user = $this->createPendingUser($code);

        $page = (new ActivationPageHarness(true, $code))->simulateSubmission();
        $first = $page->render();
        $second = $page->render();
        $third = (string)$page;

        $this->assertSame(1, $page->actionCalls);
        $this->assertSame($first, $second);
        $this->assertSame($first, $third);
        $this->assertSame('', (string)$this->reloadUser($user)->getUnformatted('fl_activation'));
    }

    public function testHomepageUrlUsesTheLanguageOfTheVisitor(): void
    {
        $page = new ActivationPageHarness(true, $this->newCode());
        $homepage = $this->wire('pages')->get(1);
        $languages = $this->wire('languages');

        if ($languages && count($languages) > 1) {
            $expected = $homepage->localUrl($this->wire('user')->language);
        } else {
            $expected = $homepage->url;
        }
        $this->assertSame($expected, $page->callHomepageUrl());
    }

    public function testUnusedPropertiesHaveBeenRemoved(): void
    {
        $this->assertFalse(property_exists(ActivationPage::class, 'fl_activation'));
        $this->assertFalse(property_exists(ActivationPage::class, 'fl_activationdatetime'));
    }

    private function newCode(): string
    {
        return 'flrtest' . bin2hex(random_bytes(16));
    }

    private function createPendingUser(string $code, int $reminderSent = 0): User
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
        $user->fl_activation = $code;
        if ($reminderSent > 0) {
            $user->fl_reminderdatetime = $reminderSent;
        }
        $user->save();
        $this->createdUsers[] = $user;
        return $user;
    }

    private function reloadUser(User $user): User
    {
        $this->wire('pages')->uncache($user);
        return $this->wire('users')->get($user->id);
    }
}
