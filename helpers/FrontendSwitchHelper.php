<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Pure, wire()-free helper for the main switch of the frontend component
 * (module config field "input_frontend_enabled").
 *
 * See tests/Unit/FrontendSwitchHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: FrontendSwitchHelper.php
 */
class FrontendSwitchHelper
{
    /**
     * Name of the page meta value that marks a page as hidden by the switch
     * Only pages with this mark are made visible again when the component is switched on, so
     * pages which were already hidden before stay hidden.
     */
    public const HIDDEN_MARK = 'flr_hidden_by_frontend_switch';

    /**
     * Check if the frontend component is switched on
     * The component is on by default: a missing value (fe a config saved before the switch
     * existed) counts as on. Only an explicit 0 switches it off.
     * @param mixed $value - the stored value of input_frontend_enabled
     * @return bool
     */
    public static function isEnabled(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_bool($value)) {
            return $value;
        }
        return trim((string)$value) !== '0';
    }

    /**
     * Get the selector for all pages of the module (all templates of config/templatePages.php)
     * @param array $templateNames - fe ['fl_loginpage', 'fl_registerpage']
     * @return string - an empty string if no template name is given
     */
    public static function pagesSelector(array $templateNames): string
    {
        $names = array_values(array_filter(array_map('strval', $templateNames),
            static fn(string $name): bool => (bool)preg_match('/^[a-z0-9_]+$/i', $name)));
        if (!$names) {
            return '';
        }
        return 'template=' . implode('|', $names) . ', include=all';
    }
}
