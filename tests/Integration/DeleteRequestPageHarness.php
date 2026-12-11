<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\DeleteRequestPage;
use FrontendLoginRegister\FrontendLoginRegisterPages;
use ProcessWire\User;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Test harness for DeleteRequestPage.
 *
 * DeleteRequestPage::__construct() redirects (and exits the process) depending on the module
 * configuration and the login state. This harness skips it and calls the base class constructor
 * directly, then exposes the protected methods the tests need.
 */
class DeleteRequestPageHarness extends DeleteRequestPage
{
    public function __construct()
    {
        FrontendLoginRegisterPages::__construct('deleteaccount-form');
    }

    public function callRegisterFailedDeletionRequest(User $user): int
    {
        return $this->registerFailedDeletionRequest($user);
    }

    public function callTooManyFailedDeletionRequests(User $user): bool
    {
        return $this->tooManyFailedDeletionRequests($user);
    }

    public function callResetFailedDeletionRequests(User $user): void
    {
        $this->resetFailedDeletionRequests($user);
    }

    public function callTooManyFailedDeletionRequestsText(): string
    {
        return $this->tooManyFailedDeletionRequestsText();
    }

    public function callDeletionRequestRefusal(User $user): ?string
    {
        return $this->deletionRequestRefusal($user);
    }

    public function callSuperuserDeletionText(): string
    {
        return $this->superuserDeletionText();
    }

    public function callSendDeletionLink(User $user): bool
    {
        return $this->sendDeletionLink($user);
    }

    /**
     * Use the given text for a mail text in every language
     * @param string $configKey - fe input_deleteaccounttext
     * @param string $text
     * @return void
     */
    public function useMailText(string $configKey, string $text): void
    {
        foreach (array_keys($this->loginregisterConfig) as $key) {
            if (str_starts_with((string)$key, $configKey . '__')) {
                $this->loginregisterConfig[$key] = $text;
            }
        }
        $this->loginregisterConfig[$configKey] = $text;
    }

    public function siteLanguageId(): int
    {
        return (int)$this->site_language_id;
    }
}
