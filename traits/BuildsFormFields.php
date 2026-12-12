<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Trait bundling the form-field factory concern: creating the individual login/register/profile
 * form fields (password, email, username, language) and generically creating a FrontendForms
 * field from a ProcessWire Fieldtype for the dynamically configurable extra fields.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: BuildsFormFields.php
 */

use Exception;
use FrontendForms\Email;
use FrontendForms\FieldsetClose;
use FrontendForms\FieldsetOpen;
use FrontendForms\Form;
use FrontendForms\InputFields;
use FrontendForms\InputPassword;
use FrontendForms\Language;
use FrontendForms\Password;
use FrontendForms\PasswordConfirmation;
use FrontendForms\Username;
use ProcessWire\Field;
use ProcessWire\WireException;
use ProcessWire\WireLog;
use ProcessWire\WirePermissionException;
use function ProcessWire\__;

trait BuildsFormFields
{
    /**
     * link the ProcessWire Fieldtype classes to the FrontendForms classes
     * This is necessary to create form fields which are set in the user template on the frontend with the
     * appropriate FrontendForms classes
     */
    protected array $linkingFieldTypes = [
        'FieldtypeEmail' => 'InputText',
        'FieldtypePassword' => 'InputPassword',
        'FieldtypeText' => 'InputText',
        'FieldtypeTextLanguage' => 'InputText',
        'FieldtypeTextarea' => 'Textarea',
        'FieldtypeTextareaLanguage' => 'Textarea',
        'FieldtypeCheckbox' => 'InputCheckbox',
        'FieldtypeInteger' => 'InputNumber',
        'FieldtypeFloat' => 'InputText',
        'FieldtypeDatetime' => 'InputDateTime',
        'FieldtypeURL' => 'InputUrl',
        'FieldtypeURLLanguage' => 'InputUrl',
        'FieldtypePage' => 'InputText',
        'FieldtypeImage' => 'FileUploadSingle',
        'FieldtypeCroppableImage3' => 'FileUploadSingle'
    ];

    /**
     * Create the password field including confirmation input and old password input
     * @param string|null $type - the type of form where the field will be added (profile or register)
     * @return void
     * @throws Exception
     */
    protected function createPass(string|null $type = null): void
    {
        // add password fields
        if ($type == 'input_profile') {
            // create fieldset start
            $pwfieldsetStart = new FieldsetOpen();
            $pwfieldsetStart->setLegend(__('Change password'));
            $this->add($pwfieldsetStart);

            // current password
            $oldPass = new InputPassword('oldpass');
            $oldPass->setLabel(__('Current password'));
            $oldPass->removeRule('required'); // will be changed to requiredWith afterwards
            // the stored password may have been set before the current password requirements were
            // configured, so it must not be checked against them - only against the user's password
            $oldPass->removeRule('meetsPasswordConditions');
            // required as soon as a new password has been entered: the new password field is
            // named "pass" - a wrong field name here made the old password optional, so anyone
            // with access to a logged-in session could set a new password
            $oldPass->setRule('requiredWith',
                $this->getID() . '-pass')->setCustomFieldName(__('Current password'));
            $oldPass->setRule('checkPasswordOfUser', $this->user);
            $oldPass->showPasswordToggle();
            $this->add($oldPass);

            // new password
            $newPass = new InputPassword('pass');
            $newPass->setLabel(__('New password'));
            // optional: the old password field is also used to confirm a change of the e-mail
            // address or the username, which must not force the user to set a new password
            $newPass->removeRule('required');
            $newPass->setCustomFieldName(__('New password'));
            $newPass->showPasswordToggle();
            $newPass->showPasswordRequirements();
            $this->add($newPass);

        } else {
            // password
            $pass = new Password('pass');
            $pass->showPasswordToggle();
            $pass->showPasswordRequirements();
            $this->add($pass);
        }

        // password confirmation
        $confirm_id = $this->getID() . '-pass';
        $passConfirm = new PasswordConfirmation('pass-confirm', $confirm_id);
        if ($type == 'input_profile') {
            // only required if a new password has been entered
            $passConfirm->removeRule('required');
            $passConfirm->setRule('requiredWith', $confirm_id);
        }
        // on the registration form the confirmation stays required - before, it was only required
        // together with an "oldpass" field, which does not exist there, so it could be left empty
        $passConfirm->showPasswordToggle();
        $this->add($passConfirm);
        // create the fieldset end
        if ($type == 'input_profile') {
            $pwfieldsetClose = new FieldsetClose();
            $this->add($pwfieldsetClose);
        }
    }

    /**
     * Create new email input field for registration and profile form
     * @return void
     * @throws WireException
     * @throws Exception
     */
    protected function createEmail(): void
    {
        // add the email field
        $email = new Email('email');
        $email->setRule('uniqueEmail');
        $email->setRule('required');

        if ($this->wire('user')->isLoggedIn()) {
            $email->setAttribute('value', $this->wire('user')->email);
        }
        $this->add($email);
    }

    /**
     * Create username field
     * @return void
     * @throws WireException
     * @throws Exception
     */
    protected function createUsername(): void
    {
        // add the username field
        $username = new Username('username');
        // a username of another user would make saving the user fail with an exception
        $username->setRule('uniqueUsername');
        if ($this->wire('user')->isLoggedIn()) {
            $username->setAttribute('value', $this->wire('user')->name);
        }
        $this->add($username);
    }

    /** CREATE SYSTEM FIELDS */

