<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

use PHPUnit\Framework\TestCase;

/*
 * Runs the JavaScript tests in tests/js with Node's own test runner (node --test), so they are
 * part of "composer test". They need no npm packages - only Node.js itself (version 18 or newer).
 * If Node.js is not installed, this test is skipped.
 */
final class JavaScriptTest extends TestCase
{
    public function testTheJavaScriptTestsPass(): void
    {
        $nullDevice = (PHP_OS_FAMILY === 'Windows') ? 'NUL' : '/dev/null';
        exec('node --version 2>' . $nullDevice, $versionOutput, $versionExitCode);
        if ($versionExitCode !== 0) {
            $this->markTestSkipped('Node.js is not installed, so the JavaScript tests in tests/js cannot run.');
        }

        $files = glob(__DIR__ . '/../js/*.test.js') ?: [];
        $this->assertNotEmpty($files, 'No JavaScript tests found in tests/js.');

        $command = 'node --test ' . implode(' ', array_map('escapeshellarg', $files)) . ' 2>&1';
        exec($command, $output, $exitCode);

        $this->assertSame(0, $exitCode, "JavaScript tests failed:\n" . implode("\n", $output));
    }
}
