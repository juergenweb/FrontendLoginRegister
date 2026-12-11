<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

use DOMDocument;
use DOMNode;

/*
 * Small collection of pure, wire()-free helper functions for working with HTML fragments
 * via DOMDocument.
 *
 * DOMDocument::loadHTML() treats its input as ISO-8859-1 unless the markup declares a charset,
 * so UTF-8 characters (fe German umlauts) get mangled, and DOMDocument::saveHTML() without a node
 * returns a complete document (doctype, html and body tags) instead of the fragment that was
 * loaded. The methods below take care of both problems.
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
     * Load an HTML fragment (UTF-8) into a new DOMDocument
     * The fragment ends up as the content of the body element of the document.
     * Parser warnings (fe for HTML5 tags unknown to libxml) are suppressed.
     * @param string $html - the HTML fragment
     * @return DOMDocument
     */
    public static function loadFragment(string $html): DOMDocument
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<!DOCTYPE html><html><head>'
            . '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
            . '</head><body>' . $html . '</body></html>'
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $dom;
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
        return $html;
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
    }
}
