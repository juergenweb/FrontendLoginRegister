<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use FrontendLoginRegister\FrontendLoginRegisterPages;
use ProcessWire\HookEvent;
use ProcessWire\User;
use ReflectionProperty;
use RuntimeException;

use function ProcessWire\wire;

/**
 * Integration coverage for the language handling of the two mails sent by the LazyCron jobs
 * (sendReminderMail(), sendDeletionConfirmationMail()): both switch to the stored language of the
 * recipient, and the language has to be switched back even if building the mail throws an exception.
 */
final class CronMailLanguageIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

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
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];
        parent::tearDown();
    }

    public function testLanguageIsRestoredIfBuildingTheReminderMailThrows(): void
    {
        $user = $this->createUserWithOtherLanguage();
        $this->failBuildingTheMail();

        $mailer = new FrontendLoginRegisterPages('flr-test-reminder');
        try {
            $mailer->sendReminderMail($user);
            $this->fail('The exception was expected to bubble up.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($this->siteLanguageId($mailer), (int)$this->wire('user')->language->id);
    }

    public function testLanguageIsRestoredIfBuildingTheDeletionConfirmationMailThrows(): void
    {
        $user = $this->createUserWithOtherLanguage();
        $this->failBuildingTheMail();

        $mailer = new FrontendLoginRegisterPages('flr-test-deletion');
        $config = new ReflectionProperty($mailer, 'loginregisterConfig');
        $config->setAccessible(true);
        $config->setValue($mailer, array_merge($config->getValue($mailer), ['input_prevent_send_deletion_email' => 0]));
        try {
            $mailer->sendDeletionConfirmationMail($user);
            $this->fail('The exception was expected to bubble up.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame($this->siteLanguageId($mailer), (int)$this->wire('user')->language->id);
    }

    /**
     * Throw an exception after the language has been switched, but before the mail is sent
     */
    private function failBuildingTheMail(): void
    {
        $this->hookIds[] = wire()->addHookBefore('FrontendLoginRegisterPages::generateNoReplyText',
            function (HookEvent $event) {
                throw new RuntimeException('flr test: failure while building the mail');
            });
        // never send a real mail, even if the hook above does not fire
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) {
            $event->replace = true;
            $event->return = 1;
        });
    }

    private function createUserWithOtherLanguage(): User
    {
        if (!$this->wire('modules')->isInstalled('LanguageSupport')) {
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

        $user = new User();
        $user->of(false);
        $user->name = 'flr-integration-test-' . bin2hex(random_bytes(4));
        $user->email = $user->name . '@example.com';
        $user->pass = bin2hex(random_bytes(12));
        $user->language = $otherLanguage;
        $user->fl_activation = 'flrtest-act-' . bin2hex(random_bytes(8));
        $guestRole = $this->wire('roles')->get('guest');
        if ($guestRole->id) {
            $user->addRole($guestRole);
        }
        $user->save();
        $this->createdUsers[] = $user;
        return $user;
    }

    private function siteLanguageId(FrontendLoginRegisterPages $mailer): int
    {
        $property = new ReflectionProperty($mailer, 'site_language_id');
        $property->setAccessible(true);
        return (int)$property->getValue($mailer);
    }
}
