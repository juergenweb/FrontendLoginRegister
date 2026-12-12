<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\FrontendLoginRegisterPages;
use FrontendLoginRegister\RecoveryLogindataPage;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ValidatesFieldRules.php';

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
 * isValid() can be forced to true to simulate a submission that passed all FrontendForms checks,
 * submitted values can be simulated, and the login type (username or email) can be set.
 */
class RecoveryLogindataPageHarness extends RecoveryLogindataPage
{
    use ValidatesFieldRules;

    private bool $simulateSubmission = false;

    /** @var string[] - the headers sent by the page */
    public array $sentHeaders = [];

    /** @var array<string, string> - simulated values by field name without the form id */
    private array $simulatedValues = [];

    public function __construct(string $code, ?string $loginType = null)
    {
        FrontendLoginRegisterPages::__construct('recoverylogindata-form');
        // isValid() is replaced below, so FrontendForms never builds the CAPTCHA field - with a
        // CAPTCHA type like SliderCaptcha set in the FrontendForms config, render() would then fail
        // on the missing field. The CAPTCHA is not part of these tests, so disable it.
        $this->disableCaptcha();
        if ($loginType !== null) {
            $this->loginregisterConfig['input_selectlogin'] = $loginType;
        }
        $this->queryString = $code;
        $this->initRecoveryForm();
    }

    public function simulateSubmission(bool $submitted = true, array $values = []): self
    {
        $this->simulateSubmission = $submitted;
        $this->simulatedValues = $values;
        return $this;
    }

    protected function submittedUsername(): ?string
    {
        return $this->simulatedValues['username'] ?? null;
    }

    public function getValue(string $name): string|array|null
    {
        $name = str_replace($this->getID() . '-', '', $name);
        return $this->simulatedValues[$name] ?? null;
    }

    protected function sendHeader(string $header): void
    {
        $this->sentHeaders[] = $header;
    }

    public function callAllowOwnUsername(): void
    {
        $this->allowOwnUsername();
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
