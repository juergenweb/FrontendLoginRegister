<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\ForgotLogindataPage;
use FrontendLoginRegister\FrontendLoginRegisterPages;
use ProcessWire\User;

require_once __DIR__ . '/bootstrap.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Test harness for ForgotLogindataPage.
 *
 * The real constructor redirects logged-in visitors. This harness skips it, calls the base class
 * constructor directly and exposes the protected methods the tests need.
 */
class ForgotLogindataPageHarness extends ForgotLogindataPage
{
    public function __construct()
    {
        FrontendLoginRegisterPages::__construct('forgotlogindata-form');
    }

    public function callProcessRecoveryRequest(User $user): bool
    {
        return $this->processRecoveryRequest($user);
    }

    public function callRecoveryMailCooldownActive(User $user): bool
    {
        return $this->recoveryMailCooldownActive($user);
    }

    public function siteLanguageId(): int
    {
        return (int)$this->site_language_id;
    }
}
