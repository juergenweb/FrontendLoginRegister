<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use FrontendLoginRegister\MailTextHelper;
use ProcessWire\Page;
use ReflectionMethod;

/**
 * Integration coverage for the installation/uninstallation helpers of the module and for writing
 * imported translations (page data and mail texts):
 * - pageNameExists() / unique page names (install and single-language translation import)
 * - getTemplatesUsedByOtherPages() (checked before anything gets uninstalled)
 * - addActivationDateColumnToUserList() / removeActivationDateColumnFromUserList()
 * - applyTranslatedPageData() on a single-language site
 * - writeMailTexts()
 *
 * install() and uninstall() themselves are NOT called - they would remove/recreate the real
 * pages, templates and user fields of this site. The ProcessUser configuration is changed by some
 * tests and restored in tearDown().
 */
final class InstallAndTranslationIntegrationTest extends IntegrationTestCase
{
    /** @var Page[] */
    private array $createdPages = [];

    private ?array $originalProcessUserConfig = null;

    protected function tearDown(): void
    {
        if (!defined('FLR_INTEGRATION_PW_ROOT') || FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown(); // test was skipped - there is no ProcessWire instance to clean up
            return;
        }

        foreach (array_reverse($this->createdPages) as $page) {
            $fresh = $this->wire('pages')->get((int)$page->id);
            if ($fresh->id) {
                $this->wire('pages')->delete($fresh, true);
            }
        }
        $this->createdPages = [];

        if ($this->originalProcessUserConfig !== null) {
            $this->saveProcessUserConfig($this->originalProcessUserConfig);
            $this->originalProcessUserConfig = null;
        }

        parent::tearDown();
    }

    /*
    |--------------------------------------------------------------------------
    | 6: page names during installation
    |--------------------------------------------------------------------------
    */

    public function testPageNameExistsDetectsAnExistingChildOfTheHomepage(): void
    {
        $page = $this->createTestPage('flr-integration-test-' . bin2hex(random_bytes(4)));
        $home = $this->wire('pages')->get(1);

        $this->assertTrue($this->callModule('pageNameExists', $home, $page->name));
        $this->assertFalse($this->callModule('pageNameExists', $home, $page->name, (int)$page->id));
        $this->assertFalse($this->callModule('pageNameExists', $home, 'flr-integration-test-free-' . bin2hex(random_bytes(4))));
    }

    /*
    |--------------------------------------------------------------------------
    | 7: uninstall check
    |--------------------------------------------------------------------------
    */

    public function testNoTemplateOfTheModuleIsUsedByOtherPagesOnAFreshInstallation(): void
    {
        // uninstall() throws before deleting anything if this list is not empty
        $this->assertSame([], $this->callModule('getTemplatesUsedByOtherPages'));
    }

    /*
    |--------------------------------------------------------------------------
    | 8: activation date column of the user list
    |--------------------------------------------------------------------------
    */

    public function testActivationDateColumnIsAddedAndRemovedAgain(): void
    {
        $this->rememberProcessUserConfig();
        $this->saveProcessUserConfig(['showFields' => ['name', 'email']] + $this->originalProcessUserConfig);

        $this->callModule('addActivationDateColumnToUserList');
        $this->assertSame(['name', 'email', 'fl_activationdatetime'], $this->processUserConfig()['showFields']);

        $this->callModule('removeActivationDateColumnFromUserList');
        $this->assertSame(['name', 'email'], $this->processUserConfig()['showFields']);
    }

    /**
     * Regression test: install()/uninstall() crashed with a TypeError if ProcessUser had no stored
     * "showFields" setting.
     */
    public function testActivationDateColumnMethodsDoNothingIfProcessUserHasNoStoredShowFields(): void
    {
        $this->rememberProcessUserConfig();
        $config = $this->originalProcessUserConfig;
        unset($config['showFields']);
        $this->saveProcessUserConfig($config);

        $this->callModule('addActivationDateColumnToUserList');
        $this->assertArrayNotHasKey('showFields', $this->processUserConfig());

        $this->callModule('removeActivationDateColumnFromUserList');
        $this->assertArrayNotHasKey('showFields', $this->processUserConfig());
    }

    /*
    |--------------------------------------------------------------------------
    | 9: translation import on a single-language site
    |--------------------------------------------------------------------------
    */

    /**
     * Regression test: a missing translation set an empty title and name, so saving the page failed.
     */
    public function testSingleLanguageImportKeepsTitleAndNameIfNoTranslationExists(): void
    {
        $page = $this->createTestPage('flr-integration-test-' . bin2hex(random_bytes(4)));
        // on a multi-language site the unformatted title is a LanguagesPageFieldValue - compare as string
        $titleBefore = (string)$page->title;
        $nameBefore = $page->name;

        $page->of(false);
        $this->callModule('applyTranslatedPageData', $page, null, null, null, false);

        $this->assertSame($titleBefore, (string)$page->title);
        $this->assertSame($nameBefore, $page->name);
    }

