<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Small collection of pure, wire()-free helper functions for the module configuration page.
 *
 * These are deliberately kept free of any ProcessWire dependency so they can be unit-tested in
 * isolation - see tests/Unit/ModuleConfigHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: ModuleConfigHelper.php
 */
class ModuleConfigHelper
{
    /**
     * Rich text inputfields that can be used for the email texts, in order of preference
     * InputfieldCKEditor comes first, because the existing email texts were written with it.
     * It is no longer part of the ProcessWire core in newer versions, so it might be missing.
     */
    public const RICH_TEXT_INPUTFIELDS = ['InputfieldCKEditor', 'InputfieldTinyMCE'];

    /**
     * Fallback if no rich text editor is installed (always part of the ProcessWire core)
     */
    public const FALLBACK_TEXT_INPUTFIELD = 'InputfieldTextarea';

    /**
     * Get the name of the inputfield module that should be used for the email texts
     * @param callable $isInstalled - fn(string $moduleName): bool, fe fn($name) => $modules->isInstalled($name)
     * @return string
     */
    public static function richTextInputfieldName(callable $isInstalled): string
    {
        foreach (self::RICH_TEXT_INPUTFIELDS as $moduleName) {
            if ($isInstalled($moduleName)) {
                return $moduleName;
            }
        }
        return self::FALLBACK_TEXT_INPUTFIELD;
    }

    /**
     * Normalize the value of a multiple selection (fe an InputfieldAsmSelect) as submitted via POST
     * If nothing is selected, the value is missing (null) instead of an empty array.
     * @param mixed $value
     * @return array
     */
    public static function selectedValues(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }
        if ($value === null || $value === '') {
            return [];
        }
        return [$value];
    }

    /**
     * Check if a visitor of the deletion request page has to be redirected to the homepage
     * - account deletion disabled: nobody may use the page (guests and logged-in users)
     * - account deletion enabled, but not publicly reachable: only logged-in users may use it
     * - account deletion enabled and publicly reachable: everybody may use it
     * @param bool $deleteProfile - module setting input_deleteProfile
     * @param bool $publicDeletion - module setting input_publicDeletion
     * @param bool $isLoggedIn - whether the visitor is logged in
     * @return bool
     */
    public static function deletionRequestRedirectRequired(bool $deleteProfile, bool $publicDeletion, bool $isLoggedIn): bool
    {
        if (!$deleteProfile) {
            return true;
        }
        if (!$publicDeletion) {
            return !$isLoggedIn;
        }
        return false;
    }

    /**
     * Fields of the user template which must never be written from a frontend form
     * tfa_type holds the two-factor authentication method - otherwise 2FA could be switched off
     * without the password, if this field ever ended up in a form.
     */
    public const PROTECTED_USER_FIELDS = ['roles', 'admin_theme', 'tfa_type'];

    /**
     * Check if a form value may be written to a user field
     * Only real fields of the user template (plus the native "name"), never the protected system
     * fields (roles, admin theme) and never the internal fields of this module (fl_*, fe the
     * activation code) - so a form element can never change anything else on the user.
     * @param string $name - the field name (without the form id prefix, "username" already converted to "name")
     * @param array $userTemplateFieldNames - the names of all fields of the user template
     * @return bool
     */
    public static function isWritableUserField(string $name, array $userTemplateFieldNames): bool
    {
        if ($name === 'name') {
            return true;
        }
        if (in_array($name, self::PROTECTED_USER_FIELDS, true) || str_starts_with($name, 'fl_')) {
            return false;
        }
        return in_array($name, $userTemplateFieldNames, true);
    }
}
