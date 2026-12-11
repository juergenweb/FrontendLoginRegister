<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/BaseClassHarness.php';

use FrontendLoginRegister\FrontendLoginRegisterPages;
use FrontendLoginRegister\LoginPage;
use ProcessWire\HookEvent;
use ProcessWire\User;

use function ProcessWire\wire;

/**
 * Integration coverage for the brute force protection of LoginPage:
 * - Failed logins are counted per account in the database (not in the session), and the account
 *   is locked after MAX_FAILED_LOGINS - also if the unlock mail cannot be sent.
 * - A locked account gets the same answer for every login attempt, and the unlock mail is sent
 *   at most once per MAIL_COOLDOWN.
 * - The activation reminder for not activated accounts is sent at most once per MAIL_COOLDOWN.
 * - The Tfa hooks are registered only once per request, even with more than one login form.
 * - Session values (fe "blocked") never lock an account - only the counter per account does.
 */
final class LoginPageSecurityIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

    /** @var string[] */
    private array $hookIds = [];

    private int $sentMails = 0;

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
            $this->wire('cache')->delete(LoginPage::failedLoginsCacheName($user));
            $this->wire('cache')->delete(FrontendLoginRegisterPages::mailCooldownCacheName($user, 'unlock'));
            $this->wire('cache')->delete(FrontendLoginRegisterPages::mailCooldownCacheName($user, 'reminder'));
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    public function testFailedLoginsAreCountedPerAccountAcrossSessions(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();

        (new LoginPageSecurityHarness())->callRegisterFailedLogin($user);
        // a new instance and a reset session still see the counter - it is stored in the database
        $this->wire('session')->remove('attempts');
        $this->wire('session')->remove('blocked');
        $page = new LoginPageSecurityHarness();
        $this->assertSame(2, $page->callRegisterFailedLogin($user));

        $this->assertSame(0, $page->callFailedLogins($other));
    }

    public function testAccountIsLockedAndTheUnlockMailIsSent(): void
    {
        $user = $this->createUser();
        $this->interceptMails(1);
        $page = new LoginPageSecurityHarness();
        for ($i = 0; $i < LoginPage::MAX_FAILED_LOGINS; $i++) {
            $page->callRegisterFailedLogin($user);
        }

        $this->assertTrue($page->callLockAccountAfterFailedLogins($user));

        $this->assertNotSame('', (string)$this->reloadUser($user)->getUnformatted('fl_unlockaccount'));
        $this->assertSame(1, $this->sentMails);
        $this->assertSame(0, $page->callFailedLogins($user));
        $this->assertFalse($page->isFormShown());
    }

    public function testAccountIsLockedEvenIfTheUnlockMailFails(): void
    {
        $user = $this->createUser();
        $this->interceptMails(0);

        $this->assertTrue((new LoginPageSecurityHarness())->callLockAccountAfterFailedLogins($user));

        $this->assertNotSame('', (string)$this->reloadUser($user)->getUnformatted('fl_unlockaccount'));
    }

    public function testUnlockMailForALockedAccountIsSentAtMostOncePerCooldown(): void
    {
        $user = $this->createUser(['fl_unlockaccount' => 'flrtest-lock-' . bin2hex(random_bytes(8))]);
        $this->interceptMails(1);

        $first = new LoginPageSecurityHarness();
        $first->callHandleLockedAccount($user);
        $second = new LoginPageSecurityHarness();
        $second->callHandleLockedAccount($user);

        $this->assertSame(1, $this->sentMails);
        // the visitor gets an answer (and no form) both times
        $this->assertNotSame('', (string)$second->getAlert()->getText());
        $this->assertFalse($second->isFormShown());
    }

    public function testReminderForANotActivatedAccountIsSentAtMostOncePerCooldown(): void
    {
        $user = $this->createUser(['fl_activation' => 'flrtest-act-' . bin2hex(random_bytes(8))]);
        $this->interceptMails(1);

        (new LoginPageSecurityHarness())->callHandleValidLogin($user);
        $second = new LoginPageSecurityHarness();
        $second->callHandleValidLogin($user);

        $this->assertSame(1, $this->sentMails);
        $this->assertNotSame('', (string)$second->getAlert()->getText());
    }

    public function testAFailedLoginBelowTheCounterLimitDoesNotLockTheAccount(): void
    {
        $user = $this->createUser();
        $this->interceptMails(1);
        // the session values the former session-based lock was reading - they must have no effect
        $this->wire('session')->set('login-form-username', [$user->name => [1, 2, 3]]);
        $this->wire('session')->set('login-form-email', [$user->email => [1, 2, 3]]);
        $this->wire('session')->set('blocked', 'maxAttempts');
        try {
            $page = new LoginPageSecurityHarness();
            $page->callRegisterFailedLogin($user);

            $this->assertSame('', $page->callAjaxBodyAfterFailedLogin());
            $this->assertSame('', (string)$this->reloadUser($user)->getUnformatted('fl_unlockaccount'));
            $this->assertSame(0, $this->sentMails);
            $this->assertTrue($page->isFormShown());
        } finally {
            $this->wire('session')->remove('login-form-username');
            $this->wire('session')->remove('login-form-email');
            $this->wire('session')->remove('blocked');
        }
    }

    public function testTheSessionBasedLockHasBeenRemoved(): void
    {
        $this->assertFalse(method_exists(LoginPage::class, 'handleFailedLoginAttempt'));
        $this->assertFalse(method_exists(LoginPage::class, 'arrayKeysMulti'));
    }

    public function testTfaHooksAreRegisteredOnlyOncePerRequest(): void
    {
        new LoginPage();
        new LoginPage();

        $this->assertSame(1, LoginPage::tfaHookRegistrations());
    }

    private function interceptMails(int $return): void
    {
        $this->sentMails = 0;
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use ($return) {
            $this->sentMails++;
            $event->replace = true;
            $event->return = $return;
        });
    }

    private function createUser(array $fields = []): User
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
        foreach ($fields as $name => $value) {
            $user->set($name, $value);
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
