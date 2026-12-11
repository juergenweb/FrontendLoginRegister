<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/DeleteRequestPageHarness.php';

use FrontendLoginRegister\DeleteRequestPage;
use FrontendLoginRegister\TextHelper;
use ProcessWire\HookEvent;
use ProcessWire\User;
use RuntimeException;

use function ProcessWire\wire;

/**
 * Integration coverage for DeleteRequestPage:
 * - Wrong passwords on the publicly reachable variant are counted per account in the database,
 *   so a new session does not reset them; after MAX_FAILED_DELETION_REQUESTS the account is
 *   blocked for deletion requests.
 * - Superuser, blocked, locked and not activated accounts get no deletion link.
 * - The deletion code is stored before the mail is sent and removed again if the mail fails.
 * - The language of the visitor is restored even if sending the mail throws an exception.
 * (Which visitors get redirected is covered by the unit test of
 * ModuleConfigHelper::deletionRequestRedirectRequired().)
 */
final class DeleteRequestPageIntegrationTest extends IntegrationTestCase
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
            $this->wire('cache')->delete(DeleteRequestPage::failedDeletionRequestsCacheName($user));
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    public function testAccountIsBlockedAfterTooManyFailedRequests(): void
    {
        $user = $this->createUser();
        $page = new DeleteRequestPageHarness();

        for ($i = 1; $i < DeleteRequestPage::MAX_FAILED_DELETION_REQUESTS; $i++) {
            $page->callRegisterFailedDeletionRequest($user);
            $this->assertFalse($page->callTooManyFailedDeletionRequests($user));
        }
        $page->callRegisterFailedDeletionRequest($user);
        $this->assertTrue($page->callTooManyFailedDeletionRequests($user));
        $this->assertSame($page->callTooManyFailedDeletionRequestsText(), $page->callDeletionRequestRefusal($user));
    }

    public function testFailedRequestsAreNotResetByANewSession(): void
    {
        $user = $this->createUser();
        for ($i = 0; $i < DeleteRequestPage::MAX_FAILED_DELETION_REQUESTS; $i++) {
            (new DeleteRequestPageHarness())->callRegisterFailedDeletionRequest($user);
        }
        // a new page instance with fresh session values still sees the counter (stored in the database)
        $this->wire('session')->remove('attempts');
        $this->wire('session')->remove('blocked');

        $this->assertTrue((new DeleteRequestPageHarness())->callTooManyFailedDeletionRequests($user));
    }

    public function testResetClearsTheCounter(): void
    {
        $user = $this->createUser();
        $page = new DeleteRequestPageHarness();
        for ($i = 0; $i < DeleteRequestPage::MAX_FAILED_DELETION_REQUESTS; $i++) {
            $page->callRegisterFailedDeletionRequest($user);
        }
        $page->callResetFailedDeletionRequests($user);

        $this->assertFalse($page->callTooManyFailedDeletionRequests($user));
    }

    public function testCountersArePerAccount(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $page = new DeleteRequestPageHarness();
        for ($i = 0; $i < DeleteRequestPage::MAX_FAILED_DELETION_REQUESTS; $i++) {
            $page->callRegisterFailedDeletionRequest($user);
        }

        $this->assertFalse($page->callTooManyFailedDeletionRequests($other));
    }

    public function testRegularAccountIsNotRefused(): void
    {
        $this->assertNull((new DeleteRequestPageHarness())->callDeletionRequestRefusal($this->createUser()));
    }

    public function testSuperuserIsRefused(): void
    {
        $page = new DeleteRequestPageHarness();
        $superuser = $this->createUser(['superuser' => true]);

        $this->assertSame($page->callSuperuserDeletionText(), $page->callDeletionRequestRefusal($superuser));
    }

    public function testLockedAccountIsRefused(): void
    {
        $user = $this->createUser(['fl_unlockaccount' => 'flrtest-lock-' . bin2hex(random_bytes(8))]);

        $this->assertNotNull((new DeleteRequestPageHarness())->callDeletionRequestRefusal($user));
    }

    public function testNotActivatedAccountIsRefused(): void
    {
        $user = $this->createUser(['fl_activation' => 'flrtest-act-' . bin2hex(random_bytes(8))]);

        $this->assertNotNull((new DeleteRequestPageHarness())->callDeletionRequestRefusal($user));
    }

    public function testDeletionCodeIsStoredWhenTheMailHasBeenSent(): void
    {
        $user = $this->createUser();
        $this->interceptMails(1);

        $this->assertTrue((new DeleteRequestPageHarness())->callSendDeletionLink($user));

        $fresh = $this->reloadUser($user);
        $this->assertNotSame('', (string)$fresh->getUnformatted('fl_deleteaccount'));
        $this->assertNotEmpty($fresh->getUnformatted('fl_deleteaccountdatetime'));
    }

    public function testOnlyTheHashOfTheDeletionCodeIsStored(): void
    {
        $user = $this->createUser();
        $body = '';
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use (&$body) {
            $body = (string)$event->object->bodyHTML;
            $event->replace = true;
            $event->return = 1;
        });

        $this->assertTrue((new DeleteRequestPageHarness())->callSendDeletionLink($user));

        $this->assertSame(1, preg_match('/deleteaccountcode=([^"&\s<]+)/', $body, $matches));
        $stored = (string)$this->reloadUser($user)->getUnformatted('fl_deleteaccount');
        $this->assertNotSame($matches[1], $stored);
        $this->assertSame(TextHelper::hashCode($matches[1]), $stored);
    }

    public function testTheDeletionMailContainsTheLifetimeOfTheLink(): void
    {
        $user = $this->createUser();
        $body = '';
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use (&$body) {
            $body = (string)$event->object->bodyHTML;
            $event->replace = true;
            $event->return = 1;
        });
        $page = new DeleteRequestPageHarness();
        $page->useMailText('input_deleteaccounttext', '<p>Valid for [[EXPIRATIONTIME]]: [[DELETEACCOUNTLINK]]</p>');

        $this->assertTrue($page->callSendDeletionLink($user));

        $this->assertStringNotContainsString('[[EXPIRATIONTIME]]', $body);
        $this->assertStringContainsString('Valid for ' . $page->deletionLinkLifetimeText() . ':', $body);
    }

    public function testTheLifetimeTextMatchesTheLifetimeConstant(): void
    {
        $page = new DeleteRequestPageHarness();
        $minutes = intdiv(DeleteRequestPageHarness::DELETION_LINK_LIFETIME, 60);

        $this->assertStringStartsWith($minutes . ' ', $page->deletionLinkLifetimeText());
    }

    public function testDeletionCodeIsRemovedAgainWhenTheMailFails(): void
    {
        $user = $this->createUser();
        $codeDuringSend = null;
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use ($user, &$codeDuringSend) {
            // the code must already be stored in the database when the mail is sent
            $this->wire('pages')->uncache($user);
            $codeDuringSend = (string)$this->wire('users')->get($user->id)->getUnformatted('fl_deleteaccount');
            $event->replace = true;
            $event->return = 0;
        });

        $this->assertFalse((new DeleteRequestPageHarness())->callSendDeletionLink($user));

        $this->assertNotSame('', (string)$codeDuringSend);
        $this->assertSame('', (string)$this->reloadUser($user)->getUnformatted('fl_deleteaccount'));
    }

    public function testLanguageIsRestoredWhenSendingTheMailThrows(): void
    {
        if (!$this->wire('modules')->isInstalled('LanguageSupport')) {
            $this->markTestSkipped('LanguageSupport is not installed.');
        }
        $user = $this->createUser();
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            throw new RuntimeException('flr test: mail failure');
        });

        $page = new DeleteRequestPageHarness();
        try {
            $page->callSendDeletionLink($user);
            $this->fail('The exception of the mail module was expected to bubble up.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($page->siteLanguageId(), (int)$this->wire('user')->language->id);
    }

    private function interceptMails(int $return): void
    {
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use ($return) {
            $event->replace = true;
            $event->return = $return;
        });
    }

    private function createUser(array $options = []): User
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
        if (!empty($options['superuser'])) {
            $user->addRole($this->wire('roles')->get('superuser'));
        }
        if (isset($options['fl_unlockaccount'])) {
            $user->fl_unlockaccount = $options['fl_unlockaccount'];
        }
        if (isset($options['fl_activation'])) {
            $user->fl_activation = $options['fl_activation'];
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
