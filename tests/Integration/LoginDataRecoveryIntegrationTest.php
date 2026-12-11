<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ForgotLogindataPageHarness.php';
require_once __DIR__ . '/RecoveryLogindataPageHarness.php';

use FrontendLoginRegister\ForgotLogindataPage;
use FrontendLoginRegister\LoginPage;
use FrontendLoginRegister\RecoveryLogindataPage;
use FrontendLoginRegister\TextHelper;
use ProcessWire\HookEvent;
use ProcessWire\User;
use ProcessWire\WireException;
use RuntimeException;

use function ProcessWire\wire;

/**
 * Integration coverage for the "forgot login data" process:
 *
 * ForgotLogindataPage
 * - Only one recovery/reminder mail per account within MAIL_COOLDOWN (stored in the database).
 * - The recovery code is stored before the mail is sent and removed again if the mail fails.
 * - Problems are not shown to the visitor (no alert), so the page does not reveal whether an
 *   email address is registered.
 * - Not activated accounts get the activation reminder instead of a recovery link.
 * - The language of the visitor is restored even if sending the mail throws an exception.
 *
 * RecoveryLogindataPage
 * - The recovery link expires after RECOVERY_LINK_LIFETIME.
 * - With an unknown or expired code no form is built and a submission is never processed -
 *   before, the new login data were saved on the guest user.
 * - Only the hash of the recovery code is stored in the database.
 * - The username field is optional, rejects usernames of other users and accepts the own one;
 *   a failing save shows an error instead of an exception.
 * - A locked account is unlocked and its failed logins counter is reset after the recovery.
 * - The page tells the browser not to send its URL (containing the code) as referer.
 */
