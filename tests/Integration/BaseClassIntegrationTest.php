<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/BaseClassHarness.php';

use FrontendLoginRegister\FrontendLoginRegisterPages;
use ProcessWire\User;
use ReflectionClass;
use ReflectionMethod;

/**
 * Integration coverage for FrontendLoginRegisterPages (and the login redirect that uses it):
 * - getSavedUserLanguage() falls back to the default language if no language is stored.
 * - The temp folder for profile images is only created when it is needed.
 * - setFormFieldValues() only writes to real, non-protected fields of the user template.
 * - setRedirectSuccess() is used after the login, but only for URLs of the own site.
 * - The redirect page after login is computed only once per request.
 */
final class BaseClassIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

    protected function tearDown(): void
    {
        if (FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown();
            return;
        }
        $this->wire('session')->remove('prevPage');
        $this->wire('session')->remove('deletion');
        $this->wire('session')->remove('deletion_time');
        foreach ($this->createdUsers as $user) {
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];

        parent::tearDown();
    }

    public function testSavedUserLanguageFallsBackToTheDefaultLanguageIfNoneIsStored(): void
    {
        if (!$this->wire('modules')->isInstalled('LanguageSupport')) {
            $this->markTestSkipped('LanguageSupport is not installed.');
        }
        $user = $this->createUser();
        // remove the stored language, like for users created before language support was installed
        $table = $this->wire('fields')->get('language')->getTable();
        $this->wire('database')->exec("DELETE FROM `$table` WHERE pages_id=" . (int)$user->id);

        $reflectionClass = new ReflectionClass(FrontendLoginRegisterPages::class);
        $instance = $reflectionClass->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(FrontendLoginRegisterPages::class, 'getSavedUserLanguage');
        $language = $method->invoke($instance, $user);

        $this->assertSame($this->wire('languages')->getDefault()->id, $language->id);
    }

    public function testProfileImageTempDirIsOnlyCreatedWhenNeeded(): void
    {
        $page = new BasePagesHarness();
        $this->assertSame('', $page->tempDirPathProperty());

        $path = $page->callProfileImageTempDirPath();

        $this->assertDirectoryExists($path);
        $this->assertSame($path, $page->callProfileImageTempDirPath());
    }

    public function testFormValuesAreNotWrittenToProtectedOrUnknownUserFields(): void
    {
        $code = 'flrtest-act-' . bin2hex(random_bytes(8));
        $user = $this->createUser(['fl_activation' => $code]);
        $rolesBefore = $user->roles->explode('id');

        $page = new BasePagesHarness();
        // none of these form elements may change anything on the user
        $page->addTextField('roles');
        $page->addTextField('fl_activation');
        $page->addTextField('admin_theme');
        $page->addTextField('flr_not_a_field');
        $page->callSetFormFieldValues($user);
        $user->save();

        $this->wire('pages')->uncache($user);
        $fresh = $this->wire('users')->get($user->id);
        $this->assertSame($rolesBefore, $fresh->roles->explode('id'));
        $this->assertSame($code, (string)$fresh->getUnformatted('fl_activation'));
        $this->assertNull($user->get('flr_not_a_field'));
    }

    public function testRedirectSuccessOnlyAcceptsUrlsOfTheOwnSite(): void
    {
        $page = new BasePagesHarness();

        $page->setRedirectSuccess('/flr-test-target/');
        $this->assertSame('/flr-test-target/', $page->callGetRedirectSuccess());

        $page->setRedirectSuccess('https://evil.example/');
        $this->assertSame('', $page->callGetRedirectSuccess());

        $page->setRedirectSuccess('//evil.example/');
        $this->assertSame('', $page->callGetRedirectSuccess());
    }

    public function testLoginRedirectUsesTheUrlSetViaSetRedirectSuccess(): void
    {
        $page = new LoginPageRedirectHarness();
        $page->setRedirectSuccess('/flr-test-target/');

        $this->assertSame('/flr-test-target/', $page->callGetRedirectUrlAfterLogin());
    }

    public function testLoginRedirectIgnoresExternalUrls(): void
    {
        $page = new LoginPageRedirectHarness();
        $page->setRedirectSuccess('https://evil.example/');

        $this->assertStringNotContainsString('evil.example', $page->callGetRedirectUrlAfterLogin());
    }

    public function testDeletionLinkHasPriorityOverTheCustomRedirect(): void
    {
        $this->wire('session')->set('deletion', 'deleteaccountcode=abc');
        $this->wire('session')->set('deletion_time', time());
        $page = new LoginPageRedirectHarness();
        $page->setRedirectSuccess('/flr-test-target/');

        $url = $page->callGetRedirectUrlAfterLogin();

        $this->assertStringContainsString('?deleteaccountcode=abc', $url);
        $this->assertStringNotContainsString('flr-test-target', $url);
    }

    public function testRedirectPageAfterLoginIsComputedOnlyOnce(): void
    {
        // "previous page" redirect: the session value is removed on the first call - a second call
        // used to fall back to the login page (fe Ajax redirect URL first, redirect afterward)
        $this->wire('session')->set('prevPage', 1);
        $page = new LoginPageRedirectHarness(['input_redirectSuccess' => -1]);

        $this->assertSame(1, $page->callGetRedirectPageIdAfterLogin());
        $this->assertSame(1, $page->callGetRedirectPageIdAfterLogin());
    }

    private function createUser(array $fields = []): User
    {
        $user = new User();
        $user->of(false);
        $user->name = 'flr-integration-test-' . bin2hex(random_bytes(4));
        $user->email = $user->name . '@example.com';
        $user->pass = bin2hex(random_bytes(12));
        $guestRole = $this->wire('roles')->get('guest');
        if ($guestRole->id) {
            $user->addRole($guestRole);
        }
        foreach ($fields as $name => $value) {
            $user->set($name, $value);
        }
        $user->save();
        $this->createdUsers[] = $user;
        return $user;
    }
}
