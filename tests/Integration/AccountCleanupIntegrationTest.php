<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/AccountCleanupHarness.php';

use FrontendLoginRegister\AccountCleanupHelper;
use FrontendLoginRegister\FrontendLoginRegisterPages;
use ProcessWire\HookEvent;
use ProcessWire\Page;
use ProcessWire\User;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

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
    | Bug: unverified accounts were never deleted if the mail could not be sent
    |--------------------------------------------------------------------------
    */

    public function testAnUnverifiedAccountIsDeletedEvenIfTheMailCannotBeSent(): void
    {
        $user = $this->createTestUser('flr-test-' . bin2hex(random_bytes(8)), 0);
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            $event->replace = true;
            $event->return = 0; // fe the mail server rejects the address
        });

        $this->assertTrue($this->invokeModuleMethod('deleteUnverifiedUser', $user));
        $this->assertSame(0, $this->reloadUser($user)->id);
    }

    public function testAnUnverifiedAccountIsDeletedEvenIfTheMailModuleThrows(): void
    {
        $user = $this->createTestUser('flr-test-' . bin2hex(random_bytes(8)), 0);
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            throw new RuntimeException('flr test: SMTP timeout');
        });

        $this->assertTrue($this->invokeModuleMethod('deleteUnverifiedUser', $user));
        $this->assertSame(0, $this->reloadUser($user)->id);
    }

    /*
    |--------------------------------------------------------------------------
    | Bug: an error with one user stopped the whole cron job
    |--------------------------------------------------------------------------
    */

    public function testAFailingReminderDoesNotStopTheOtherReminders(): void
    {
        $failing = $this->createDueTestUser();
        $other = $this->createDueTestUser();
        $this->sentMails = 0;
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use ($failing) {
            $to = (array)$event->object->to;
            if (in_array($failing->email, array_merge(array_keys($to), array_values($to)), true)) {
                throw new RuntimeException('flr test: SMTP timeout');
            }
            $this->sentMails++;
            $event->replace = true;
            $event->return = 1;
        });

        $reminded = $this->invokeModuleMethod('remindUsers', [$failing, $other], 1);

        if ($this->sentMails === 0) {
            $this->markTestSkipped('The configured mail module does not go through the hookable WireMail::send().');
        }
        $this->assertSame(1, $reminded);
        $this->assertGreaterThan(0, (int)$this->reloadUser($other)->getUnformatted('fl_reminderdatetime'));
        $this->assertSame(0, (int)$this->reloadUser($failing)->getUnformatted('fl_reminderdatetime'));
    }

    public function testAFailingDeletionDoesNotStopTheOtherDeletions(): void
    {
        $failing = $this->createDueTestUser();
        $other = $this->createDueTestUser();
        $this->interceptMails();
        $this->hookIds[] = wire()->addHookBefore('Pages::delete', function (HookEvent $event) use ($failing) {
            if ((int)$event->arguments(0)->id === (int)$failing->id) {
                throw new RuntimeException('flr test: deletion failed');
            }
        });

        $deleted = $this->invokeModuleMethod('deleteUsers', [$failing, $other], 0, 1);

        $this->assertSame(1, $deleted);
        $this->assertSame(0, $this->reloadUser($other)->id);
        $this->assertSame((int)$failing->id, (int)$this->reloadUser($failing)->id);
    }

    /*
    |--------------------------------------------------------------------------
    | Bug: remindUser() changed the language for the rest of the request
    |--------------------------------------------------------------------------
    */

    public function testRemindUserKeepsTheLanguageAndLocaleOfTheRequest(): void
    {
        if (!$this->wire('languages')) {
            $this->markTestSkipped('LanguageSupport is not installed.');
        }
        $otherLanguage = null;
        foreach ($this->wire('languages') as $language) {
            if (!$language->isDefault()) {
                $otherLanguage = $language;
                break;
            }
        }
        if (!$otherLanguage) {
            $this->markTestSkipped('No second language is installed.');
        }
        $user = $this->createTestUser('flr-test-' . bin2hex(random_bytes(8)), 0);
        $user->of(false);
        $user->language = $otherLanguage;
        $user->save('language');
        $user->of(true);

        $languageBefore = (int)$this->wire('user')->language->id;
        $localeBefore = setlocale(LC_ALL, 0);
        $this->interceptMails();

        $this->invokeModuleMethod('remindUser', $user);

        $this->assertSame($languageBefore, (int)$this->wire('user')->language->id);
        $this->assertSame($localeBefore, setlocale(LC_ALL, 0));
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

    /**
     * Load the user again from the database
     * Returns a NullPage (id 0) if the user has been deleted.
     */
    private function reloadUser(User $user): Page
    {
        $this->wire('pages')->uncacheAll();
        return $this->wire('users')->get((int)$user->id);
    }

    private function invokeModuleMethod(string $methodName, mixed ...$arguments): mixed
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        $method = new ReflectionMethod($module, $methodName);
        $method->setAccessible(true);
        return $method->invoke($module, ...$arguments);
    }

    /**
     * Create an unverified test user registered 10 days ago, without a sent reminder
     */
    private function createDueTestUser(): User
    {
        $user = $this->createTestUser('flr-test-' . bin2hex(random_bytes(8)), 0);
        $user->of(false);
        $user->created = time() - 10 * 86400;
        $this->wire('pages')->save($user, ['quiet' => true]);
        $user->of(true);
        return $user;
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
