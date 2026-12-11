<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

// Loaded directly instead of relying on Composer's classmap autoloading for it -
// see the note in the project chat about why (Composer on this particular Windows
// setup wasn't picking helpers/ up via the "classmap" autoload key).
require_once __DIR__ . '/../../helpers/TextHelper.php';

use FrontendLoginRegister\TextHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*
 * Unit tests for FrontendLoginRegister\TextHelper.
 * These need no ProcessWire bootstrap at all - TextHelper is pure PHP.
 */
final class TextHelperTest extends TestCase
{
    #[DataProvider('umlautProvider')]
    public function testConvertUmlautsReplacesGermanCharacters(?string $input, string $expected): void
    {
        $this->assertSame($expected, TextHelper::convertUmlauts($input));
    }

    public static function umlautProvider(): array
    {
        return [
            'null input becomes empty string' => [null, ''],
            'empty string stays empty' => ['', ''],
            'lowercase a-umlaut' => ['ä', 'ae'],
            'lowercase o-umlaut' => ['ö', 'oe'],
            'lowercase u-umlaut' => ['ü', 'ue'],
            'sharp s (eszett)' => ['ß', 'ss'],
            'mixed word, all-lowercase umlauts' => ['Straße', 'strasse'],
            'plain ascii is left untouched (besides lowercasing)' => ['Hello World', 'hello world'],
            // convertUmlauts() uses mb_strtolower() (not strtolower()) specifically so that
            // uppercase umlauts are lowercased correctly before the str_replace() calls run.
            // An earlier version used plain strtolower(), which is byte-based and leaves
            // multi-byte UTF-8 characters like 'Ä'/'Ö'/'Ü' untouched; those then fell through
            // to iconv()'s transliteration instead, which is NOT consistent across platforms/
            // iconv libraries (eg. "Ä" became "A" on Linux but "A (a literal quote + A) on
            // Windows in testing here) - these two cases guard against that regressing.
            'uppercase umlaut is normalized the same way as lowercase' => ['Ä', 'ae'],
            'uppercase umlaut inside a longer string' => ['Grüße für Öl-Prüfung', 'gruesse fuer oel-pruefung'],
        ];
    }

    #[DataProvider('newLineProvider')]
    public function testNewLineToArraySplitsAndTrimsLines(?string $input, array $expected): void
    {
        $this->assertSame($expected, TextHelper::newLineToArray($input));
    }

    public static function newLineProvider(): array
    {
        return [
            'null input yields a single empty entry' => [null, ['']],
            'single line, no trailing newline' => ['foo', ['foo']],
            'two lines' => ["foo\nbar", ['foo', 'bar']],
            'surrounding whitespace on each line is trimmed' => ["  foo  \n  bar  ", ['foo', 'bar']],
            'blank lines are preserved as empty strings' => ["foo\n\nbar", ['foo', '', 'bar']],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | hostWithoutPort() / defaultSenderEmail() - GitHub issue #1
    |--------------------------------------------------------------------------
    */

    public static function hostProvider(): array
    {
        return [
            'host with port' => ['example.com:8443', 'example.com'],
            'host without port' => ['example.com', 'example.com'],
            'subdomain with default https port' => ['example.ddev.site:443', 'example.ddev.site'],
            'IPv6 host with port' => ['[::1]:8080', '[::1]'],
            'localhost' => ['localhost', 'localhost'],
            'localhost with port' => ['localhost:8080', 'localhost'],
            'empty host' => ['', ''],
        ];
    }

    #[DataProvider('hostProvider')]
    public function testHostWithoutPortRemovesAPossiblePort(string $httpHost, string $expected): void
    {
        $this->assertSame($expected, TextHelper::hostWithoutPort($httpHost));
    }

    /**
     * Regression test for GitHub issue #1: a port in $config->httpHost led to an invalid
     * sender address like "noreply@example.com:8443".
     */
    #[DataProvider('hostProvider')]
    public function testDefaultSenderEmailNeverContainsAPort(string $httpHost, string $expectedHost): void
    {
        $this->assertSame('noreply@' . $expectedHost, TextHelper::defaultSenderEmail($httpHost));
    }

    public static function internalUrlProvider(): array
    {
        return [
            'root-relative path' => ['/profile/', 'example.com', true],
            'root-relative path with query' => ['/profile/?a=1', 'example.com', true],
            'absolute url of the site' => ['https://example.com/profile/', 'example.com', true],
            'absolute url, host in upper case' => ['https://EXAMPLE.com/', 'example.com', true],
            'absolute url with the port of the site' => ['https://example.com:8443/', 'example.com:8443', true],
            'absolute url with another port' => ['https://example.com:8443/', 'example.com', false],
            'other host' => ['https://evil.com/', 'example.com', false],
            'subdomain trick' => ['https://example.com.evil.com/', 'example.com', false],
            'userinfo trick' => ['https://example.com@evil.com/', 'example.com', false],
            'userinfo on the own host' => ['https://user@example.com/', 'example.com', false],
            'protocol-relative' => ['//evil.com/', 'example.com', false],
            'backslash trick' => ['/\\evil.com/', 'example.com', false],
            'javascript scheme' => ['javascript:alert(1)', 'example.com', false],
            'relative path without slash' => ['profile/', 'example.com', false],
            'trailing line break' => ["/profile/\n", 'example.com', false],
            'tab inside the url' => ["/\t/evil.com/", 'example.com', false],
            'empty' => ['', 'example.com', false],
        ];
    }

    #[DataProvider('internalUrlProvider')]
    public function testIsInternalUrl(string $url, string $httpHost, bool $expected): void
    {
        $this->assertSame($expected, TextHelper::isInternalUrl($url, $httpHost));
    }

    public function testHashCodeReturnsTheSha256HashOfTheCode(): void
    {
        $this->assertSame(hash('sha256', 'abc123'), TextHelper::hashCode('abc123'));
        $this->assertNotSame('abc123', TextHelper::hashCode('abc123'));
    }

    public function testHashCodeIgnoresSurroundingWhitespace(): void
    {
        $this->assertSame(TextHelper::hashCode('abc123'), TextHelper::hashCode(" abc123\n"));
    }

    public function testHashCodeOfAnEmptyCodeIsEmpty(): void
    {
        // an empty code must never match the empty field of users without a code
        $this->assertSame('', TextHelper::hashCode(''));
        $this->assertSame('', TextHelper::hashCode('   '));
    }
}
