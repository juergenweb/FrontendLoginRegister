<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Small collection of pure, wire()-free array helper functions.
 *
 * These are deliberately kept free of any ProcessWire dependency (no wire(), no
 * $this->, no ProcessWire classes) so they can be unit-tested in isolation without
 * a bootstrapped ProcessWire instance - see tests/Unit/ArrayHelperTest.php.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: ArrayHelper.php
 */
class ArrayHelper
{
    /**
     * Search the multidimensional array containing the translations for the given hash
     * and output the text in the given language
     * Expects each $array item to be an indexed array where index 4 holds the hash to
     * compare against and index 1 holds the value to return on a match.
     * @param string $val
     * @param array $array
     * @return string|null
     */
    public static function searchMultiArray(string $val, array $array): ?string
    {
        foreach ($array as $item) {
            // only arrays are valid rows - on a string, $item[4] would return a single character
            if (!is_array($item)) {
                continue;
            }
            if (($item[4] ?? null) === $val) {
                // never return anything else than a string (the return type would throw a TypeError)
                return is_string($item[1] ?? null) ? $item[1] : null;
            }
        }
        return null;
    }

    /**
     * Find which of the given mandatory fields are missing from a submitted set of field
     * names.
     * Pure logic extracted from FrontendLoginRegister::getMissingFields() - that method's
     * own $field parameter was never used inside its body (only for the docblock's type
     * hint), so nothing ProcessWire-specific was actually needed here.
     * @param array $mandatory_fields - [fieldID => label, ...] - the fields that should be present
     * @param array $fields_values - the field IDs that were actually selected/submitted
     * @return array - the subset of $mandatory_fields whose keys are missing from $fields_values
     */
    public static function filterMissingMandatoryFields(array $mandatory_fields, array $fields_values): array
    {
        $keys = array_keys($mandatory_fields);
        $result = array_diff($keys, $fields_values);
        $filtered = [];
        if ($result) {
            $filtered = array_intersect_key($mandatory_fields, array_flip($result));
        }
        return $filtered;
    }
}
