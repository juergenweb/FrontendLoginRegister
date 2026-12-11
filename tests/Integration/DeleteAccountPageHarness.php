<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\DeleteAccountPage;
use FrontendLoginRegister\FrontendLoginRegisterPages;
use ProcessWire\User;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Test harness for DeleteAccountPage.
 *
 * DeleteAccountPage::__construct() reads the code from the real query string and redirects away
 * (exiting the process) if none is present or the visitor is a guest. This harness skips that
 * constructor, calls the base class constructor directly and then runs the same
 * initDeletionForm() step the real constructor runs, with the code passed in by the test.
 *
 * isValid() can be forced to true to simulate a submission that passed all FrontendForms checks
 * (form id, CSRF token, timing) - exactly what a forged submission of an empty form would do.
 */
class DeleteAccountPageHarness extends DeleteAccountPage
{
    private bool $simulateSubmission = false;

    /** @var int - how often logoutDeletedUser() has been called (the real logout is not run: it
     *  destroys the PHP session, which does not work in the CLI test process) */
    public int $logoutCalls = 0;

    public function __construct(string $code)
    {
        FrontendLoginRegisterPages::__construct('deletion-form');
        $this->queryString = $code;
        $this->initDeletionForm();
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

    public function isDeletionAllowed(): bool
    {
        return $this->deletionAllowed;
    }

    public function callAccountDeletionForbidden(User $user): bool
    {
        return $this->accountDeletionForbidden($user);
    }

    public function callPrependBody(): string
    {
        return $this->prependBody();
    }

    public function callStartDeletionSession(string $queryString): void
    {
        $this->startDeletionSession($queryString);
    }

    public function callHasValidDeletionSession(): bool
    {
        return $this->hasValidDeletionSession();
    }

    public function callClearDeletionSession(): void
    {
        $this->clearDeletionSession();
    }

    public function callDeletionErrorText(): string
    {
        return $this->deletionErrorText();
    }

    protected function logoutDeletedUser(): void
    {
        $this->logoutCalls++;
    }

    public function callSuperuserDeletionText(): string
    {
        return $this->superuserDeletionText();
    }
}
