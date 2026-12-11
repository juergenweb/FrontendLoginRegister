<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use FrontendForms\Link;
use FrontendLoginRegister\RegisterPage;

/**
 * Integration coverage for FrontendLoginRegisterPages::loginLink(), which builds a Link pointing at
 * the real login page. (The tests for RegisterPage::getDeleteDateTime() have been removed together
 * with this unused method.)
 *
 * Exercised on a guest-constructed RegisterPage, which is safe (RegisterPage only redirects a
 * guest-constructed instance away if a user IS logged in).
 */
final class LoginLinkAndDeleteDateTimeIntegrationTest extends IntegrationTestCase
{
    public function testLoginLinkPointsAtTheRealLoginPage(): void
    {
        $page = new RegisterPage();
        $link = $page->loginLink();

        $this->assertInstanceOf(Link::class, $link);

        $loginPage = $this->wire('pages')->get('template=fl_loginpage');
        $this->assertSame($loginPage->url, $link->getAttribute('href'));
    }
}
