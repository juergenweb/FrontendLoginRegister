<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*
 * Checks that every translatable text of the config files (page titles/descriptions and the
 * labels/descriptions of the user fields) has a German translation in both translation sources
 * of the module: languages/de.csv (used during the installation) and the RockLanguage JSON files.
 * ProcessWire identifies a translation by the md5 hash of the English text, so a changed text
 * silently loses its translation - this test catches that.
 */
final class ConfigTranslationsTest extends TestCase
{
    private const MODULE_DIR = __DIR__ . '/../../';

    public static function configFileProvider(): array
    {
        return [
            'templatePages.php' => [
                'config/templatePages.php',
                'RockLanguage/DE/site--modules--frontendloginregister--config--templatepages-php.json',
            ],
            'userFields.php' => [
                'config/userFields.php',
                'RockLanguage/DE/site--modules--frontendloginregister--config--userfields-php.json',
            ],
        ];
    }

    #[DataProvider('configFileProvider')]
    public function testEveryTextOfTheConfigFileIsTranslatedInTheRockLanguageFile(string $configFile, string $jsonFile): void
    {
        $json = json_decode((string)file_get_contents(self::MODULE_DIR . $jsonFile), true);
        $translations = $json['translations'] ?? [];

        foreach ($this->translatableTexts($configFile) as $text) {
            $hash = md5($text);
            $this->assertArrayHasKey($hash, $translations, 'Missing translation for: ' . $text);
            $this->assertNotSame('', trim((string)$translations[$hash]['text']), 'Empty translation for: ' . $text);
        }
    }

    #[DataProvider('configFileProvider')]
    public function testEveryTextOfTheConfigFileIsTranslatedInTheCsvFile(string $configFile, string $jsonFile): void
    {
        $rows = [];
        $handle = fopen(self::MODULE_DIR . 'languages/de.csv', 'r');
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if (count($row) >= 5) {
                $rows[$row[4]] = $row;
            }
        }
        fclose($handle);

        foreach ($this->translatableTexts($configFile) as $text) {
            $hash = md5($text);
            $this->assertArrayHasKey($hash, $rows, 'Missing CSV translation for: ' . $text);
            $this->assertSame($text, $rows[$hash][0]);
            $this->assertNotSame('', trim($rows[$hash][1]), 'Empty CSV translation for: ' . $text);
        }
    }

    /**
     * Get all texts inside $this->_('...') of a config file
     * @param string $configFile
     * @return string[]
     */
    private function translatableTexts(string $configFile): array
    {
        $source = (string)file_get_contents(self::MODULE_DIR . $configFile);
        preg_match_all("/\\\$this->_\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $source, $matches);
        $this->assertNotEmpty($matches[1]);
        return array_map('stripslashes', $matches[1]);
    }
}
