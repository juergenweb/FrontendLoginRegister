<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

use DOMDocument;
use DOMNode;
use WeakMap;

/*
 * Small collection of pure, wire()-free helper functions for working with HTML fragments
 * via DOMDocument.
 *
 * DOMDocument::loadHTML() treats its input as ISO-8859-1 unless the markup declares a charset,
 * so UTF-8 characters (fe German umlauts) get mangled, and DOMDocument::saveHTML() without a node
 * returns a complete document (doctype, html and body tags) instead of the fragment that was
 * loaded. The methods below take care of both problems.
 *
 * Besides, the HTML4 parser of libxml damages inline scripts (fe a string "</div>" inside a script
 * is removed). So script blocks are replaced by placeholder comments before parsing and are put
 * back unchanged by fragmentToHtml().
 *
 * These are deliberately kept free of any ProcessWire dependency so they can be unit-tested in
 * isolation - see tests/Unit/DomHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: DomHelper.php
 */
class DomHelper
{
    /**
     * The original script blocks of the documents created by loadFragment(), by placeholder
     * @var WeakMap<DOMDocument, array<string, string>>|null
     */
    private static ?WeakMap $scripts = null;

    /**
     * Load an HTML fragment (UTF-8) into a new DOMDocument
     * The fragment ends up as the content of the body element of the document.
     * Script blocks are replaced by placeholder comments (see fragmentToHtml()).
     * Parser warnings (fe for HTML5 tags unknown to libxml) are suppressed.
     * @param string $html - the HTML fragment
     * @return DOMDocument
     */
    public static function loadFragment(string $html): DOMDocument
    {
        $token = bin2hex(random_bytes(8));
        $scripts = [];
        $html = (string)preg_replace_callback(
            '#<script\b[^>]*>.*?</script\s*>#is',
            static function (array $match) use ($token, &$scripts): string {
                $placeholder = 'flr-script-' . $token . '-' . count($scripts);
                $scripts[$placeholder] = $match[0];
                return '<!--' . $placeholder . '-->';
            },
            $html
        );

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<!DOCTYPE html><html><head>'
            . '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
            . '</head><body>' . $html . '</body></html>'
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        self::scriptStore()[$dom] = $scripts;
        return $dom;
    }

    /**
     * The store of the original script blocks
     * @return WeakMap
     */
    private static function scriptStore(): WeakMap
    {
        if (self::$scripts === null) {
            self::$scripts = new WeakMap();
        }
        return self::$scripts;
    }

    /**
     * Put the original script blocks of a document back into its HTML
     * @param DOMDocument $dom
     * @param string $html
     * @return string
     */
    private static function restoreScripts(DOMDocument $dom, string $html): string
    {
        $store = self::scriptStore();
        $scripts = $store[$dom] ?? [];
        foreach ($scripts as $placeholder => $script) {
            $html = str_replace('<!--' . $placeholder . '-->', $script, $html);
        }
        return $html;
    }

    /**
     * Insert the given markup after every select element of an HTML fragment: a wrapper div
     * (containing the markup) directly after the select, followed by a notes paragraph
     * Used to add the "import the mail texts too" checkbox to the language import form.
     * @param string $html - the HTML fragment
     * @param callable $markupForSelect - function (string $selectName): string returning the markup to insert
     * @param string $notes - plain text (not HTML) of the notes paragraph below the markup
     * @return string
     */
    public static function insertAfterSelects(string $html, callable $markupForSelect, string $notes): string
    {
        $dom = self::loadFragment($html);

        // collect first - the node list is live and changes while inserting
        $selects = [];
        foreach ($dom->getElementsByTagName('select') as $select) {
            $selects[] = $select;
        }

        foreach ($selects as $select) {
            $wrapper = $dom->createElement('div');
            $wrapper->setAttribute('style', 'margin-top: 15px');
            $markupDiv = $dom->createElement('div');
            self::appendHtml($markupDiv, (string)$markupForSelect((string)$select->getAttribute('name')));
            $wrapper->appendChild($markupDiv);
            self::insertAfter($wrapper, $select);

            // add the text as text node - as value of createElement() an "&" would be read as entity
            $notesParagraph = $dom->createElement('p');
            $notesParagraph->setAttribute('class', 'notes');
            $notesParagraph->appendChild($dom->createTextNode($notes));
            self::insertAfter($notesParagraph, $wrapper);
        }

        return self::fragmentToHtml($dom);
    }

    /**
     * Insert a node directly after another node
     * @param DOMNode $node
     * @param DOMNode $reference
     * @return void
     */
    private static function insertAfter(DOMNode $node, DOMNode $reference): void
    {
        if ($reference->nextSibling === null) {
            $reference->parentNode->appendChild($node);
        } else {
            $reference->parentNode->insertBefore($node, $reference->nextSibling);
        }
    }

    /**
     * Return the content of the body element of a document created by loadFragment() as HTML
     * string - without doctype, html, head and body tags
     * @param DOMDocument $dom
     * @return string
     */
    public static function fragmentToHtml(DOMDocument $dom): string
    {
        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) {
            return '';
        }
        $html = '';
        foreach ($body->childNodes as $node) {
            $html .= $dom->saveHTML($node);
        }
        return self::restoreScripts($dom, $html);
    }

    /**
     * Parse an HTML fragment (UTF-8) and append all of its top level nodes to the given parent node
     * @param DOMNode $parent
     * @param string $source - the HTML fragment
     * @return void
     */
    public static function appendHtml(DOMNode $parent, string $source): void
    {
        $tmpDoc = self::loadFragment($source);
        $body = $tmpDoc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return;
        }
        $ownerDocument = $parent instanceof DOMDocument ? $parent : $parent->ownerDocument;
        foreach ($body->childNodes as $node) {
            $parent->appendChild($ownerDocument->importNode($node, true));
        }
        // the imported placeholders of script blocks belong to the target document now
        $store = self::scriptStore();
        $store[$ownerDocument] = array_merge($store[$ownerDocument] ?? [], $store[$tmpDoc] ?? []);
    }
}
