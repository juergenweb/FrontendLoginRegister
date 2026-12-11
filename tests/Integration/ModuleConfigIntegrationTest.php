<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use FrontendLoginRegister\ModuleConfigHelper;
use ProcessWire\HookEvent;
use ProcessWire\InputfieldWrapper;
use ProcessWire\WireInputData;
use ReflectionMethod;

/**
 * Integration coverage for the module configuration page and the hooks that run when the module
 * configuration is saved or a translation file is imported:
 * - validateFormFields() with an empty field selection
 * - setAccessGuest() when the config is saved without a form submission (translation import)
 * - addCheckbox() on the translation import page (UTF-8 and HTML wrapper)
 * - getModuleConfigInputfields() (rich text editor fallback, user template stays untouched)
 *
 * setAccessGuest() changes the roles of the real "fl_deleterequestpage" template - the original
 * state is restored in tearDown().
 */
final class ModuleConfigIntegrationTest extends IntegrationTestCase
{
    private ?bool $originalPublicDeletion = null;

    private mixed $originalNameParam = null;

    private bool $nameParamChanged = false;

    protected function tearDown(): void
    {
        if (!defined('FLR_INTEGRATION_PW_ROOT') || FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown(); // test was skipped - there is no ProcessWire instance to clean up
            return;
        }

        if ($this->originalPublicDeletion !== null) {
            $template = $this->wire('templates')->get('fl_deleterequestpage');
            $guest = $this->wire('roles')->get('guest');
            if ($template && $template->hasRole($guest) !== $this->originalPublicDeletion) {
                $this->originalPublicDeletion ? $template->addRole($guest) : $template->removeRole($guest);
                $template->save();
            }
            $this->originalPublicDeletion = null;
        }

        if ($this->nameParamChanged) {
            $this->wire('input')->get->name = $this->originalNameParam;
            $this->nameParamChanged = false;
        }

        $this->wire('session')->remove('fieldset_profile');

        parent::tearDown();
    }

    /*
    |--------------------------------------------------------------------------
    | Bug 1: TypeError if no field is selected for the registration/profile form
    |--------------------------------------------------------------------------
    */

    public function testValidateFormFieldsReportsAnErrorInsteadOfCrashingIfNoRegistrationFieldIsSelected(): void
    {
        $field = $this->createAsmSelect('input_registration');

        // nothing selected: the AsmSelect value is missing in the submitted data
        $this->invokeModuleMethod('validateFormFields', $this->createEvent($field, ['input_selectlogin' => 'email']));

        $errors = $field->getErrors();
        $this->assertNotEmpty($errors, 'Missing mandatory fields have to be reported as an error.');
        $this->assertStringContainsString($this->wire('fields')->get('email')->label, implode(' ', $errors));
    }

    public function testValidateFormFieldsSetsTheWarningFlagInsteadOfCrashingIfNoProfileFieldIsSelected(): void
    {
        $field = $this->createAsmSelect('input_profile');

        $this->invokeModuleMethod('validateFormFields', $this->createEvent($field, ['input_selectlogin' => 'username']));

        $this->assertSame('input_profile', $this->wire('session')->get('fieldset_profile'));
    }

    public function testValidateFormFieldsAcceptsACompleteSelection(): void
    {
        $field = $this->createAsmSelect('input_registration');
        $fields = $this->wire('fields');

        $this->invokeModuleMethod('validateFormFields', $this->createEvent($field, [
            'input_selectlogin' => 'username',
            'input_registration' => [
                (string)$fields->get('title')->id,
                (string)$fields->get('pass')->id,
                (string)$fields->get('email')->id,
            ],
        ]));

        $this->assertSame([], $field->getErrors());
    }

    /**
     * Regression test: validateFormFields() set the return value of the hooked
     * InputfieldAsmSelect::processInput() to the HookEvent object itself.
     */
    public function testValidateFormFieldsDoesNotChangeTheReturnValueOfProcessInput(): void
    {
        $field = $this->createAsmSelect('input_registration');
        $event = $this->createEvent($field, ['input_selectlogin' => 'email']);
        $event->return = $field;

        $this->invokeModuleMethod('validateFormFields', $event);

        $this->assertSame($field, $event->return);
    }

