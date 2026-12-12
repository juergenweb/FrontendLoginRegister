<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Pure, wire()-free helper for loading the default email texts from the language files inside
 * the mailtexts/ folder (fe mailtexts/de.php).
 *
 * Each language file defines one variable per email text (fe $input_activationtext). The file is
 * included in its own, isolated scope, so the variables of one language file can never leak into
 * the texts of another language - which happened when several language files were included one
 * after another inside the same method.
 *
 * See tests/Unit/MailTextHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: MailTextHelper.php
 */
class MailTextHelper
{
    /**
     * Load the email texts from a language file
     * @param string $file - the path to the language file
     * @param array $names - the names of the variables to read (fe ['input_activationtext', ...])
     * @return array - variable name => text, only for variables which are defined in the file as string
     */
    public static function loadFromFile(string $file, array $names): array
    {
        if (!is_file($file)) {
            return [];
        }
        // include the file inside a static closure, so it gets a fresh, empty scope without $this
        $variables = (static function (string $__flrMailTextFile): array {
            include $__flrMailTextFile;
            return get_defined_vars();
        })($file);

        $texts = [];
        foreach ($names as $name) {
            if (isset($variables[$name]) && is_string($variables[$name])) {
                $texts[$name] = $variables[$name];
            }
        }
        return $texts;
    }

    /**
     * Get the markup for a code inside an email text (fe the TFA code for [[TFACODE]])
     * The code is wrapped in an inline element: the default texts put the placeholder inside a
     * paragraph (<p><b>[[TFACODE]]</b></p>), and a block element like <div> is not allowed there -
     * the mail client closes the paragraph before it, so the space after the code got lost.
     * @param string $code
     * @return string
     */
    public static function codeMarkup(string $code): string
    {
        return '<span id="tfacode">' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</span>';
    }
}
