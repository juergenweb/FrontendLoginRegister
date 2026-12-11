<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\LoginPage;
use ProcessWire\User;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Real, guest-constructed LoginPage instance for exercising LoginPage::checkIfAccountLocked(),
 * which is protected.
 *
 * LoginPage::__construct() redirects away (and exits the process!) if a user IS logged in, so this
 * harness must only ever be constructed as a guest - fine here, since checkIfAccountLocked() does
 * not depend on being logged in (it just inspects the given $user's fl_unlockaccount field).
 */
class LoginPageBusinessLogicHarness extends LoginPage
{
    public function callCheckIfAccountLocked(User $user): bool
    {
        return $this->checkIfAccountLocked($user);
    }
}
