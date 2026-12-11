<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\FrontendLoginRegisterPages;
use FrontendLoginRegister\LogoutPage;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Test harness for LogoutPage.
 * Skips the guest redirect of the real constructor and counts the logout calls instead of
 * really logging out ($session->logout() destroys the PHP session, which does not work in the
 * CLI test process). isValid() can be forced to true to simulate a submitted logout form.
 */
class LogoutPageHarness extends LogoutPage
{
    private bool $simulateSubmission = false;

    public int $logoutCalls = 0;

    public function __construct()
    {
        FrontendLoginRegisterPages::__construct('logout');
        $this->initLogoutForm();
    }

    public function simulateSubmission(bool $submitted = true): self
    {
        $this->simulateSubmission = $submitted;
        return $this;
    }

    public function isValid(): bool
    {
        return $this->simulateSubmission;
    }

    protected function performLogout(): void
    {
        $this->logoutCalls++;
    }
}
