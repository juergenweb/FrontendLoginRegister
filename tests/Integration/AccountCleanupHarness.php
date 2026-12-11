<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\FrontendLoginRegisterPages;
use ProcessWire\User;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Exposes FrontendLoginRegisterPages::activateUserAccount() to the integration tests.
 *
 * Extends the base class directly instead of ActivationPage, because ActivationPage::__construct()
 * redirects away (and exits the process) if no activation code is present in the query string.
 * The base class constructor has no such side effect - the module itself instantiates it the same
 * way inside its LazyCron jobs.
 */
class AccountCleanupHarness extends FrontendLoginRegisterPages
{
    public function __construct()
    {
        parent::__construct('account-cleanup-harness');
    }

    public function callActivateUserAccount(User $user): bool
    {
        return $this->activateUserAccount($user);
    }
}