    /*
    |--------------------------------------------------------------------------
    | Bug 2: public account deletion was switched off by a translation import
    |--------------------------------------------------------------------------
    */

    /**
     * Regression test: writeDataToPages() saves the module config after a translation import without
     * a form submission. setAccessGuest() compared against $_POST and therefore removed the guest
     * role from the deletion request page.
     */
    public function testSetAccessGuestKeepsThePublicDeletionPageIfTheConfigIsSavedWithoutPost(): void
    {
        $template = $this->getDeleteRequestTemplateOrSkip();
        $this->setPublicDeletion(true);
        unset($_POST['input_publicDeletion']);

        $this->invokeSetAccessGuest(['input_publicDeletion' => 1]);

        $this->assertTrue($template->hasRole($this->wire('roles')->get('guest')));
    }

    public function testSetAccessGuestMakesTheDeletionPagePublicIfEnabled(): void
    {
        $template = $this->getDeleteRequestTemplateOrSkip();
        $this->setPublicDeletion(false);

        $this->invokeSetAccessGuest(['input_publicDeletion' => 1]);

        $this->assertTrue($template->hasRole($this->wire('roles')->get('guest')));
    }

    public function testSetAccessGuestRemovesThePublicAccessIfDisabled(): void
    {
        $template = $this->getDeleteRequestTemplateOrSkip();
        $this->setPublicDeletion(true);

        $this->invokeSetAccessGuest(['input_publicDeletion' => 0]);

        $this->assertFalse($template->hasRole($this->wire('roles')->get('guest')));
    }

    public function testSetAccessGuestIgnoresOtherModules(): void
    {
        $template = $this->getDeleteRequestTemplateOrSkip();
        $this->setPublicDeletion(true);

        $event = new HookEvent(['arguments' => ['SomeOtherModule', ['input_publicDeletion' => 0]]]);
        $this->invokeModuleMethod('setAccessGuest', $event);

        $this->assertTrue($template->hasRole($this->wire('roles')->get('guest')));
    }

    /*
    |--------------------------------------------------------------------------
    | Bug 3: mangled umlauts and full HTML document on the translation import page
    |--------------------------------------------------------------------------
    */

    public function testAddCheckboxKeepsUmlautsAndDoesNotWrapTheFormInAFullDocument(): void
    {
        $get = $this->wire('input')->get;
        $this->originalNameParam = $get->name;
        $this->nameParamChanged = true;
        $get->name = 'FrontendLoginRegister';

        $form = '<form><p>Übersetzungsdateien für Österreich</p>'
            . '<select name="language_de"><option value="">Keine Auswahl</option></select></form>';
        $event = new HookEvent(['return' => $form]);

        $this->invokeModuleMethod('addCheckbox', $event);
        $result = (string)$event->return;

        $this->assertStringContainsString('Übersetzungsdateien für Österreich', $result);
        $this->assertStringContainsString('mail_language_de', $result, 'The checkbox has to be added.');
        $this->assertStringNotContainsStringIgnoringCase('<!DOCTYPE', $result);
        $this->assertStringNotContainsStringIgnoringCase('<html', $result);
        $this->assertStringNotContainsStringIgnoringCase('<body', $result);
    }

    public function testAddCheckboxPutsTheNotesBelowTheCheckboxAndKeepsScripts(): void
    {
        $get = $this->wire('input')->get;
        $this->originalNameParam = $get->name;
        $this->nameParamChanged = true;
        $get->name = 'FrontendLoginRegister';

        $script = '<script>var closing = "</div>";</script>';
        $form = '<form><select name="language_de"><option value="">Keine Auswahl</option></select></form>' . $script;
        $event = new HookEvent(['return' => $form]);

        $this->invokeModuleMethod('addCheckbox', $event);
        $result = (string)$event->return;

        $checkboxPosition = strpos($result, 'mail_language_de');
        $notesPosition = strpos($result, 'class="notes"');
        $this->assertNotFalse($checkboxPosition);
        $this->assertNotFalse($notesPosition);
        $this->assertGreaterThan($checkboxPosition, $notesPosition, 'The notes have to be below the checkbox.');
        $this->assertStringContainsString($script, $result);
    }

