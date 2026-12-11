<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*
 * Checks that every translatable text of the module ($this->_('...'), __('...') and both texts of
 * $this->_n('...', '...', $n)) has a German translation in languages/de.csv for the file it is
 * written in. ProcessWire identifies a translation by the md5 hash of the English text and the
 * file (textdomain), so a new or changed text silently stays English - this test catches that.
 * ConfigTranslationsTest additionally checks the RockLanguage files of the config folder.
 */
final class ModuleTranslationsTest extends TestCase
{
    private const MODULE_DIR = __DIR__ . '/../../';

    private const CSV_PATH_PREFIX = 'site/modules/FrontendLoginRegister/';

    public static function sourceFileProvider(): array
    {
        $files = ['FrontendLoginRegister.module' => ['FrontendLoginRegister.module']];
        foreach (['pages', 'traits', 'helpers', 'config'] as $folder) {
            foreach (glob(self::MODULE_DIR . $folder . '/*.php') as $file) {
                $relative = $folder . '/' . basename($file);
                $files[$relative] = [$relative];
            }
        }
        return $files;
    }

    #[DataProvider('sourceFileProvider')]
    public function testEveryTextOfTheFileIsTranslated(string $relativePath): void
    {
        $translations = $this->csvTranslations();
        $missing = [];

        foreach ($this->translatableTexts(self::MODULE_DIR . $relativePath) as $text) {
            $key = md5($text) . '|' . self::CSV_PATH_PREFIX . $relativePath;
            if (!isset($translations[$key]) || trim($translations[$key]) === '') {
                $missing[] = $text;
            }
        }

        $this->assertSame([], $missing, 'Missing German translations in languages/de.csv for ' . $relativePath);
    }

    public static function traitFileProvider(): array
    {
        $files = [];
        foreach (glob(self::MODULE_DIR . 'traits/*.php') as $file) {
            $files[basename($file)] = [$file];
        }
        return $files;
    }

    /**
     * $this->_() looks up the translation in the file of the class using the trait (and its
     * parent classes), never in the trait file itself - so a text in a trait has to use __(),
     * which takes the translation from the file it is written in.
     */
    #[DataProvider('traitFileProvider')]
    public function testTraitsTranslateWithTheTextdomainOfTheTraitFile(string $file): void
    {
        $source = (string)file_get_contents($file);

        $this->assertDoesNotMatchRegularExpression('/\$this->_[nx]?\(/', $source);
        if (preg_match('/(?<![\w>])__\(\s*\'/', $source)) {
            $this->assertStringContainsString('use function ProcessWire\__;', $source);
        }
    }

    public function testTheCsvContainsNoDuplicateEntries(): void
    {
        $keys = [];
        $handle = fopen(self::MODULE_DIR . 'languages/de.csv', 'r');
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if (count($row) >= 5 && $row[4] !== 'hash') {
                $keys[] = $row[4] . '|' . $row[3];
            }
        }
        fclose($handle);

        $this->assertSame([], array_values(array_unique(array_diff_assoc($keys, array_unique($keys)))));
    }

    /**
     * Get all texts of $this->_('...'), $this->_n('...', '...') and __('...') calls of a file
     * @param string $file
     * @return string[]
     */
    private function translatableTexts(string $file): array
    {
        $source = (string)file_get_contents($file);
        $string = "'((?:[^'\\\\]|\\\\.)*)'";
        preg_match_all('/(?:->_n?|(?<![\w>])__)\(\s*' . $string . '/', $source, $first);
        preg_match_all('/->_n\(\s*' . $string . '\s*,\s*' . $string . '/', $source, $plural);

        return array_values(array_unique(array_map('stripslashes', array_merge($first[1], $plural[2]))));
    }

    /**
     * Get the German translations of languages/de.csv
     * @return array - "md5 hash|file" => translation
     */
    private function csvTranslations(): array
    {
        $translations = [];
        $handle = fopen(self::MODULE_DIR . 'languages/de.csv', 'r');
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if (count($row) >= 5) {
                $translations[$row[4] . '|' . $row[3]] = $row[1];
            }
        }
        fclose($handle);
        return $translations;
    }
}
