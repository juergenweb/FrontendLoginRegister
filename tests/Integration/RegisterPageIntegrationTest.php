<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/RegisterPageBusinessLogicHarness.php';

use FrontendLoginRegister\FrontendLoginRegisterPages;
use FrontendLoginRegister\RegisterPage;
use ProcessWire\HookEvent;
use ProcessWire\User;
use ProcessWire\WireException;
use RuntimeException;

use function ProcessWire\wire;

/**
 * Integration coverage for RegisterPage:
 * - A not activated account gets at most one reminder mail per LoginPage::MAIL_COOLDOWN, if the
 *   registration form is filled out again with its e-mail address (shared with the login page).
 *   Within the cooldown the same message is shown, but no mail is sent.
 * - The language of the visitor is restored even if sending the activation mail throws an exception.
 * - A failing save of the new user returns false instead of throwing an exception.
 * - The unused method getDeleteDateTime() has been removed.
 */
final class RegisterPageIntegrationTest extends IntegrationTestCase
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
            if (!$user->id) {
                continue;
            }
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

    public function testOnlyOneReminderMailWithinTheCooldown(): void
    {
        $user = $this->createUser(['fl_activation' => 'flrtest-act-' . bin2hex(random_bytes(8))]);
        $this->interceptMails(1);

        $first = new RegisterPageBusinessLogicHarness();
        $first->callRemindUnactivatedUser($user);
        // a new page instance (fe a new session) is still blocked - the cooldown is stored in the database
        $second = new RegisterPageBusinessLogicHarness();
        $second->callRemindUnactivatedUser($user);

        $this->assertSame(1, $this->sentMails);
        // the visitor gets the same answer both times
        $this->assertFalse($first->formIsShown());
        $this->assertFalse($second->formIsShown());
        $this->assertSame((string)$first->getAlert()->getText(), (string)$second->getAlert()->getText());
    }

    public function testNoCooldownIsStartedIfTheReminderMailFails(): void
    {
        $user = $this->createUser(['fl_activation' => 'flrtest-act-' . bin2hex(random_bytes(8))]);
        $this->interceptMails(0);

        (new RegisterPageBusinessLogicHarness())->callRemindUnactivatedUser($user);

        $this->assertEmpty($this->wire('cache')->get(FrontendLoginRegisterPages::mailCooldownCacheName($user, 'reminder')));
    }

    public function testLanguageIsRestoredWhenSendingTheActivationMailThrows(): void
    {
        if (!$this->wire('modules')->isInstalled('LanguageSupport')) {
            $this->markTestSkipped('LanguageSupport is not installed.');
        }
        $user = $this->createUser(['fl_activation' => 'flrtest-act-' . bin2hex(random_bytes(8))]);
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            throw new RuntimeException('flr test: mail failure');
        });

        $page = new RegisterPageBusinessLogicHarness();
        try {
            $page->callSendActivationMail($user);
            $this->fail('The exception of the mail module was expected to bubble up.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($page->siteLanguageId(), (int)$this->wire('user')->language->id);
    }

    public function testAFailingSaveOfTheNewUserReturnsFalse(): void
    {
        $this->hookIds[] = wire()->addHookBefore('Pages::save', function (HookEvent $event) {
            $page = $event->arguments(0);
            if ($page instanceof User && str_starts_with((string)$page->name, 'flr-integration-fail-')) {
                throw new WireException('flr test: save failure');
            }
        });
        $user = new User();
        $user->of(false);
        $user->name = 'flr-integration-fail-' . bin2hex(random_bytes(4));
        $user->email = $user->name . '@example.com';
        $user->pass = bin2hex(random_bytes(12));
        $this->createdUsers[] = $user;

        $this->assertFalse((new RegisterPageBusinessLogicHarness())->callSaveNewUser($user));
        $this->assertSame(0, (int)$user->id);
    }

    public function testUnusedDeleteDateTimeMethodHasBeenRemoved(): void
    {
        $this->assertFalse(method_exists(RegisterPage::class, 'getDeleteDateTime'));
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
}
