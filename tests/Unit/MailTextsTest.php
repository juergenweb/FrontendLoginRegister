<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

use FrontendLoginRegister\MailTextHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../helpers/MailTextHelper.php';

/*
 * Checks the default email texts inside mailtexts/ against the module:
 * - every placeholder used in a text is documented in the placeholder info of the matching
 *   config field (FrontendLoginRegister.module), so no placeholder stays unreplaced in a mail
 * - all language files use the same placeholders for the same text
 * - the required placeholders are present
 * - the placeholder info keys contain no whitespace
 * - no hard-coded link lifetimes and no doubled words
 */
final class MailTextsTest extends TestCase
{
    private const MODULE_DIR = __DIR__ . '/../../';

    private const TEXTS = [
        'input_activationtext',
        'input_tfatext',
        'input_remindertext',
        'input_passwordforgottentext',
        'input_deleteaccounttext',
        'input_deletion_confirmation',
        'input_unlock_account',
    ];

    private const REQUIRED = [
        'input_activationtext' => 'VERIFICATIONLINK',
        'input_tfatext' => 'TFACODE',
        'input_remindertext' => 'VERIFICATIONLINK',
        'input_passwordforgottentext' => 'RECOVERPASSWORDLINK',
        'input_deleteaccounttext' => 'DELETEACCOUNTLINK',
        'input_unlock_account' => 'UNLOCKACCOUNTLINK',
    ];

    public static function languageFileProvider(): array
    {
        $files = [];
        foreach (glob(self::MODULE_DIR . 'mailtexts/*.php') as $file) {
            $files[basename($file)] = [$file];
        }
        return $files;
    }

    #[DataProvider('languageFileProvider')]
    public function testTheLanguageFileContainsAllTexts(string $file): void
    {
        $texts = MailTextHelper::loadFromFile($file, self::TEXTS);

        $this->assertSame(self::TEXTS, array_keys($texts));
    }

    #[DataProvider('languageFileProvider')]
    public function testEveryPlaceholderIsDocumentedInTheModuleConfig(string $file): void
    {
        $documented = $this->documentedPlaceholders();

        foreach (MailTextHelper::loadFromFile($file, self::TEXTS) as $name => $text) {
            $this->assertArrayHasKey($name, $documented, 'No placeholder info found for ' . $name);
            foreach ($this->placeholders($text) as $placeholder) {
                $this->assertContains($placeholder, $documented[$name],
                    sprintf('[[%s]] in %s of %s is not supported.', $placeholder, $name, basename($file)));
            }
        }
    }

    #[DataProvider('languageFileProvider')]
    public function testTheRequiredPlaceholdersArePresent(string $file): void
    {
        $texts = MailTextHelper::loadFromFile($file, self::TEXTS);

        foreach (self::REQUIRED as $name => $placeholder) {
            $this->assertContains($placeholder, $this->placeholders($texts[$name]), $name);
        }
    }

    #[DataProvider('languageFileProvider')]
    public function testTheTextsContainNoDoubledWordsAndNoHardCodedLinkLifetime(string $file): void
    {
        foreach (MailTextHelper::loadFromFile($file, self::TEXTS) as $name => $text) {
            $plain = strip_tags($text);
            $this->assertSame(0, preg_match('/\b(\w+)\s+\1\b/iu', $plain, $matches),
                $name . ' contains a doubled word: ' . ($matches[0] ?? ''));
            $this->assertSame(0, preg_match('/\b\d+\s+(minutes?|Minuten?)\b/u', $plain),
                $name . ' contains a hard-coded time span.');
        }
    }

    public function testAllLanguageFilesUseTheSamePlaceholders(): void
    {
        $reference = MailTextHelper::loadFromFile(self::MODULE_DIR . 'mailtexts/en.php', self::TEXTS);

        foreach (glob(self::MODULE_DIR . 'mailtexts/*.php') as $file) {
            foreach (MailTextHelper::loadFromFile($file, self::TEXTS) as $name => $text) {
                $this->assertSame($this->placeholders($reference[$name]), $this->placeholders($text),
                    $name . ' of ' . basename($file));
            }
        }
    }

    public function testThePlaceholderInfoKeysContainNoWhitespace(): void
    {
        $source = (string)file_get_contents(self::MODULE_DIR . 'FrontendLoginRegister.module');
        preg_match_all("/'(\\s*\\[\\[[A-Z]+]]\\s*)'\\s*=>/", $source, $matches);

        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $key) {
            $this->assertSame(trim($key), $key);
        }
    }

    public function testThePlaceholderDescriptionsAreTranslated(): void
    {
        $hashes = [];
        $handle = fopen(self::MODULE_DIR . 'languages/de.csv', 'r');
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if (count($row) >= 5 && trim($row[1]) !== '') {
                $hashes[$row[4]] = true;
            }
        }
        fclose($handle);

        $source = (string)file_get_contents(self::MODULE_DIR . 'FrontendLoginRegister.module');
        preg_match_all('/\'\[\[[A-Z]+]]\'\s*=>\s*\$this->_\(\'((?:[^\'\\\\]|\\\\.)*)\'\)/', $source, $matches);

        $this->assertNotEmpty($matches[1]);
        foreach (array_map('stripslashes', $matches[1]) as $text) {
            $this->assertArrayHasKey(md5($text), $hashes, 'Missing German translation for: ' . $text);
        }
    }

    public function testTheDeletionLinkTextsAreTranslated(): void
    {
        $csv = (string)file_get_contents(self::MODULE_DIR . 'languages/de.csv');
        $texts = [
            '%d minute',
            '%d minutes',
            'Your deletion link is expired. It was only valid for %1$s. Please %2$s for a new deletion link.',
        ];
        foreach ($texts as $text) {
            $this->assertStringContainsString(',' . md5($text), $csv, 'Missing German translation for: ' . $text);
        }
    }

    /**
     * Get the sorted, unique placeholder names of a text (fe ['DOMAINVALUE', 'VERIFICATIONLINK'])
     * @param string $text
     * @return string[]
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/\[\[([A-Z]+)]]/', $text, $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names);
        return $names;
    }

    /**
     * Read the placeholders listed in the "info" of each mail text field of the module config
     * @return array - field name => placeholder names
     */
    private function documentedPlaceholders(): array
    {
        $source = (string)file_get_contents(self::MODULE_DIR . 'FrontendLoginRegister.module');
        preg_match_all("/attr\\('name', '(input_[a-z_]+)'\\);(?:(?!attr\\('name').)*?->info = \\[(.*?)];/s", $source, $matches, PREG_SET_ORDER);

        $documented = [];
        foreach ($matches as $match) {
            if (in_array($match[1], self::TEXTS, true)) {
                preg_match_all("/'\\s*\\[\\[([A-Z]+)]]\\s*'\\s*=>/", $match[2], $keys);
                $documented[$match[1]] = $keys[1];
            }
        }
        return $documented;
    }
}
