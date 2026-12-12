<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

use FrontendLoginRegister\FrontendSwitchHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../helpers/FrontendSwitchHelper.php';

/*
 * Unit tests for FrontendLoginRegister\FrontendSwitchHelper (main switch of the frontend component).
 */
final class FrontendSwitchHelperTest extends TestCase
{
    public static function valueProvider(): array
    {
        return [
            'missing value (old config)' => [null, true],
            'switched on (int)' => [1, true],
            'switched on (string)' => ['1', true],
            'switched off (int)' => [0, false],
            'switched off (string)' => ['0', false],
            'switched off (bool)' => [false, false],
            'switched on (bool)' => [true, true],
        ];
    }

    #[DataProvider('valueProvider')]
    public function testIsEnabled(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, FrontendSwitchHelper::isEnabled($value));
    }

    public function testPagesSelectorContainsAllTemplatesAndHiddenPages(): void
    {
        $this->assertSame(
            'template=fl_loginpage|fl_registerpage, include=all',
            FrontendSwitchHelper::pagesSelector(['fl_loginpage', 'fl_registerpage'])
        );
    }

    public function testPagesSelectorIgnoresInvalidTemplateNames(): void
    {
        $this->assertSame(
            'template=fl_loginpage, include=all',
            FrontendSwitchHelper::pagesSelector(['fl_loginpage', 'x, include=all', ''])
        );
    }

    public function testPagesSelectorIsEmptyWithoutTemplates(): void
    {
        $this->assertSame('', FrontendSwitchHelper::pagesSelector([]));
    }
}
