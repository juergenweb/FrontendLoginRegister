<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

// Loaded directly instead of relying on Composer's classmap autoloading - same as the other
// helper tests in this directory.
require_once __DIR__ . '/../../helpers/ModuleConfigHelper.php';

use FrontendLoginRegister\ModuleConfigHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*
 * Unit tests for FrontendLoginRegister\ModuleConfigHelper.
 * These need no ProcessWire bootstrap at all - ModuleConfigHelper is pure PHP.
 */
final class ModuleConfigHelperTest extends TestCase
{
    /*
    |--------------------------------------------------------------------------
    | richTextInputfieldName()
    |--------------------------------------------------------------------------
    */

    public static function installedEditorsProvider(): array
    {
        return [
            'CKEditor and TinyMCE installed' => [['InputfieldCKEditor', 'InputfieldTinyMCE'], 'InputfieldCKEditor'],
            'only CKEditor installed' => [['InputfieldCKEditor'], 'InputfieldCKEditor'],
            // regression test: newer ProcessWire versions ship without InputfieldCKEditor
            'only TinyMCE installed' => [['InputfieldTinyMCE'], 'InputfieldTinyMCE'],
            'no rich text editor installed' => [[], 'InputfieldTextarea'],
        ];
    }

    #[DataProvider('installedEditorsProvider')]
    public function testRichTextInputfieldNameTakesTheFirstInstalledEditor(array $installed, string $expected): void
    {
        $isInstalled = fn(string $name): bool => in_array($name, $installed, true);

        $this->assertSame($expected, ModuleConfigHelper::richTextInputfieldName($isInstalled));
    }

    /*
    |--------------------------------------------------------------------------
    | selectedValues()
    |--------------------------------------------------------------------------
    */

    public static function selectedValuesProvider(): array
    {
        return [
            // regression test: an AsmSelect without any selection is missing in POST (null),
            // which crashed the module config with a TypeError
            'nothing selected (null)' => [null, []],
            'empty string' => ['', []],
            'empty array' => [[], []],
            'array of ids' => [['3', '92'], ['3', '92']],
            'array with string keys' => [['a' => '3', 'b' => '92'], ['3', '92']],
            'single value' => ['92', ['92']],
        ];
    }

    #[DataProvider('selectedValuesProvider')]
    public function testSelectedValuesAlwaysReturnsAList(mixed $value, array $expected): void
    {
        $this->assertSame($expected, ModuleConfigHelper::selectedValues($value));
    }
}
