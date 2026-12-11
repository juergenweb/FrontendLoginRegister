<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

// Loaded directly instead of relying on Composer's classmap autoloading - same as the other
// helper tests in this directory.
require_once __DIR__ . '/../../helpers/InstallHelper.php';

use FrontendLoginRegister\InstallHelper;
use PHPUnit\Framework\TestCase;

/*
 * Unit tests for FrontendLoginRegister\InstallHelper.
 * These need no ProcessWire bootstrap at all - InstallHelper is pure PHP.
 */
final class InstallHelperTest extends TestCase
{
    /*
    |--------------------------------------------------------------------------
    | uniqueName()
    |--------------------------------------------------------------------------
    */

    public function testUniqueNameReturnsTheNameIfItIsFree(): void
    {
        $this->assertSame('login', InstallHelper::uniqueName('login', fn(string $n): bool => false));
    }

    /**
     * Regression test: the installation failed half way if a page named fe "login" existed already
     * under the homepage.
     */
    public function testUniqueNameAppendsTheFirstFreeNumber(): void
    {
        $taken = ['login', 'login-1', 'login-2'];

        $this->assertSame('login-3', InstallHelper::uniqueName('login', fn(string $n): bool => in_array($n, $taken, true)));
    }

    public function testUniqueNameStopsAfterTheMaximumNumberOfAttempts(): void
    {
        $result = InstallHelper::uniqueName('login', fn(string $n): bool => $n === 'login' || str_starts_with($n, 'login-') && strlen($n) <= 8, 3);

        $this->assertStringStartsWith('login-', $result);
        $this->assertNotContains($result, ['login', 'login-1', 'login-2', 'login-3']);
    }

    /*
    |--------------------------------------------------------------------------
    | addShowField() / removeShowField()
    |--------------------------------------------------------------------------
    */

    public function testAddShowFieldAppendsTheField(): void
    {
        $config = ['showFields' => ['name', 'email'], 'other' => 1];

        $this->assertSame(
            ['showFields' => ['name', 'email', 'fl_activationdatetime'], 'other' => 1],
            InstallHelper::addShowField($config, 'fl_activationdatetime')
        );
    }

    public function testAddShowFieldReturnsNullIfTheFieldIsAlreadyPresent(): void
    {
        $this->assertNull(InstallHelper::addShowField(['showFields' => ['fl_activationdatetime']], 'fl_activationdatetime'));
    }

    /**
     * Regression test: install()/uninstall() crashed with a TypeError if ProcessUser had no stored
     * "showFields" setting. Nothing may be saved in this case, because a list containing only the
     * new column would replace the default columns of the user list.
     */
    public function testShowFieldHelpersReturnNullIfShowFieldsIsMissing(): void
    {
        $this->assertNull(InstallHelper::addShowField([], 'fl_activationdatetime'));
        $this->assertNull(InstallHelper::addShowField(['showFields' => null], 'fl_activationdatetime'));
        $this->assertNull(InstallHelper::removeShowField([], 'fl_activationdatetime'));
    }

    public function testRemoveShowFieldRemovesTheFieldAndReindexes(): void
    {
        $config = ['showFields' => ['name', 'fl_activationdatetime', 'email']];

        $this->assertSame(['showFields' => ['name', 'email']], InstallHelper::removeShowField($config, 'fl_activationdatetime'));
    }

    public function testRemoveShowFieldReturnsNullIfTheFieldIsNotPresent(): void
    {
        $this->assertNull(InstallHelper::removeShowField(['showFields' => ['name']], 'fl_activationdatetime'));
    }

    public function testPageClassesFromFilesMapsTemplateNamesToClassNames(): void
    {
        $files = ['/site/modules/FrontendLoginRegister/pages/LoginPage.php', '/x/pages/RecoveryLogindataPage.php'];

        $this->assertSame(
            ['fl_loginpage' => 'LoginPage', 'fl_recoverylogindatapage' => 'RecoveryLogindataPage'],
            InstallHelper::pageClassesFromFiles($files, 'FrontendLoginRegisterPages')
        );
    }

    public function testPageClassesFromFilesSkipsTheBaseClassAndNonPhpFiles(): void
    {
        $files = [
            '/x/pages/FrontendLoginRegisterPages.php',
            '/x/pages/README.md',
            '/x/pages/LoginPage.php.bak',
            '/x/pages/.DS_Store',
            '/x/pages/Login-Page old.php',
            '/x/pages/LogoutPage.php',
        ];

        $this->assertSame(
            ['fl_logoutpage' => 'LogoutPage'],
            InstallHelper::pageClassesFromFiles($files, 'FrontendLoginRegisterPages')
        );
    }
}