    /**
     * Create language select input field for changing user language
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    protected function createLanguage(): void
    {
        if ($this->wire('modules')->isInstalled('LanguageSupport')) {
            $language = new Language('language');

            //set stored user language as default value
            $user_language = $this->getSavedUserLanguage($this->user);
            $language->setFixedLanguageID($user_language->id);
            $this->add($language);
        }
    }

    /**
     * Create and/or add form fields to the form
     * @param string $needle - the name of the input fields should contain this word at the end
     * @param Form $form - the form element where the fields should be added
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    protected function createFormFields(string $needle, Form $form): void
    {
        $fields = $this->getFormFieldsSelected($needle);

        // These fields should not be created with the createFormField method because we create them manually
        $noCreation = ['pass', 'email', 'language', 'username'];

        foreach ($fields as $field) {
            if ($field === null) {
                continue; // a deleted field (logged in getFormFieldsSelected())
            }
            if ($field->name == 'title') {
                $name = 'username';
            } else {
                $name = $field->name;
            }
            if (in_array($name, $noCreation)) {
                $methodName = 'create' . ucfirst($name);
                $this->$methodName($needle);
            } else {
                $formField = $this->createFormField($field);
                if ($formField === null) {
                    // a field type without a matching FrontendForms class - adding null would
                    // end in a TypeError and make the whole page fail
                    $this->logSkippedFormField('The field "' . $field->name . '" (' . $field->type
                        . ') cannot be used in a frontend form and has been skipped.');
                    continue;
                }
                $form->add($formField);
            }
        }
    }

    /**
     * Write a log entry for a form field which has been skipped
     * @param string $message
     * @return void
     */
    protected function logSkippedFormField(string $message): void
    {
        $log = new WireLog();
        $log->save('form-fields', $message);
    }

    /**
     * Get all form fields which are selected in the module configuration
     * @param string $fieldName - the name of the field in the module configuration
     * @return array - returns array of field objects
     * @throws WireException
     * @throws WirePermissionException
     */
    public function getFormFieldsSelected(string $fieldName): array
    {
        $fields = $this->loginregisterConfig[$fieldName];
        $formFields = [];
        if ($fields) {
            foreach ($fields as $fieldId) {
                $field = $this->wire('fields')->get($fieldId);
                if (!$field) {
                    // the field has been deleted after it was selected in the module configuration
                    $this->logSkippedFormField('The field with the ID ' . $fieldId . ' selected in "' . $fieldName
                        . '" does not exist anymore and has been skipped.');
                    continue;
                }
                $formFields[] = $field;
            }
        }
        return $formFields; // returns an array of field objects
    }

    /**
     * Method to create a form field according to the settings in the backend
     * @param Field $fieldtype - a ProcessWire Fieldtype fe FieldtypePassword
     * @return InputFields|null - returns an object of the FrontendForm Class (fe InputPassword)
     * @throws WireException
     * @throws Exception
     */
    public function createFormField(Field $fieldtype): ?Inputfields
    {
        $fieldtypeName = ltrim(stristr((string)$fieldtype->type, 'Fieldtype'));

        if (array_key_exists($fieldtypeName, $this->linkingFieldTypes)) {
            $class = 'FrontendForms\\' . $this->linkingFieldTypes[$fieldtypeName];
            $field = new $class($fieldtype->name);

            // check if it is a profile image upload field
            if (($fieldtypeName == 'FieldtypeImage') || ($fieldtypeName == 'FieldtypeCroppableImage3')) {
                $this->image_field = $this->wire('fields')->get($field->getAttribute('name'));

                // add this field to the image fields array for later usage
                $this->image_fields[] = $field->getAttribute('name');

                // get allowed extensions from this input field and add it as a rule
                if ($this->image_field->get('extensions')) {
                    $ext = explode(' ', $this->image_field->get('extensions'));
                    // add additional validator for image files
                    $field->setRule('allowedFileExt', $ext);
                }

                // remove phpini max filesize validation depending on module configuration
                if ($this->loginregisterConfig['input_phpini']) {
                    $field->removeRule('phpIniUploadMaxFileSize');
                }
                // add max file size validator if max file size was set in the module config
                if ($this->loginregisterConfig['input_max_filesize'] > 0) {
                    $field->setRule('maxSingleFileSize', $this->loginregisterConfig['input_max_filesize'] * 1024);
                }

                // add JavaScript onchange attribute for the image preview to the field
                $on_change = $field->getAttribute('onchange');
                $field->setAttribute('onchange', 'FrontendLoginRegister.showPreview(event);' . $on_change);
                $preview = $this->createProfileImagePreview($field->getAttribute('name'));
                // Prepend to the field's outer wrapper, not the field itself: $field->prepend()
                // would insert the preview markup (image thumbnail + "remove image" checkbox)
                // inside the file input's own .uk-form-custom wrapper, where UIkit3 stretches
                // the (invisible) real <input type="file"> over its entire parent to make the
                // whole area clickable - covering the preview image and checkbox as a result.
                $field->getFieldWrapper()->prepend($preview);
            }

            $field->setLabel($fieldtype->label);
            // add stored values if a user is logged in
            if ($this->wire('user')->isLoggedin()) {
                $field_name = $fieldtype->name;
                $field->setAttribute('value', $this->wire('user')->$field_name);
            }
            if ($fieldtype->notes) {
                $field->setNotes($fieldtype->notes);
            }
            if ($fieldtype->description) {
                $field->setDescription($fieldtype->description);
            }
            // general rules
            if ($fieldtype->required) {
                $field->setRule('required')->setCustomFieldName($fieldtype->label);
            }
            return $field;
        }
        return null;
    }
}
