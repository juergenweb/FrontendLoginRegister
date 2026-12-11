<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*
 * On a real ProcessWire site there is no Composer autoloader: the classes of the module are only
 * found through the folders the module constructor registers with the PW class loader
 * (addNamespace()). The test suite always has the Composer autoloader, so it cannot notice a class
 * that is used before its folder has been registered - this test checks it on the source instead:
 * - the constructor registers all class folders before it uses any class or includes a config file
 * - every class file is named like its class and declares the namespace FrontendLoginRegister,
 *   because the PW class loader maps FrontendLoginRegister\Foo to <folder>/Foo.php
 */
final class ModuleClassLoadingTest extends TestCase
{
    private const MODULE_DIR = __DIR__ . '/../../';

    private const CLASS_FOLDERS = ['pages', 'traits', 'helpers'];

    public function testTheConstructorRegistersTheClassFoldersBeforeUsingAnyClass(): void
    {
        $body = $this->constructorBody();

        $lastRegistration = 0;
        foreach (self::CLASS_FOLDERS as $folder) {
            $position = strpos($body, "addNamespace(\$this->className(), __DIR__ . '/" . $folder . "')");
            $this->assertNotFalse($position, 'The folder ' . $folder . ' is not registered in the constructor.');
            $lastRegistration = max($lastRegistration, $position);
        }

        // nothing before the registration may include a file or use a class of the module
        $beforeRegistration = substr($body, 0, $lastRegistration);
        $this->assertDoesNotMatchRegularExpression('/\binclude(_once)?\s*\(|\brequire(_once)?\s*\(/', $beforeRegistration);
        $this->assertDoesNotMatchRegularExpression('/\b[A-Z]\w*(Helper|Page|Pages)::/', $beforeRegistration);
        $this->assertDoesNotMatchRegularExpression('/->getAllClasses\(/', $beforeRegistration);
    }

    public function testTheConfigFilesAreIncludedAfterTheRegistration(): void
    {
        $body = $this->constructorBody();
        $registration = strpos($body, "__DIR__ . '/helpers'");

        foreach (['config/userFields.php', 'config/templatePages.php'] as $file) {
            $include = strpos($body, "include('" . $file . "')");
            $this->assertNotFalse($include, $file . ' is not included in the constructor.');
            $this->assertGreaterThan($registration, $include, $file . ' is included before the class folders are registered.');
        }
    }

    public static function classFileProvider(): array
    {
        $files = [];
        foreach (self::CLASS_FOLDERS as $folder) {
            foreach (glob(self::MODULE_DIR . $folder . '/*.php') as $file) {
                $files[$folder . '/' . basename($file)] = [$file];
            }
        }
        return $files;
    }

    #[DataProvider('classFileProvider')]
    public function testTheClassFileCanBeFoundByThePwClassLoader(string $file): void
    {
        $source = (string)file_get_contents($file);

        $this->assertMatchesRegularExpression('/^namespace FrontendLoginRegister;/m', $source);
        $name = basename($file, '.php');
        $this->assertMatchesRegularExpression('/^\s*(abstract\s+|final\s+)?(class|trait|interface)\s+' . preg_quote($name, '/') . '\b/m', $source,
            'The file ' . basename($file) . ' does not declare a class, trait or interface named ' . $name . '.');
    }

    /**
     * Get the body of the constructor of the module class
     * @return string
     */
    private function constructorBody(): string
    {
        $source = (string)file_get_contents(self::MODULE_DIR . 'FrontendLoginRegister.module');
        $start = strpos($source, 'public function __construct()');
        $this->assertNotFalse($start);
        $end = strpos($source, "\n    }\n", $start);
        $this->assertNotFalse($end);
        return substr($source, $start, $end - $start);
    }
}
