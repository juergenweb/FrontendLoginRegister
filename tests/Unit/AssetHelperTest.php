<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

require_once __DIR__ . '/../../helpers/AssetHelper.php';

use FrontendLoginRegister\AssetHelper;
use PHPUnit\Framework\TestCase;

/*
 * Unit tests for FrontendLoginRegister\AssetHelper.
 */
final class AssetHelperTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flr-asset-test-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testInsertsBeforeTheLastClosingBodyTag(): void
    {
        $html = '<html><body><pre>&lt;/body&gt; and </body> in a code example</pre></body></html>';

        $this->assertSame(
            '<html><body><pre>&lt;/body&gt; and </body> in a code example</pre>[JS]</body></html>',
            AssetHelper::insertBeforeTag($html, '</body>', '[JS]', true)
        );
    }

    public function testInsertsBeforeTheFirstClosingHeadTag(): void
    {
        $html = '<html><head></head><body><textarea>Example: </head></textarea></body></html>';

        $this->assertSame(
            '<html><head>[CSS]</head><body><textarea>Example: </head></textarea></body></html>',
            AssetHelper::insertBeforeTag($html, '</head>', '[CSS]', false)
        );
    }

    public function testInsertIsCaseInsensitive(): void
    {
        $this->assertSame('<HEAD>[CSS]</HEAD>', AssetHelper::insertBeforeTag('<HEAD></HEAD>', '</head>', '[CSS]', false));
    }

    public function testMarkupWithoutTheClosingTagStaysUnchanged(): void
    {
        $this->assertSame('{"json":true}', AssetHelper::insertBeforeTag('{"json":true}', '</body>', '[JS]', true));
    }

    public function testNothingIsInsertedForAnEmptyString(): void
    {
        $this->assertSame('<body></body>', AssetHelper::insertBeforeTag('<body></body>', '</body>', '', true));
    }

    public function testTheMinifiedFileIsPreferred(): void
    {
        touch($this->dir . 'script.js');
        touch($this->dir . 'script.min.js');

        $this->assertSame('script.min.js', AssetHelper::preferredFile($this->dir, 'script', 'js'));
    }

    public function testTheSourceFileIsUsedWithoutMinifiedFile(): void
    {
        touch($this->dir . 'script.js');

        $this->assertSame('script.js', AssetHelper::preferredFile($this->dir, 'script', 'js'));
    }

    public function testTheVersionChangesOnlyWithTheFile(): void
    {
        $file = $this->dir . 'script.js';
        touch($file, 1700000000);
        clearstatcache();

        $first = AssetHelper::version($file, '2.0.1');
        $this->assertSame('2.0.1-1700000000', $first);
        // the same file gives the same version - so the browser can cache it
        $this->assertSame($first, AssetHelper::version($file, '2.0.1'));

        touch($file, 1700000100);
        clearstatcache();
        $this->assertSame('2.0.1-1700000100', AssetHelper::version($file, '2.0.1'));
    }

    public function testTheFallbackIsUsedForAMissingFile(): void
    {
        $this->assertSame('2.0.1', AssetHelper::version($this->dir . 'missing.js', '2.0.1'));
    }

    public function testInsertAfterOpeningTagInsertsAfterTheBodyTagWithAttributes(): void
    {
        $this->assertSame(
            '<html><body class="x"><p>notice</p><p>content</p></body></html>',
            AssetHelper::insertAfterOpeningTag('<html><body class="x"><p>content</p></body></html>', 'body', '<p>notice</p>')
        );
    }

    public function testInsertAfterOpeningTagUsesOnlyTheFirstTagAndIgnoresSimilarTags(): void
    {
        $this->assertSame(
            '<bodyguard></bodyguard><BODY>N<body></BODY>',
            AssetHelper::insertAfterOpeningTag('<bodyguard></bodyguard><BODY><body></BODY>', 'body', 'N')
        );
    }

    public function testInsertAfterOpeningTagKeepsTheMarkupWithoutTheTag(): void
    {
        $this->assertSame('<p>partial</p>', AssetHelper::insertAfterOpeningTag('<p>partial</p>', 'body', 'N'));
    }
}
