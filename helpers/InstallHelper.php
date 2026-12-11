<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Small collection of pure, wire()-free helper functions for the installation and uninstallation
 * of the module and for writing translated page data.
 *
 * These are deliberately kept free of any ProcessWire dependency so they can be unit-tested in
 * isolation - see tests/Unit/InstallHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: InstallHelper.php
 */
class InstallHelper
{
    /**
     * Get a page name that is not used yet
     * If the name is already taken, a number is appended (fe "login-1", "login-2", ...).
     * @param string $name - the desired (already sanitized) page name
     * @param callable $exists - fn(string $name): bool, returns true if the name is already taken
     * @param int $maxAttempts - safety limit for the number of suffixes to try
     * @return string
     */
    public static function uniqueName(string $name, callable $exists, int $maxAttempts = 1000): string
    {
        if (!$exists($name)) {
            return $name;
        }
        for ($i = 1; $i <= $maxAttempts; $i++) {
            $candidate = $name . '-' . $i;
            if (!$exists($candidate)) {
                return $candidate;
            }
        }
        return $name . '-' . uniqid();
    }

    /**
     * Add a field name to the "showFields" setting of a ProcessUser configuration
     * Returns null if nothing has to be saved: either the field is already present, or the
     * configuration does not contain "showFields" yet. In the latter case ProcessUser uses its
     * built-in default columns - saving a list containing only the new field would replace them.
     * @param array $config - the ProcessUser module configuration
     * @param string $fieldName
     * @return array|null - the changed configuration or null if nothing has to be saved
     */
    public static function addShowField(array $config, string $fieldName): ?array
    {
        if (!isset($config['showFields']) || !is_array($config['showFields'])) {
            return null;
        }
        if (in_array($fieldName, $config['showFields'], true)) {
            return null;
        }
        $config['showFields'][] = $fieldName;
        return $config;
    }

    /**
     * Remove a field name from the "showFields" setting of a ProcessUser configuration
     * @param array $config - the ProcessUser module configuration
     * @param string $fieldName
     * @return array|null - the changed configuration or null if nothing has to be saved
     */
    public static function removeShowField(array $config, string $fieldName): ?array
    {
        if (!isset($config['showFields']) || !is_array($config['showFields'])) {
            return null;
        }
        if (!in_array($fieldName, $config['showFields'], true)) {
            return null;
        }
        $config['showFields'] = array_values(array_filter(
            $config['showFields'],
            fn($name) => $name !== $fieldName
        ));
        return $config;
    }

    /**
     * Get the page classes from a list of files of the "pages" folder
     * Only PHP files are used, the parent class is excluded.
     * @param array $files - the paths of the files
     * @param string $baseClass - the name of the parent class, which is not a page class
     * @return array - template name as key (fe "fl_loginpage") and class name as value (fe "LoginPage")
     */
    public static function pageClassesFromFiles(array $files, string $baseClass): array
    {
        $classes = [];
        foreach ($files as $file) {
            $file = (string)$file;
            if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') {
                continue; // fe README files or backups like "LoginPage.php.bak"
            }
            $className = pathinfo($file, PATHINFO_FILENAME);
            if ($className === $baseClass || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $className)) {
                continue;
            }
            $classes['fl_' . strtolower($className)] = $className;
        }
        return $classes;
    }
}