final class LoginDataRecoveryIntegrationTest extends IntegrationTestCase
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
            $this->wire('cache')->delete(ForgotLogindataPage::recoveryMailCooldownCacheName($user));
            $this->wire('cache')->delete(LoginPage::failedLoginsCacheName($user));
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    // ---------------------------------------------------------------- ForgotLogindataPage

    public function testRecoveryMailIsSentAndTheCodeIsStored(): void
    {
        $user = $this->createUser();
        $this->interceptMails(1);

        $this->assertTrue((new ForgotLogindataPageHarness())->callProcessRecoveryRequest($user));

        $this->assertSame(1, $this->sentMails);
        $fresh = $this->reloadUser($user);
        $this->assertNotSame('', (string)$fresh->getUnformatted('fl_recoverylogindata'));
        $this->assertNotEmpty($fresh->getUnformatted('fl_recoverylogindatadatetime'));
    }

    public function testSecondRequestWithinTheCooldownSendsNoMail(): void
    {
        $user = $this->createUser();
        $this->interceptMails(1);

        (new ForgotLogindataPageHarness())->callProcessRecoveryRequest($user);
        $firstCode = (string)$this->reloadUser($user)->getUnformatted('fl_recoverylogindata');

        // a new page instance (fe a new session) is still blocked - the cooldown is stored in the database
        $page = new ForgotLogindataPageHarness();
        $this->assertTrue($page->callRecoveryMailCooldownActive($user));
        $this->assertFalse($page->callProcessRecoveryRequest($user));

        $this->assertSame(1, $this->sentMails);
        // the link of the first mail stays valid
        $this->assertSame($firstCode, (string)$this->reloadUser($user)->getUnformatted('fl_recoverylogindata'));
    }

    public function testCodeIsStoredBeforeSendingAndRemovedWhenTheMailFails(): void
    {
        $user = $this->createUser();
        $codeDuringSend = null;
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use ($user, &$codeDuringSend) {
            $this->wire('pages')->uncache($user);
            $codeDuringSend = (string)$this->wire('users')->get($user->id)->getUnformatted('fl_recoverylogindata');
            $event->replace = true;
            $event->return = 0;
        });

        $page = new ForgotLogindataPageHarness();
        $alertBefore = (string)$page->getAlert()->getText();

        $this->assertFalse($page->callProcessRecoveryRequest($user));

        $this->assertNotSame('', (string)$codeDuringSend);
        $this->assertSame('', (string)$this->reloadUser($user)->getUnformatted('fl_recoverylogindata'));
        // the problem is logged, not shown - the page answers the same way for every email address
        $this->assertSame($alertBefore, (string)$page->getAlert()->getText());
    }

    public function testNotActivatedAccountGetsTheReminderWithoutRevealingIt(): void
    {
        $user = $this->createUser(['fl_activation' => 'flrtest-act-' . bin2hex(random_bytes(8))]);
        $this->interceptMails(1);

        $page = new ForgotLogindataPageHarness();
        $alertBefore = (string)$page->getAlert()->getText();

        $this->assertTrue($page->callProcessRecoveryRequest($user));

        $this->assertSame(1, $this->sentMails);
        $this->assertSame('', (string)$this->reloadUser($user)->getUnformatted('fl_recoverylogindata'));
        $this->assertSame($alertBefore, (string)$page->getAlert()->getText());
    }

    public function testLanguageIsRestoredWhenSendingTheRecoveryMailThrows(): void
    {
        if (!$this->wire('modules')->isInstalled('LanguageSupport')) {
            $this->markTestSkipped('LanguageSupport is not installed.');
        }
        $user = $this->createUser();
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            throw new RuntimeException('flr test: mail failure');
        });

        $page = new ForgotLogindataPageHarness();
        try {
            $page->callProcessRecoveryRequest($user);
            $this->fail('The exception of the mail module was expected to bubble up.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($page->siteLanguageId(), (int)$this->wire('user')->language->id);
    }

    public function testUnusedPropertiesHaveBeenRemoved(): void
    {
        $this->assertFalse(property_exists(ForgotLogindataPage::class, 'fl_recoverylogindata'));
        $this->assertFalse(property_exists(ForgotLogindataPage::class, 'fl_recoverylogindatadatetime'));
    }

    // ---------------------------------------------------------------- RecoveryLogindataPage

    public function testValidRecoveryCodeBuildsTheForm(): void
    {
        $code = $this->newCode();
        $this->createRecoveryUser($code);

        $page = new RecoveryLogindataPageHarness($code);

        $this->assertTrue($page->isRecoveryAllowed());
        $this->assertStringContainsString('<form', $page->render());
    }

    public function testExpiredRecoveryCodeIsRejectedAndRemoved(): void
    {
        $code = $this->newCode();
        $user = $this->createUser([
            'fl_recoverylogindata' => TextHelper::hashCode($code),
            'fl_recoverylogindatadatetime' => time() - RecoveryLogindataPage::RECOVERY_LINK_LIFETIME - 60,
        ]);

        $page = new RecoveryLogindataPageHarness($code);
        $markup = $page->simulateSubmission()->render();

        $this->assertFalse($page->isRecoveryAllowed());
        $this->assertStringNotContainsString('<form', $markup);
        $this->assertStringContainsString($page->callRecoveryLinkExpiredText(), $markup);
        $this->assertSame('', (string)$this->reloadUser($user)->getUnformatted('fl_recoverylogindata'));
    }

    public function testRecoveryCodeWithoutTimestampIsTreatedAsExpired(): void
    {
        $code = $this->newCode();
        $this->createUser(['fl_recoverylogindata' => TextHelper::hashCode($code)]);

        $this->assertFalse((new RecoveryLogindataPageHarness($code))->isRecoveryAllowed());
    }

    public function testSubmissionWithAnUnknownCodeDoesNotChangeTheGuestUser(): void
    {
        $guest = $this->wire('users')->getGuestUser();
        $nameBefore = $guest->name;
        $passBefore = (string)$guest->getUnformatted('pass');
        $modifiedBefore = $guest->modified;

        $page = new RecoveryLogindataPageHarness($this->newCode());
        $markup = $page->simulateSubmission()->render();

        $this->assertFalse($page->isRecoveryAllowed());
        $this->assertStringNotContainsString('<form', $markup);
        $this->wire('pages')->uncache($guest);
        $guestAfter = $this->wire('users')->get($guest->id);
        $this->assertSame($nameBefore, $guestAfter->name);
        $this->assertSame($passBefore, (string)$guestAfter->getUnformatted('pass'));
        $this->assertSame($modifiedBefore, $guestAfter->modified);
    }

    public function testRecoveryMailStoresOnlyTheHashOfTheCode(): void
    {
        $user = $this->createUser();
        $this->interceptMails(1);

        (new ForgotLogindataPageHarness())->callProcessRecoveryRequest($user);

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{64}$/',
            (string)$this->reloadUser($user)->getUnformatted('fl_recoverylogindata')
        );
    }

    public function testACodeStoredWithoutHashDoesNotWork(): void
    {
        $code = $this->newCode();
        $this->createUser(['fl_recoverylogindata' => $code, 'fl_recoverylogindatadatetime' => time()]);

        $this->assertFalse((new RecoveryLogindataPageHarness($code))->isRecoveryAllowed());
    }

    public function testThePageSendsNoReferrer(): void
    {
        $code = $this->newCode();
        $this->createRecoveryUser($code);

        $valid = new RecoveryLogindataPageHarness($code);
        $unknown = new RecoveryLogindataPageHarness($this->newCode());

        $this->assertContains('Referrer-Policy: no-referrer', $valid->sentHeaders);
        $this->assertContains('Referrer-Policy: no-referrer', $unknown->sentHeaders);
    }

    public function testTheUsernameFieldIsOptional(): void
    {
        $code = $this->newCode();
        $this->createRecoveryUser($code);
        $page = new RecoveryLogindataPageHarness($code, 'username');
        $password = $this->strongPassword();

        $username = $page->getFormelementByName('username');
        $this->assertNotFalse($username);
        $this->assertFalse($username->hasRule('required'));
        $errors = $page->validateFieldRules([
            'username' => '',
            'password' => $password,
            'password-confirm' => $password,
        ]);
        $this->assertArrayNotHasKey('recoverylogindata-form-username', $errors);
    }

    public function testTheUsernameOfAnotherUserIsRejected(): void
    {
        $other = $this->createUser();
        $code = $this->newCode();
        $this->createRecoveryUser($code);
        $page = new RecoveryLogindataPageHarness($code, 'username');

        $values = ['username' => $other->name];
        $page->simulateSubmission(false, $values);
        $page->callAllowOwnUsername();

        $this->assertArrayHasKey('recoverylogindata-form-username', $page->validateFieldRules($values));
    }

    public function testTheOwnUsernameIsAccepted(): void
    {
        $code = $this->newCode();
        $user = $this->createRecoveryUser($code);
        $page = new RecoveryLogindataPageHarness($code, 'username');

        $values = ['username' => $user->name];
        $page->simulateSubmission(false, $values);
        $page->callAllowOwnUsername();

        $this->assertArrayNotHasKey('recoverylogindata-form-username', $page->validateFieldRules($values));
    }

    public function testAnEmptyUsernameKeepsTheNameAndSavesThePassword(): void
    {
        $code = $this->newCode();
        $user = $this->createRecoveryUser($code);
        $password = $this->strongPassword();

        (new RecoveryLogindataPageHarness($code, 'username'))
            ->simulateSubmission(true, ['username' => '', 'password' => $password])
            ->render();

        $fresh = $this->reloadUser($user);
        $this->assertSame($user->name, $fresh->name);
        $this->assertTrue($fresh->pass->matches($password));
        $this->assertSame('', (string)$fresh->getUnformatted('fl_recoverylogindata'));
    }

    public function testAFailingSaveShowsAnErrorInsteadOfAnException(): void
    {
        $code = $this->newCode();
        $user = $this->createRecoveryUser($code);
        $password = $this->strongPassword();
        $this->failSavingOf($user);

        (new RecoveryLogindataPageHarness($code))
            ->simulateSubmission(true, ['password' => $password])
            ->render();

        $fresh = $this->reloadUser($user);
        $this->assertFalse($fresh->pass->matches($password));
        // the link still works, so the user can try again
        $this->assertSame(TextHelper::hashCode($code), (string)$fresh->getUnformatted('fl_recoverylogindata'));
    }

    public function testTheRecoveryUnlocksALockedAccountAndResetsTheFailedLogins(): void
    {
        $code = $this->newCode();
        $user = $this->createRecoveryUser($code, ['fl_unlockaccount' => 'flrtest-lock-' . bin2hex(random_bytes(8))]);
        $this->wire('cache')->save(LoginPage::failedLoginsCacheName($user), 5, 3600);

        (new RecoveryLogindataPageHarness($code))
            ->simulateSubmission(true, ['password' => $this->strongPassword()])
            ->render();

        $this->assertSame('', (string)$this->reloadUser($user)->getUnformatted('fl_unlockaccount'));
        $this->assertEmpty($this->wire('cache')->get(LoginPage::failedLoginsCacheName($user)));
    }

    // ---------------------------------------------------------------- helpers

    private function interceptMails(int $return): void
    {
        $this->sentMails = 0;
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use ($return) {
            $this->sentMails++;
            $event->replace = true;
            $event->return = $return;
        });
    }

    /**
     * Let every save of the given user fail with an exception
     * (a duplicate username cannot be used for this: ProcessWire keeps the old name and saves the
     * rest of the user in this case)
     */
    private function failSavingOf(User $user): void
    {
        $userId = $user->id;
        $this->hookIds[] = wire()->addHookBefore('Pages::save', function (HookEvent $event) use ($userId) {
            $page = $event->arguments(0);
            if ($page && (int)$page->id === $userId) {
                throw new WireException('flr test: save failure');
            }
        });
    }

    private function createRecoveryUser(string $code, array $fields = []): User
    {
        return $this->createUser(array_merge([
            'fl_recoverylogindata' => TextHelper::hashCode($code),
            'fl_recoverylogindatadatetime' => time(),
        ], $fields));
    }

    private function strongPassword(): string
    {
        return 'Fl7!' . bin2hex(random_bytes(6)) . 'Qz9#';
    }

    private function newCode(): string
    {
        return 'flrtest' . bin2hex(random_bytes(16));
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
