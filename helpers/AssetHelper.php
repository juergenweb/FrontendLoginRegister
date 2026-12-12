<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Small collection of pure, wire()-free helper functions for adding the JavaScript and CSS files
 * of the module to the frontend pages.
 *
 * These are deliberately kept free of any ProcessWire dependency so they can be unit-tested in
 * isolation - see tests/Unit/AssetHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: AssetHelper.php
 */
class AssetHelper
{
    /**
     * Insert a string in front of a closing tag (fe "</body>")
     * The same text could also be part of the page content (fe inside a code example or a
     * textarea), and the asset must not be inserted there. The page content is inside the body,
     * so use the first occurrence for "</head>" (the real one comes before the content) and the
     * last occurrence for "</body>" (the real one comes after the content).
     * @param string $html - the markup of the page
     * @param string $closingTag - fe "</body>" (case-insensitive)
     * @param string $insert - the markup to insert
     * @param bool $last - true: before the last occurrence, false: before the first occurrence
     * @return string - the unchanged markup if the closing tag is not present
     */
    public static function insertBeforeTag(string $html, string $closingTag, string $insert, bool $last): string
    {
        if ($insert === '') {
            return $html;
        }
        $position = $last ? strripos($html, $closingTag) : stripos($html, $closingTag);
        if ($position === false) {
            return $html;
        }
        return substr($html, 0, $position) . $insert . substr($html, $position);
    }

    /**
     * Insert a string right after the first opening tag (fe "<body class=...>")
     * @param string $html - the markup of the page
     * @param string $tagName - fe "body" (case-insensitive)
     * @param string $insert - the markup to insert
     * @return string - the unchanged markup if the tag is not present
     */
    public static function insertAfterOpeningTag(string $html, string $tagName, string $insert): string
    {
        if ($insert === '' || !preg_match('/<' . preg_quote($tagName, '/') . '(\s[^>]*)?>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $position = $match[0][1] + strlen($match[0][0]);
        return substr($html, 0, $position) . $insert . substr($html, $position);
    }

    /**
     * Choose the file to load: the minified version if it exists, otherwise the source file
     * @param string $dir - the directory of the files (with trailing slash)
     * @param string $baseName - the file name without ".js"/".min.js", fe "frontendloginregister-frontend"
     * @param string $extension - fe "js"
     * @return string - the file name, fe "frontendloginregister-frontend.min.js"
     */
    public static function preferredFile(string $dir, string $baseName, string $extension): string
    {
        $minified = $baseName . '.min.' . $extension;
        return is_file($dir . $minified) ? $minified : $baseName . '.' . $extension;
    }

    /**
     * Get a version string for the cache busting query string of an asset
     * The modification time of the file is used, so the browser caches the file until it has
     * been changed. Before, the current time was used, so the file was never cached at all.
     * @param string $path - the path of the file
     * @param string $fallback - used if the file does not exist, fe the module version
     * @return string
     */
    public static function version(string $path, string $fallback): string
    {
        $mtime = is_file($path) ? filemtime($path) : false;
        return ($mtime === false) ? $fallback : $fallback . '-' . $mtime;
    }
}
