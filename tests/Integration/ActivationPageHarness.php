<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\ActivationPage;
use FrontendLoginRegister\FrontendLoginRegisterPages;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Test harness for ActivationPage.
 *
 * ActivationPage::__construct() reads the code from the real query string and redirects away
 * (exiting the process) if none is present - and $input->queryStringClean() does not pick up
 * query parameters set from PHP after ProcessWire has bootstrapped. So this harness skips that
 * constructor, calls the base class constructor directly and then runs the same
 * initConfirmation() step the real constructor runs, with the code passed in by the test.
 */
class ActivationPageHarness extends ActivationPage
{
    /** @var bool - if true, isValid() reports a successfully submitted confirmation form */
    private bool $simulateSubmission = false;

    /** @var int - how often performConfirmedAction() has been called */
    public int $actionCalls = 0;

    /**
     * @param bool $verify
     * @param string $code
     * @param array $configOverrides - module configuration values to use instead of the stored ones
     */
    public function __construct(bool $verify, string $code, array $configOverrides = [])
    {
        FrontendLoginRegisterPages::__construct('activation');
        foreach ($configOverrides as $key => $value) {
            $this->loginregisterConfig[$key] = $value;
        }
        $this->initConfirmation($verify, $code);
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

    public function isUserFound(): bool
    {
        return $this->userFound;
    }

    public function callPerformConfirmedAction(): bool
    {
        return $this->performConfirmedAction();
    }

    public function callExpiredAccountDeletedText(): string
    {
        return $this->expiredAccountDeletedText();
    }

    public function callHomepageUrl(): string
    {
        return $this->homepageUrl();
    }

    protected function performConfirmedAction(): bool
    {
        $this->actionCalls++;
        return parent::performConfirmedAction();
    }
}
