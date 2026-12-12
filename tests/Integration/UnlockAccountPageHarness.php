<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\FrontendLoginRegisterPages;
use FrontendLoginRegister\UnlockAccountPage;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ValidatesFieldRules.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Test harness for UnlockAccountPage.
 * The real constructor reads the code from the query string and redirects away (exiting the
 * process) if none is present. This harness skips it, calls the base class constructor directly
 * and then runs the same initUnlockForm() step, with the code passed in by the test.
 * isValid() can be forced to true to simulate a submission that passed all FrontendForms checks,
 * and sent headers are recorded instead of being sent.
 */
class UnlockAccountPageHarness extends UnlockAccountPage
{
    use ValidatesFieldRules;

    private bool $simulateSubmission = false;

    /** @var string[] */
    public array $sentHeaders = [];

    public function __construct(string $code)
    {
        FrontendLoginRegisterPages::__construct('unlockaccount-form');
        // isValid() is replaced below, so FrontendForms never builds the CAPTCHA field - with a
        // CAPTCHA type like SliderCaptcha set in the FrontendForms config, render() would then fail
        // on the missing field. The CAPTCHA is not part of these tests, so disable it.
        $this->disableCaptcha();
        $this->queryString = $code;
        $this->initUnlockForm();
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

    protected function sendHeader(string $header): void
    {
        $this->sentHeaders[] = $header;
    }

    public function isUnlockAllowed(): bool
    {
        return $this->unlockAllowed;
    }
}
