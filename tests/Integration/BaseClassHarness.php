<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendForms\InputText;
use FrontendLoginRegister\FrontendLoginRegisterPages;
use FrontendLoginRegister\LoginPage;
use ProcessWire\User;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of these harnesses do not
// exist, so stop here - the tests using them are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Exposes protected methods of FrontendLoginRegisterPages to the integration tests.
 */
class BasePagesHarness extends FrontendLoginRegisterPages
{
    public function __construct()
    {
        parent::__construct('base-pages-harness');
    }

    public function tempDirPathProperty(): string
    {
        return $this->tmp_profile_image_dir_path;
    }

    public function callProfileImageTempDirPath(): string
    {
        return $this->profileImageTempDirPath();
    }

    public function addTextField(string $name): void
    {
        $this->add(new InputText($name));
    }

    public function callSetFormFieldValues(User $user): void
    {
        $this->setFormFieldValues($user);
    }

    public function callGetRedirectSuccess(): string
    {
        return $this->getRedirectSuccess();
    }
}

/**
 * Exposes the redirect logic of LoginPage after a successful login.
 * The LoginPage constructor (Tfa, hooks, form fields) is not needed for it, so only the base
 * class constructor runs.
 */
class LoginPageRedirectHarness extends LoginPage
{
    public function __construct(array $configOverrides = [])
    {
        FrontendLoginRegisterPages::__construct('login-form');
        foreach ($configOverrides as $key => $value) {
            $this->loginregisterConfig[$key] = $value;
        }
    }

    public function callGetRedirectUrlAfterLogin(): string
    {
        return $this->getRedirectUrlAfterLogin();
    }

    public function callGetRedirectPageIdAfterLogin(): int
    {
        return $this->getRedirectPageIdAfterLogin();
    }
}

/**
 * Exposes the brute force protection of LoginPage (failed logins per account, account lock,
 * mail cooldowns). Like LoginPageRedirectHarness, only the base class constructor runs.
 */
class LoginPageSecurityHarness extends LoginPage
{
    public function __construct()
    {
        FrontendLoginRegisterPages::__construct('login-form');
    }

    public function callRegisterFailedLogin(User $user): int
    {
        return $this->registerFailedLogin($user);
    }

    public function callFailedLogins(User $user): int
    {
        return $this->failedLogins($user);
    }

    public function callLockAccountAfterFailedLogins(User $user): bool
    {
        return $this->lockAccountAfterFailedLogins($user);
    }

    public function callHandleLockedAccount(User $user): void
    {
        $this->handleLockedAccount($user);
    }

    public function callHandleValidLogin(User $user): void
    {
        $this->handleValidLogin($user);
    }

    public function callAjaxBodyAfterFailedLogin(): string
    {
        return $this->ajaxBodyAfterFailedLogin();
    }

    public function isFormShown(): bool
    {
        return (bool)$this->showForm;
    }
}
