<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\RegisterPage;
use ProcessWire\User;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Real, fully-constructed RegisterPage instance for exercising independent bits of business logic
 * against a live ProcessWire instance:
 *  - RegisterPage::getUserByActivationCode(), which looks up a not-yet-activated account by email
 *  - FrontendLoginRegisterPages::getDateFormat(), inherited from the shared base class, which
 *    resolves the configured date format for a given user's language
 *  - RegisterPage::remindUnactivatedUser(), sendActivationMail() and saveNewUser() - the reminder
 *    mail cooldown and the error handling when creating an account
 *  - FrontendLoginRegisterPages::getRedirectSuccess(), the protected getter for the URL set via
 *    the public setRedirectSuccess()
 *
 * RegisterPage::__construct() redirects away (and exits the process!) if a user IS logged in, so
 * this harness must only ever be constructed as a guest - fine here, since none of these methods
 * depend on being logged in.
 */
class RegisterPageBusinessLogicHarness extends RegisterPage
{
    public function callGetUserByActivationCode(string $email): ?User
    {
        return $this->getUserByActivationCode($email);
    }

    public function callGetDateFormat(User $user): string
    {
        return $this->getDateFormat($user);
    }

    public function callRemindUnactivatedUser(User $user): void
    {
        $this->remindUnactivatedUser($user);
    }

    public function callSendActivationMail(User $user): bool
    {
        return $this->sendActivationMail($user);
    }

    public function callSaveNewUser(User $user): bool
    {
        return $this->saveNewUser($user);
    }

    public function formIsShown(): bool
    {
        return (bool)$this->showForm;
    }

    public function siteLanguageId(): int
    {
        return (int)$this->site_language_id;
    }

    public function callGetRedirectSuccess(): string
    {
        return $this->getRedirectSuccess();
    }
}