    /*
    |--------------------------------------------------------------------------
    | Bug 4 + 5: module config page
    |--------------------------------------------------------------------------
    */

    /**
     * Regression test: InputfieldCKEditor is not part of newer ProcessWire versions, so
     * $modules->get('InputfieldCKEditor') returned null and the config page crashed.
     */
    public function testEmailTextFieldsUseAnInstalledInputfield(): void
    {
        $wrapper = $this->buildModuleConfig();
        $modules = $this->wire('modules');
        $expected = ModuleConfigHelper::richTextInputfieldName(
            fn(string $name): bool => (bool)$modules->isInstalled($name)
        );

        foreach (['input_activationtext', 'input_tfatext', 'input_remindertext', 'input_passwordforgottentext',
                     'input_deleteaccounttext', 'input_deletion_confirmation', 'input_unlock_account'] as $name) {
            $inputfield = $wrapper->getChildByName($name);
            $this->assertNotNull($inputfield, $name . ' is missing on the config page.');
            $this->assertSame($expected, $inputfield->className(), $name . ' uses the wrong inputfield.');
        }
    }

    /**
     * Regression test: the config page added the "title" field to the live fieldgroup object of the
     * user template ($fields[] = 'title'), so a later save of that fieldgroup would have added the
     * title field to the user template.
     */
    public function testBuildingTheConfigPageDoesNotAddTheTitleFieldToTheUserTemplate(): void
    {
        $fieldgroup = $this->wire('templates')->get('user')->fieldgroup;
        $hadTitle = $fieldgroup->hasField('title');
        $countBefore = $fieldgroup->count();

        $wrapper = $this->buildModuleConfig();

        $this->assertSame($hadTitle, $fieldgroup->hasField('title'));
        $this->assertSame($countBefore, $fieldgroup->count());

        // the title field (username) still has to be selectable in the field pickers
        $titleId = $this->wire('fields')->get('title')->id;
        foreach (['input_registration', 'input_profile'] as $name) {
            $picker = $wrapper->getChildByName($name);
            $this->assertNotNull($picker);
            $this->assertArrayHasKey($titleId, $picker->getOptions(), 'Username is missing in ' . $name);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    private function buildModuleConfig(): InputfieldWrapper
    {
        $wrapper = new InputfieldWrapper();
        $this->wire('modules')->get('FrontendLoginRegister')->getModuleConfigInputfields($wrapper);
        return $wrapper;
    }

    private function createAsmSelect(string $name)
    {
        $field = $this->wire('modules')->get('InputfieldAsmSelect');
        $field->attr('name', $name);
        $field->label = $name;
        // Inputfield errors are stored in the session per field name - clear errors of earlier tests
        $field->getErrors(true);
        return $field;
    }

    private function createEvent($inputfield, array $submittedData): HookEvent
    {
        return new HookEvent([
            'object' => $inputfield,
            'arguments' => [new WireInputData($submittedData)],
        ]);
    }

    private function invokeModuleMethod(string $methodName, HookEvent $event): void
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        (new ReflectionMethod($module, $methodName))->invoke($module, $event);
    }

    private function invokeSetAccessGuest(array $configData): void
    {
        $this->invokeModuleMethod('setAccessGuest', new HookEvent([
            'arguments' => ['FrontendLoginRegister', $configData],
        ]));
    }

    private function getDeleteRequestTemplateOrSkip()
    {
        $template = $this->wire('templates')->get('fl_deleterequestpage');
        if (!$template) {
            $this->markTestSkipped('The template "fl_deleterequestpage" does not exist on this site.');
        }
        if ($this->originalPublicDeletion === null) {
            $this->originalPublicDeletion = $template->hasRole($this->wire('roles')->get('guest'));
        }
        return $template;
    }

    private function setPublicDeletion(bool $public): void
    {
        $template = $this->wire('templates')->get('fl_deleterequestpage');
        $guest = $this->wire('roles')->get('guest');
        if ($template->hasRole($guest) !== $public) {
            $public ? $template->addRole($guest) : $template->removeRole($guest);
            $template->save();
        }
    }
}
