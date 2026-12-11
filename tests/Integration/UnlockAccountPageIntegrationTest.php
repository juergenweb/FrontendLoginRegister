<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/UnlockAccountPageHarness.php';
require_once __DIR__ . '/BaseClassHarness.php';

use FrontendLoginRegister\LoginPage;
use FrontendLoginRegister\TextHelper;
use FrontendLoginRegister\UnlockAccountPage;
use ProcessWire\HookEvent;
use ProcessWire\User;

use function ProcessWire\wire;

/**
 * Integration coverage for UnlockAccountPage and the lock codes of LoginPage:
 * - The password is checked against the locked account - the FrontendForms rule
 *   "checkPasswordOfUser" always checked the logged-in user, so no account could be unlocked.
 * - With an unknown code no form is built and a submission is never processed.
 * - Unlocking removes the lock code and resets the failed logins counter.
 * - The form has its own id (it used the id of the account deletion form).
 * - Only the hash of the lock code is stored, and the page sends no referer.
 */
final class UnlockAccountPageIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

    /** @var string[] */
    private array $hookIds = [];

    private string $password = '';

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
            $this->wire('cache')->delete(LoginPage::mailCooldownCacheName($user, 'unlock'));
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    public function testThePasswordOfTheLockedAccountIsAccepted(): void
    {
        $code = $this->newCode();
        $this->createLockedUser($code);
        $page = new UnlockAccountPageHarness($code);

        $this->assertTrue($page->isUnlockAllowed());
        $this->assertArrayNotHasKey('unlockaccount-form-password', $page->validateFieldRules(['password' => $this->password]));
    }

    public function testAWrongPasswordIsRejected(): void
    {
        $code = $this->newCode();
        $this->createLockedUser($code);
        $page = new UnlockAccountPageHarness($code);

        $errors = $page->validateFieldRules(['password' => 'wrong-' . $this->password]);

        $this->assertArrayHasKey('unlockaccount-form-password', $errors);
    }

    public function testUnlockingRemovesTheLockAndResetsTheFailedLogins(): void
    {
        $code = $this->newCode();
        $user = $this->createLockedUser($code);
        $this->wire('cache')->save(LoginPage::failedLoginsCacheName($user), 5, 3600);

        (new UnlockAccountPageHarness($code))->simulateSubmission()->render();

        $this->assertSame('', (string)$this->reloadUser($user)->getUnformatted('fl_unlockaccount'));
        $this->assertEmpty($this->wire('cache')->get(LoginPage::failedLoginsCacheName($user)));
    }

    public function testAnUnknownCodeBuildsNoFormAndChangesNothing(): void
    {
        $guest = $this->wire('users')->getGuestUser();
        $modifiedBefore = $guest->modified;

        $page = new UnlockAccountPageHarness($this->newCode());
        $markup = $page->simulateSubmission()->render();

        $this->assertFalse($page->isUnlockAllowed());
        $this->assertStringNotContainsString('<form', $markup);
        $this->wire('pages')->uncache($guest);
        $this->assertSame($modifiedBefore, $this->wire('users')->get($guest->id)->modified);
    }

    public function testACodeStoredWithoutHashDoesNotWork(): void
    {
        $code = $this->newCode();
        $this->createUser(['fl_unlockaccount' => $code]);

        $this->assertFalse((new UnlockAccountPageHarness($code))->isUnlockAllowed());
    }

    public function testThePageSendsNoReferrer(): void
    {
        $code = $this->newCode();
        $this->createLockedUser($code);

        $this->assertContains('Referrer-Policy: no-referrer', (new UnlockAccountPageHarness($code))->sentHeaders);
        $this->assertContains('Referrer-Policy: no-referrer', (new UnlockAccountPageHarness($this->newCode()))->sentHeaders);
    }

    public function testTheFormHasItsOwnId(): void
    {
        $code = $this->newCode();
        $this->createLockedUser($code);

        $this->assertSame('unlockaccount-form', (new UnlockAccountPageHarness($code))->getID());
    }

    public function testUnusedPropertyHasBeenRemoved(): void
    {
        $this->assertFalse(property_exists(UnlockAccountPage::class, 'fl_unlockaccount'));
    }

    public function testLockingAnAccountStoresOnlyTheHashOfTheCode(): void
    {
        $user = $this->createUser();
        $this->interceptMails();

        (new LoginPageSecurityHarness())->callLockAccountAfterFailedLogins($user);

        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{64}$/',
            (string)$this->reloadUser($user)->getUnformatted('fl_unlockaccount')
        );
    }

    public function testSendingTheUnlockMailAgainCreatesANewCode(): void
    {
        $oldHash = TextHelper::hashCode($this->newCode());
        $user = $this->createUser(['fl_unlockaccount' => $oldHash]);
        $this->interceptMails();

        (new LoginPageSecurityHarness())->callHandleLockedAccount($user);

        $newHash = (string)$this->reloadUser($user)->getUnformatted('fl_unlockaccount');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $newHash);
        $this->assertNotSame($oldHash, $newHash);
    }

    private function interceptMails(): void
    {
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            $event->replace = true;
            $event->return = 1;
        });
    }

    private function newCode(): string
    {
        return 'flrtest' . bin2hex(random_bytes(16));
    }

    private function createLockedUser(string $code): User
    {
        return $this->createUser(['fl_unlockaccount' => TextHelper::hashCode($code)]);
    }

    private function createUser(array $fields = []): User
    {
        $this->password = 'Fl7!' . bin2hex(random_bytes(6)) . 'Qz9#';
        $user = new User();
        $user->of(false);
        $user->name = 'flr-integration-test-' . bin2hex(random_bytes(4));
        $user->email = $user->name . '@example.com';
        $user->pass = $this->password;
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
