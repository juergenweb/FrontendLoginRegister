<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use FrontendForms\InputFields;
use FrontendLoginRegister\RegisterPage;
use ProcessWire\Field;

/**
 * Integration coverage for BuildsFormFields::getFormFieldsSelected() and createFormField() against
 * the real registration-form configuration. Both methods are already public, so no pass-through
 * harness is needed - a plain, guest-constructed RegisterPage (already used safely elsewhere in
 * this suite) is enough.
 */
final class CreateFormFieldIntegrationTest extends IntegrationTestCase
{
    public function testGetFormFieldsSelectedResolvesConfiguredFieldIdsToRealFieldObjects(): void
    {
        $page = new RegisterPage();
        $fields = $page->getFormFieldsSelected('input_registration');

        if (!$fields) {
            $this->markTestSkipped(
                'No fields are configured for the registration form (module setting "input_registration").'
            );
        }

        foreach ($fields as $field) {
            $this->assertInstanceOf(Field::class, $field);
        }
    }

    /**
     * Uses the fields of the user template directly instead of the fields selected for the
     * registration form, so this test does not depend on the module configuration of the site
     * (by default only email and password are selected, which are both built by their own
     * dedicated methods and not by createFormField()).
     */
    public function testCreateFormFieldBuildsAFrontendFormsFieldWithTheFieldName(): void
    {
        $page = new RegisterPage();

        // fields that are built by dedicated methods (createPass(), createEmail(), ...) or are
        // internal fields of this module/ProcessWire - not built via createFormField()
        $noCreation = ['pass', 'email', 'language', 'tfa', 'tfa_type', 'username', 'title', 'roles', 'admin_theme'];

        $candidate = null;
        $result = null;
        foreach ($this->wire('templates')->get('user')->fieldgroup as $field) {
            if (in_array($field->name, $noCreation, true) || str_starts_with($field->name, 'fl_')) {
                continue;
            }
            // createFormField() returns null for fieldtypes it does not support - take the first supported one
            $result = $page->createFormField($field);
            if ($result !== null) {
                $candidate = $field;
                break;
            }
        }
        if (!$candidate) {
            $this->markTestSkipped(
                'The user template has no field with a fieldtype that createFormField() supports.'
            );
        }

        $this->assertInstanceOf(InputFields::class, $result);
        $this->assertSame($candidate->name, $result->getAttribute('name'));
    }
}
