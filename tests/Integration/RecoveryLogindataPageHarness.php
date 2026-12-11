<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\FrontendLoginRegisterPages;
use FrontendLoginRegister\RecoveryLogindataPage;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Test harness for RecoveryLogindataPage.
 *
 * The real constructor reads the code from the query string and redirects away (exiting the
 * process) if none is present. This harness skips it, calls the base class constructor directly
 * and then runs the same initRecoveryForm() step, with the code passed in by the test.
 * isValid() can be forced to true to simulate a submission that passed all FrontendForms checks.
 */
class RecoveryLogindataPageHarness extends RecoveryLogindataPage
{
    private bool $simulateSubmission = false;

    public function __construct(string $code)
    {
        FrontendLoginRegisterPages::__construct('recoverylogindata-form');
        $this->queryString = $code;
        $this->initRecoveryForm();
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

    public function isRecoveryAllowed(): bool
    {
        return $this->recoveryAllowed;
    }

    public function callRecoveryLinkExpiredText(): string
    {
        return $this->recoveryLinkExpiredText();
    }
}
