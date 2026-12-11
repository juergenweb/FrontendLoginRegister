<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Small collection of pure, wire()-free text helper functions.
 *
 * These are deliberately kept free of any ProcessWire dependency (no wire(), no
 * $this->, no ProcessWire classes) so they can be unit-tested in isolation without
 * a bootstrapped ProcessWire instance - see tests/Unit/TextHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: TextHelper.php
 */
class TextHelper
{
    /**
     * Make better page paths by beautifying the slug by replacing non-allowed characters
     * @param string|null $text
     * @return string
     */
    public static function convertUmlauts(?string $text): string
    {
        if (is_null($text)) {
            return '';
        }
        // convert all to lowercase first
        // Use mb_strtolower() (not strtolower()) so that multi-byte UTF-8 characters
        // like the uppercase umlauts Ä/Ö/Ü are lowercased too. Plain strtolower() only
        // understands single-byte ASCII, so an uppercase umlaut would slip past it
        // unchanged and then past the str_replace() calls below (which only match the
        // lowercase forms), leaving it to be transliterated by iconv() instead - and
        // that transliteration is NOT consistent across platforms/iconv libraries (eg.
        // "Ä" becomes "A" on one system and "A (a literal quote plus A) on another),
        // which made this method produce different slugs depending on the server it
        // runs on. Lowercasing properly first makes the result deterministic everywhere.
        $text = mb_strtolower($text);

        // Replace German umlauts first
        $text = str_replace("ä", "ae", $text);
        $text = str_replace("ü", "ue", $text);
        $text = str_replace("ö", "oe", $text);
        $text = str_replace("ß", "ss", $text);

        // Replace all others and output it
        return iconv("utf-8", "ASCII//TRANSLIT", $text);
    }

    /**
     * Convert the values of a text box to an array
     * Each value has to be written on a new line
     * @param string|null $textarea - the value of the textarea field
     * @return array
     */
    public static function newLineToArray(?string $textarea = null): array
    {
        // remove extra spaces from each array value
        return array_map('trim', explode("\n", (string)$textarea));
    }

    /**
     * Remove a possible port from an HTTP host
     * $config->httpHost contains the port (eg. "example.com:8443") if the matching entry in
     * $config->httpHosts contains one.
     * @param string $httpHost - the HTTP host, usually $config->httpHost
     * @return string - the host without port, eg. "example.com"
     */
    public static function hostWithoutPort(string $httpHost): string
    {
        // parse_url() with a leading "//" treats the value as host[:port] and returns the host only
        // (also works for IPv6 hosts like "[::1]:8080")
        $host = parse_url('//' . $httpHost, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return $httpHost;
        }
        return $host;
    }

    /**
     * Create the default "noreply@..." sender address from the given HTTP host
     * A port is not allowed in the domain part of an email address, so it is removed first -
     * otherwise an invalid sender address like "noreply@example.com:8443" would be created.
     * @param string $httpHost - the HTTP host, usually $config->httpHost
     * @return string - eg. "noreply@example.com"
     */
    public static function defaultSenderEmail(string $httpHost): string
    {
        return 'noreply@' . self::hostWithoutPort($httpHost);
    }

    /**
     * Check if a URL points to the own site, so it can be used as a redirect target without
     * creating an open redirect
     * Allowed are root-relative paths ("/profile/") and absolute http(s) URLs with exactly the
     * host of the site (including the port, if the site uses one). Protocol-relative URLs
     * ("//evil.com"), backslashes, control characters and other schemes are rejected.
     * @param string $url
     * @param string $httpHost - the host of the site ($config->httpHost)
     * @return bool
     */
    public static function isInternalUrl(string $url, string $httpHost): bool
    {
        // control characters and backslashes are rejected before trimming (browsers ignore
        // some of them, fe "/\\evil.com" or a line break, and would leave the site)
        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $url)) {
            return false;
        }
        $url = trim($url);
        if ($url === '') {
            return false;
        }
        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
        return $host === strtolower(trim($httpHost));
    }

    /**
     * Hash a code which is sent by mail (fe the recovery code), so only the hash is stored in the
     * database - a leaked database (backup, SQL injection) does not reveal working links
     * @param string $code
     * @return string - empty if the code is empty
     */
    public static function hashCode(string $code): string
    {
        $code = trim($code);
        return ($code === '') ? '' : hash('sha256', $code);
    }
}
