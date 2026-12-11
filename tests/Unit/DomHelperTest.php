<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

// Loaded directly instead of relying on Composer's classmap autoloading - same as the other
// helper tests in this directory.
require_once __DIR__ . '/../../helpers/DomHelper.php';

use DOMDocument;
use FrontendLoginRegister\DomHelper;
use PHPUnit\Framework\TestCase;

/*
 * Unit tests for FrontendLoginRegister\DomHelper.
 * These need no ProcessWire bootstrap at all - DomHelper is pure PHP.
 */
final class DomHelperTest extends TestCase
{
    /**
     * Regression test: DOMDocument::loadHTML() without a charset treats the input as ISO-8859-1,
     * which mangled umlauts on the translation import page of the module.
     */
    public function testLoadFragmentAndFragmentToHtmlKeepUtf8CharactersUnchanged(): void
    {
        $html = '<div><label>Übersetzung für Österreich – Größe</label><p>äöüß €</p></div>';

        $this->assertSame($html, DomHelper::fragmentToHtml(DomHelper::loadFragment($html)));
    }

    /**
     * Regression test: DOMDocument::saveHTML() without a node returned a complete document, so a
     * doctype plus html and body tags ended up in the middle of the admin page.
     */
    public function testFragmentToHtmlReturnsNoDoctypeHtmlHeadOrBodyTags(): void
    {
        $result = DomHelper::fragmentToHtml(DomHelper::loadFragment('<p>Text</p><span>More</span>'));

        $this->assertSame('<p>Text</p><span>More</span>', $result);
        $this->assertStringNotContainsStringIgnoringCase('<!DOCTYPE', $result);
        $this->assertStringNotContainsStringIgnoringCase('<html', $result);
        $this->assertStringNotContainsStringIgnoringCase('<body', $result);
        $this->assertStringNotContainsStringIgnoringCase('<meta', $result);
    }

    public function testLoadFragmentDoesNotEmitWarningsForHtml5Tags(): void
    {
        // PHPUnit turns PHP warnings into test failures, so this would fail without suppression
        $result = DomHelper::fragmentToHtml(DomHelper::loadFragment('<section><nav>Menu</nav></section>'));

        $this->assertSame('<section><nav>Menu</nav></section>', $result);
    }

    public function testLoadFragmentRestoresThePreviousLibxmlErrorSetting(): void
    {
        $previous = libxml_use_internal_errors(false);
        try {
            DomHelper::loadFragment('<section>x</section>');
            $this->assertFalse(libxml_use_internal_errors());
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    public function testFragmentToHtmlOfAnEmptyFragmentIsAnEmptyString(): void
    {
        $this->assertSame('', DomHelper::fragmentToHtml(DomHelper::loadFragment('')));
    }

    public function testAppendHtmlImportsEachTopLevelNodeWithUtf8Characters(): void
    {
        $doc = new DOMDocument();
        $parent = $doc->createElement('div');
        $doc->appendChild($parent);

        DomHelper::appendHtml($parent, '<p>Grüße</p><span>Übernehmen</span>');

        $this->assertSame(2, $parent->childNodes->length);
        $this->assertSame('p', $parent->childNodes->item(0)->nodeName);
        $this->assertSame('Grüße', $parent->childNodes->item(0)->textContent);
        $this->assertSame('span', $parent->childNodes->item(1)->nodeName);
        $this->assertSame('Übernehmen', $parent->childNodes->item(1)->textContent);
    }

    public function testAppendHtmlWorksWithNodesOfAFragmentDocument(): void
    {
        $dom = DomHelper::loadFragment('<div id="target"></div>');
        $target = $dom->getElementById('target');

        DomHelper::appendHtml($target, '<input type="checkbox" name="mail_language_de"><label>Mails übernehmen</label>');

        $this->assertSame(
            '<div id="target"><input type="checkbox" name="mail_language_de"><label>Mails übernehmen</label></div>',
            DomHelper::fragmentToHtml($dom)
        );
    }

    /**
     * Regression test: the HTML4 parser of libxml removed "</div>" inside the script
     */
    public function testInlineScriptsAreKeptUnchanged(): void
    {
        $html = '<div id="a">x</div><script type="text/javascript">if (a < b) { x = "</div>"; }</script><p>y</p>';

        $this->assertSame($html, DomHelper::fragmentToHtml(DomHelper::loadFragment($html)));
    }

    public function testSeveralScriptsAreKeptInTheirOrder(): void
    {
        $html = '<script>var a = "<p>";</script><p>x</p><SCRIPT src="b.js"></SCRIPT>';

        $this->assertSame($html, DomHelper::fragmentToHtml(DomHelper::loadFragment($html)));
    }

    public function testScriptsAppendedWithAppendHtmlAreKept(): void
    {
        $dom = DomHelper::loadFragment('<div id="target"></div>');
        DomHelper::appendHtml($dom->getElementById('target'), '<script>x = "</span>";</script>');

        $this->assertSame('<div id="target"><script>x = "</span>";</script></div>', DomHelper::fragmentToHtml($dom));
    }

    public function testInsertAfterSelectsPutsTheNotesBelowTheMarkup(): void
    {
        $html = '<form><select name="language"><option>de</option></select></form>';

        $result = DomHelper::insertAfterSelects(
            $html,
            fn (string $name): string => '<input type="checkbox" name="mail_' . $name . '">',
            'Notes'
        );

        $this->assertSame(
            '<form><select name="language"><option>de</option></select>'
            . '<div style="margin-top: 15px"><div><input type="checkbox" name="mail_language"></div></div>'
            . '<p class="notes">Notes</p></form>',
            $result
        );
    }

    public function testInsertAfterSelectsHandlesEverySelect(): void
    {
        $html = '<select name="a"></select><span>x</span><select name="b"></select>';

        $result = DomHelper::insertAfterSelects($html, fn (string $name): string => '<i>' . $name . '</i>', 'N');

        $this->assertSame(
            '<select name="a"></select><div style="margin-top: 15px"><div><i>a</i></div></div><p class="notes">N</p>'
            . '<span>x</span>'
            . '<select name="b"></select><div style="margin-top: 15px"><div><i>b</i></div></div><p class="notes">N</p>',
            $result
        );
    }

    /**
     * Regression test: as value of createElement() an "&" was read as entity and cut the text
     */
    public function testInsertAfterSelectsKeepsAnAmpersandInTheNotes(): void
    {
        $result = DomHelper::insertAfterSelects('<select name="a"></select>', fn (string $name): string => '', 'Texts & mails <b>');

        $this->assertStringContainsString('<p class="notes">Texts &amp; mails &lt;b&gt;</p>', $result);
    }

    public function testInsertAfterSelectsKeepsUmlautsAndScripts(): void
    {
        $html = '<label>Größe</label><select name="a"></select><script>x = "</div>";</script>';

        $result = DomHelper::insertAfterSelects($html, fn (string $name): string => '<span>Übernehmen</span>', 'Hinweis ä');

        $this->assertStringContainsString('<label>Größe</label>', $result);
        $this->assertStringContainsString('<span>Übernehmen</span>', $result);
        $this->assertStringContainsString('<p class="notes">Hinweis ä</p>', $result);
        $this->assertStringEndsWith('<script>x = "</div>";</script>', $result);
    }
}
