<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

use PHPUnit\Framework\TestCase;

/*
 * The frontend JavaScript exposes its functions only in the namespace object
 * window.FrontendLoginRegister. This test checks that every inline event handler set in the PHP
 * code (setAttribute('onchange'/'onclick', ...)) calls a function of this namespace, and that the
 * function really exists in the frontend script - otherwise the handler would fail silently in
 * the browser.
 */
final class InlineScriptHandlersTest extends TestCase
{
    private const MODULE_DIR = __DIR__ . '/../../';

    public function testInlineHandlersOnlyCallFunctionsOfTheNamespace(): void
    {
        $script = (string)file_get_contents(self::MODULE_DIR . 'assets/js/frontendloginregister-frontend.js');
        preg_match_all('/namespace\.(\w+)\s*=/', $script, $exported);
        $this->assertNotEmpty($exported[1], 'The frontend script exports no functions.');

        $handlers = 0;
        $files = array_merge(
            glob(self::MODULE_DIR . 'pages/*.php') ?: [],
            glob(self::MODULE_DIR . 'traits/*.php') ?: [],
            [self::MODULE_DIR . 'FrontendLoginRegister.module']
        );
        foreach ($files as $file) {
            $source = (string)file_get_contents($file);
            preg_match_all("/setAttribute\\('on\\w+',\\s*'([^']*)'/", $source, $matches);
            foreach ($matches[1] as $handler) {
                $handlers++;
                $this->assertMatchesRegularExpression(
                    '/^FrontendLoginRegister\.(\w+)\(/',
                    $handler,
                    basename($file) . ': the handler "' . $handler . '" does not use the FrontendLoginRegister namespace'
                );
                preg_match('/^FrontendLoginRegister\.(\w+)\(/', $handler, $function);
                $this->assertContains($function[1], $exported[1], basename($file) . ': unknown function ' . $function[1]);
            }
        }
        $this->assertGreaterThan(0, $handlers, 'No inline handlers found - the test pattern does not match anymore.');
    }
}