    public function testSingleLanguageImportSetsTitleAndConvertedName(): void
    {
        $page = $this->createTestPage('flr-integration-test-' . bin2hex(random_bytes(4)));
        $suffix = bin2hex(random_bytes(3));

        $page->of(false);
        $this->callModule('applyTranslatedPageData', $page, null, 'Übersicht Test ' . $suffix, null, false);

        // on a multi-language site the unformatted title is a LanguagesPageFieldValue - compare as string
        $this->assertSame('Übersicht Test ' . $suffix, (string)$page->title);
        $this->assertSame('uebersicht-test-' . $suffix, $page->name);
    }

    /**
     * Regression test: if a sibling page used the translated name already, saving the page failed.
     */
    public function testSingleLanguageImportUsesAUniqueName(): void
    {
        $suffix = bin2hex(random_bytes(3));
        $this->createTestPage('flr-integration-test-' . $suffix, 'flr-anmeldung-' . $suffix);
        $page = $this->createTestPage('flr-integration-test-other-' . $suffix);

        $page->of(false);
        $this->callModule('applyTranslatedPageData', $page, null, 'FLR Anmeldung ' . $suffix, null, false);

        $this->assertSame('flr-anmeldung-' . $suffix . '-1', $page->name);
        $this->assertTrue($this->wire('pages')->save($page), 'The page has to be saveable with the new name.');
    }

    /*
    |--------------------------------------------------------------------------
    | 10: mail texts of a translation import
    |--------------------------------------------------------------------------
    */

    public function testWriteMailTextsWritesTheTextsOfTheDefaultLanguage(): void
    {
        $data = $this->callModule('writeMailTexts', [], [
            'language_default' => 'en',
            'mail_language_default' => '1',
        ]);

        $expected = $this->loadShippedTexts('en');
        $this->assertNotEmpty($expected);
        foreach ($expected as $name => $text) {
            $this->assertSame($text, $data[$name] ?? null, $name);
        }
    }

    public function testWriteMailTextsDoesNothingIfTheCheckboxIsNotChecked(): void
    {
        $data = $this->callModule('writeMailTexts', ['input_activationtext' => 'unchanged'], [
            'language_default' => 'en',
        ]);

        $this->assertSame(['input_activationtext' => 'unchanged'], $data);
    }

    /**
     * Regression test: with 2 languages imported at once, a text missing in the second language
     * file was taken over from the first one. Each language now gets exactly the texts of its file.
     */
    public function testWriteMailTextsWritesTheTextsOfEachLanguageSeparately(): void
    {
        $language = $this->getNonDefaultLanguageOrSkip();

        $data = $this->callModule('writeMailTexts', [], [
            'language_default' => 'en',
            'mail_language_default' => '1',
            'language_' . $language->name => 'de',
            'mail_language_' . $language->name => '1',
        ]);

        foreach ($this->loadShippedTexts('en') as $name => $text) {
            $this->assertSame($text, $data[$name] ?? null, $name);
        }
        foreach ($this->loadShippedTexts('de') as $name => $text) {
            $this->assertSame($text, $data[$name . '__' . $language->id] ?? null, $name . ' (' . $language->name . ')');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function callModule(string $methodName, mixed ...$args): mixed
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        return (new ReflectionMethod($module, $methodName))->invoke($module, ...$args);
    }

    private function createTestPage(string $title, ?string $name = null): Page
    {
        $template = $this->wire('templates')->get('basic-page');
        if (!$template) {
            $this->markTestSkipped('This test needs the template "basic-page" to create a test page.');
        }
        $page = new Page();
        $page->template = $template;
        $page->parent = $this->wire('pages')->get(1);
        $page->title = $title;
        $page->name = $name ?? $title;
        $page->addStatus(Page::statusHidden);
        $page->save();
        $this->createdPages[] = $page;
        return $page;
    }

    private function getNonDefaultLanguageOrSkip()
    {
        if (!$this->wire('languages')) {
            $this->markTestSkipped('LanguageSupport is not installed on this site.');
        }
        foreach ($this->wire('languages') as $language) {
            if (!$language->isDefault()) {
                return $language;
            }
        }
        $this->markTestSkipped('Only the default language is installed on this site.');
    }

    private function loadShippedTexts(string $languageFile): array
    {
        $names = [
            'input_activationtext', 'input_tfatext', 'input_remindertext', 'input_passwordforgottentext',
            'input_deleteaccounttext', 'input_deletion_confirmation', 'input_unlock_account',
        ];
        return MailTextHelper::loadFromFile(__DIR__ . '/../../mailtexts/' . $languageFile . '.php', $names);
    }

    private function rememberProcessUserConfig(): void
    {
        if ($this->originalProcessUserConfig === null) {
            $this->originalProcessUserConfig = $this->processUserConfig();
        }
    }

    private function processUserConfig(): array
    {
        return (array)$this->wire('modules')->getConfig('ProcessUser');
    }

    private function saveProcessUserConfig(array $config): void
    {
        $this->wire('modules')->saveConfig('ProcessUser', $config);
    }
}
