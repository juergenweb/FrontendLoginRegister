<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/AccountCleanupHarness.php';

use FrontendLoginRegister\AccountCleanupHelper;
use FrontendLoginRegister\FrontendLoginRegisterPages;
use ProcessWire\HookEvent;
use ProcessWire\User;
use ReflectionMethod;
use ReflectionProperty;

use function ProcessWire\wire;

/**
 * Integration coverage for the account cleanup done by the LazyCron jobs of the module
 * (reminder mails and deletion of unverified accounts) and for the account activation that
 * has to leave a user in a state these jobs no longer touch.
 *
 * The cron entry points remindAccount() and deleteAccount() themselves are NOT called here,
 * because they iterate over ALL unverified users of the site and would remind or delete real
 * accounts. Instead, the per-user methods they delegate to (remindUser(), deleteUnverifiedUser())
 * are called on test users only, and the "is it due?" rules are unit-tested in
 * tests/Unit/AccountCleanupHelperTest.php.
 *
 * Sending of mails is intercepted by a hook on WireMail::send, so no real mail leaves the system.
 */
final class AccountCleanupIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

    /** @var string[] */
    private array $hookIds = [];

    private int $sentMails = 0;

    protected function tearDown(): void
    {
        foreach ($this->hookIds as $hookId) {
            wire()->removeHook($hookId);
        }
        $this->hookIds = [];

        foreach ($this->createdUsers as $user) {
            $fresh = $this->wire('users')->get((int)$user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    /*
    |--------------------------------------------------------------------------
    | Bug: activated accounts were deleted by the cron job
    |--------------------------------------------------------------------------
    */

    /**
     * Regression test: activation used to clear only fl_activation, but not fl_reminderdatetime.
     * The deletion job selected users by fl_reminderdatetime, so a user who activated the account
     * after receiving the reminder mail was deleted later on.
     */
    public function testActivationClearsActivationCodeAndReminderTimestamp(): void
    {
        $user = $this->createTestUser('flr-test-' . bin2hex(random_bytes(8)), time() - 5 * 86400);

        $harness = new AccountCleanupHarness();
        $this->assertTrue($harness->callActivateUserAccount($user));

        $fresh = $this->reloadUser($user);
        $this->assertSame('', (string)$fresh->fl_activation);
        $this->assertSame(0, (int)$fresh->getUnformatted('fl_reminderdatetime'));
        $this->assertGreaterThan(0, (int)$fresh->getUnformatted('fl_activationdatetime'));
    }

    public function testDeleteUnverifiedUserNeverDeletesAnActivatedAccount(): void
    {
        // activated account (no activation code) which still carries an old reminder timestamp -
        // exactly the state the activation bug left behind on existing sites
        $user = $this->createTestUser('', time() - 365 * 86400);

        $this->interceptMails();
        $deleted = $this->invokeModuleMethod('deleteUnverifiedUser', $user);

        $this->assertFalse($deleted);
        $this->assertSame(0, $this->sentMails, 'No deletion mail may be sent to an activated user.');
        $this->assertSame($user->id, $this->reloadUser($user)->id);
    }

    /*
    |--------------------------------------------------------------------------
    | Bug: the cron job called protected mail methods
    |--------------------------------------------------------------------------
    */

    /**
     * Regression test: remindUser()/deleteUnverifiedUser() on the module call these two methods on
     * a FrontendLoginRegisterPages instance from outside the class, so they have to be public.
     */
    public function testCronMailMethodsAreCallableFromOutsideThePagesClass(): void
    {
        foreach (['sendReminderMail', 'sendDeletionConfirmationMail'] as $methodName) {
            $method = new ReflectionMethod(FrontendLoginRegisterPages::class, $methodName);
            $this->assertTrue($method->isPublic(), $methodName . '() has to be public.');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Bug: reminder mail was sent every hour if deletion was disabled
    |--------------------------------------------------------------------------
    */

    /**
     * Regression test: the reminder timestamp used to be stored only if input_delete > 0, so with
     * automatic deletion disabled the reminder mail was sent again on every LazyCron run.
     */
    public function testRemindUserStoresTheReminderTimestampEvenIfDeletionIsDisabled(): void
    {
        $user = $this->createTestUser('flr-test-' . bin2hex(random_bytes(8)), 0);

        $module = $this->wire('modules')->get('FrontendLoginRegister');
        $deleteProperty = new ReflectionProperty($module, 'input_delete');
        $originalDelete = $deleteProperty->getValue($module);
        $deleteProperty->setValue($module, 0);

        $this->interceptMails();
        try {
            $result = $this->invokeModuleMethod('remindUser', $user);
        } finally {
            $deleteProperty->setValue($module, $originalDelete);
        }

        if ($this->sentMails === 0) {
            $this->markTestSkipped(
                'The configured mail module does not go through the hookable WireMail::send(), '
                . 'so sending could not be intercepted. Skipping to avoid sending a real mail.'
            );
        }

        $this->assertTrue($result);
        $this->assertSame(1, $this->sentMails);

        $fresh = $this->reloadUser($user);
        $reminderSent = (int)$fresh->getUnformatted('fl_reminderdatetime');
        $this->assertGreaterThan(0, $reminderSent);

        // with the timestamp stored, the next cron run must not remind this user again
        $this->assertFalse(AccountCleanupHelper::isReminderDue(
            (int)$fresh->getUnformatted('created'),
            $reminderSent,
            1
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Create a test user
     * @param string $activationCode - empty string for an already activated account
     * @param int $reminderTimestamp - 0 if no reminder was sent yet
     * @return User
     */
    private function createTestUser(string $activationCode, int $reminderTimestamp): User
    {
        $user = new User();
        $user->name = 'flr-integration-test-' . bin2hex(random_bytes(4));
        $user->email = $user->name . '@example.com';
        $user->pass = bin2hex(random_bytes(12));
        $guestRole = $this->wire('roles')->get('guest');
        if ($guestRole->id) {
            $user->addRole($guestRole);
        }
        $user->save();
        $this->createdUsers[] = $user;

        $user->of(false);
        $user->fl_activation = $activationCode;
        $user->fl_reminderdatetime = $reminderTimestamp > 0 ? $reminderTimestamp : '';
        $user->save();
        $user->of(true);

        return $user;
    }

    private function reloadUser(User $user): User
    {
        $this->wire('pages')->uncacheAll();
        return $this->wire('users')->get((int)$user->id);
    }

    private function invokeModuleMethod(string $methodName, User $user): mixed
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        $method = new ReflectionMethod($module, $methodName);
        return $method->invoke($module, $user);
    }

    /**
     * Replace WireMail::send() for the rest of the test, so no real mail is sent, and count the calls
     */
    private function interceptMails(): void
    {
        $this->sentMails = 0;
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            $this->sentMails++;
            $event->replace = true;
            $event->return = 1;
        });
    }
}
