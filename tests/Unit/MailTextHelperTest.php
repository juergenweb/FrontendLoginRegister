<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Unit;

// Loaded directly instead of relying on Composer's classmap autoloading - same as the other
// helper tests in this directory.
require_once __DIR__ . '/../../helpers/MailTextHelper.php';

use FrontendLoginRegister\MailTextHelper;
use PHPUnit\Framework\TestCase;

/*
 * Unit tests for FrontendLoginRegister\MailTextHelper.
 * Uses the language file fixtures in tests/fixtures/mailtexts/ and the real files in mailtexts/.
 */
final class MailTextHelperTest extends TestCase
{
    private const NAMES = [
        'input_activationtext',
        'input_tfatext',
        'input_remindertext',
        'input_passwordforgottentext',
        'input_deleteaccounttext',
        'input_deletion_confirmation',
        'input_unlock_account',
    ];

    private string $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = __DIR__ . '/../fixtures/mailtexts/';
    }

    public function testLoadsOnlyTheRequestedTextsWhichAreDefinedAsString(): void
    {
        $texts = MailTextHelper::loadFromFile($this->fixtures . 'incomplete.php', self::NAMES);

        $this->assertSame(['input_activationtext' => '<p>Activation (incomplete)</p>'], $texts);
    }

    /**
     * Regression test: the language files used to be included one after another in the same
     * method scope, so a text missing in the second file was taken over from the first file.
     */
    public function testTextsOfAnEarlierLoadedFileDoNotLeakIntoTheNextFile(): void
    {
        $first = MailTextHelper::loadFromFile($this->fixtures . 'complete.php', self::NAMES);
        $second = MailTextHelper::loadFromFile($this->fixtures . 'incomplete.php', self::NAMES);

        $this->assertSame('<p>Reminder (complete)</p>', $first['input_remindertext']);
        $this->assertArrayNotHasKey('input_remindertext', $second);
        $this->assertSame('<p>Activation (incomplete)</p>', $second['input_activationtext']);
    }

    public function testReturnsAnEmptyArrayForAMissingFile(): void
    {
        $this->assertSame([], MailTextHelper::loadFromFile($this->fixtures . 'does-not-exist.php', self::NAMES));
    }

    public function testTheShippedLanguageFilesContainAllMailTexts(): void
    {
        foreach (glob(__DIR__ . '/../../mailtexts/*.php') as $file) {
            $texts = MailTextHelper::loadFromFile($file, self::NAMES);
            $this->assertSame(self::NAMES, array_keys($texts), basename($file) . ' is missing mail texts.');
            foreach ($texts as $name => $text) {
                $this->assertNotSame('', trim($text), $name . ' in ' . basename($file) . ' is empty.');
            }
        }
    }
}
