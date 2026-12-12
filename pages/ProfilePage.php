<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Class for creating showing a profile form in the members' area
 * Only for logged-in users to update their data
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: Profile.php
 * Created: 06.07.2022
 */

use Exception;
use FrontendForms\Button as Button;
use FrontendForms\Form;
use FrontendForms\InputPassword;
use FrontendForms\Link as Link;
use ProcessWire\WireException;
use ProcessWire\WireLog;
use ProcessWire\WirePermissionException;

class ProfilePage extends FrontendLoginRegisterPages
{
    // objects
    protected Link $deleteAccountLink; // link object for the delete link

    /**
     * Every form must have an ID, so let's add it via the constructor
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function __construct(string $id = 'profile-form')
    {
        parent::__construct($id);

        // if user is guest -> no need to be here -> let's redirect to the homepage
        $this->redirectToHomepage(true);

        // create instance of the deletion link
        $this->deleteAccountLink = new Link('deleteAccount');

        // default settings
        $this->setMinTime(3);
        $this->setMaxTime(3600);
        $this->useDoubleFormSubmissionCheck(false); // allow multiple submissions to change profile data
        $this->disableCaptcha(); // disable Captcha
        $this->setSubmitWithAjax($this->useAjax);

        // create all form fields depending on the settings in the backend
        $this->createFormFields('input_profile', $this);

        // changing the e-mail address or the username needs the current password too
        $this->addCurrentPasswordField();

        // Show or hide the display of the toggle checkbox next to password fields.
        // Guarded: unlike the registration form, including the password field in the profile
        // form is only recommended, not enforced (see FrontendLoginRegister::validateFormFields()
        // - a missing password field only triggers a warning there, not a blocking error), so
        // these fields may not exist and getFormelementByName() can return false.
        $passField = $this->getFormelementByName('pass');
        if ($passField) {
            $passField->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle']);
        }
        $passConfirmField = $this->getFormelementByName('pass-confirm');
        if ($passConfirmField) {
            $passConfirmField->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle']);
        }
        $oldPassField = $this->getFormelementByName('oldpass');
        if ($oldPassField) {
            $oldPassField->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle'])
                ->showPasswordRequirements(false);
        }

        // create and add the submission button to the form
        $button = new Button('submit');
        $button->setAttribute('value', $this->_('Update'));
        $this->add($button);

        // set language values on redirect if language field is present inside the form
        $language_field = $this->getFormelementByName('language');
        if ($language_field) {
            if ($this->wire('session')->get('language')) {
                $language_field->setDefaultValue($this->wire('session')->get('language'));
                $this->wire('session')->remove('language');
            } else {
                // needed to display the correct language value in lang select after refresh
                $language_field->setDefaultValue((string)$this->user->language->id);
            }
        }

        $this->setUploadPath($this->profileImageTempDirPath());
    }

    /**
     * Method to create a link to delete the account
     * @return Link
     * @throws WireException
     */
    public function ___deleteAccountLink(): Link
    {
        $this->deleteAccountLink->setPageLink($this->wire('pages')->get('template=fl_deleterequestpage'))->setLinkText($this->_('Delete account'));
        $this->deleteAccountLink->wrap();
        return $this->deleteAccountLink;
    }

    /**
     * Return the rendered form markup
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function __toString(): string
    {
        return $this->render();
    }

    /**
     * Add an input for the current password, if the form contains the e-mail or the username field
     * but no password fields (the "Current password" field of the password fields is used otherwise)
     * @return void
     * @throws Exception
     */
    protected function addCurrentPasswordField(): void
    {
        if ($this->getFormelementByName('oldpass')) {
            return;
        }
        if (!$this->getFormelementByName('email') && !$this->getFormelementByName('username')) {
            return;
        }
        $currentPass = new InputPassword('oldpass');
        $currentPass->setLabel($this->_('Current password'));
        $currentPass->setDescription($this->_('Only needed to change your e-mail address or your username.'));
        $currentPass->removeRule('required');
        // the stored password may not meet the current password requirements
        $currentPass->removeRule('meetsPasswordConditions');
        $currentPass->setRule('checkPasswordOfUser', $this->user);
        $this->add($currentPass);
    }

    /**
     * Get a submitted (raw) value of a field of this form
     * @param string $name - the name of the field without the form id
     * @return string|null - null if the field was not submitted
     * @throws WireException
     */
    protected function submittedValue(string $name): ?string
    {
        $value = $this->wire('input')->post($this->getID() . '-' . $name);
        return is_string($value) ? $value : null;
    }

    /**
     * Check if the e-mail address or the username was changed inside the submitted form
     * @return bool
     * @throws WireException
     */
    protected function accountDataChangeSubmitted(): bool
    {
        if ($this->getFormelementByName('email')) {
            $email = $this->submittedValue('email');
            if ($email !== null && strcasecmp(trim($email), (string)$this->user->email) !== 0) {
                return true;
            }
        }
        if ($this->getFormelementByName('username')) {
            $username = $this->submittedValue('username');
            if ($username !== null && $this->wire('sanitizer')->pageName(trim($username)) !== $this->user->name) {
                return true;
            }
        }
        return false;
    }

    /**
     * Make the current password required, if the e-mail address or the username should be changed
     * Otherwise, anyone with access to a logged-in session could change the e-mail address and take
     * over the account by requesting new login data afterward.
     * Must run before isValid().
     * @return void
     * @throws WireException
     */
    protected function requireCurrentPasswordForAccountDataChanges(): void
    {
        $currentPass = $this->getFormelementByName('oldpass');
        if (!$currentPass || !$this->accountDataChangeSubmitted()) {
            return;
        }
        $currentPass->setRule('required')
            ->setCustomMessage($this->_('Please enter your current password to change your e-mail address or your username.'));
    }

    /**
     * Save the user and write a log entry if it fails (fe username or e-mail address in use)
     * @return bool
     */
    protected function saveUser(): bool
    {
        try {
            return (bool)$this->user->save();
        } catch (Exception $e) {
            $log = new WireLog();
            $log->save('profile', 'Saving the profile of user ' . $this->user->id . ' failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Redirect after a successful saving process (extracted to be replaceable in tests)
     * @param string $url
     * @return void
     * @throws WireException
     */
    protected function redirectAfterSaving(string $url): void
    {
        $this->wire('session')->redirect($url);
    }

    /**
     * Inform the user via the old e-mail address that the e-mail address of the account has been
     * changed - so the owner of the account notices if someone else has changed it
     * A failing mail must not stop the saving process, so it is only written to the log.
     * @param string $oldEmail
     * @param string $newEmail
     * @return bool - true if the mail has been sent
     */
    protected function sendEmailChangedMail(string $oldEmail, string $newEmail): bool
    {
        try {
            $this->createGeneralPlaceholders();
            $m = $this->newMailInstance($this->loginregisterConfig['input_mailmodule']);
            $m->to($oldEmail);
            $this->setSenderEmail($m);
            $this->setSenderName($m);
            $m->subject($this->_('Your e-mail address has been changed'));
            $m->title($this->_('Your e-mail address has been changed'));

            $sanitizer = $this->wire('sanitizer');
            $body = '<p>' . sprintf(
                    $this->_('The e-mail address of your account "%1$s" has been changed to %2$s.'),
                    $sanitizer->entities((string)$this->user->name),
                    $sanitizer->entities($newEmail)
                ) . '</p>';
            $body .= '<p>' . $this->_('If you have not changed it yourself, please contact us as soon as possible, because someone else may have access to your account.') . '</p>';
            $body .= $this->generateNoReplyText();

            Form::setBody($m, $body, $this->loginregisterConfig['input_mailmodule']);
            $m->mailTemplate($this->loginregisterConfig['input_emailTemplate']);
            $sent = (bool)$m->send();
        } catch (Exception $e) {
            $sent = false;
        }
        if (!$sent) {
            $log = new WireLog();
            $log->save('profile', 'The e-mail change notification for user ' . $this->user->id . ' could not be sent.');
        }
        return $sent;
    }

    /**
     * Render the form and save the user data
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function render(): string
    {
        $content = '';
        if (!$this->getSubmitWithAjax()) {
            $content .= $this->prependBody();
        }
        // Show the link for account deletion, if enabled in the settings
        if ($this->loginregisterConfig['input_deleteProfile']) {
            $this->add($this->deleteAccountLink());
        }

        $this->requireCurrentPasswordForAccountDataChanges();

        if ($this->isValid()) {
            // grab the user language id before the saving process on multi-language site
            $old_user_lang = $this->user->language ? $this->user->language->id : 0;
            $old_email = (string)$this->user->email;

            // save an uploaded profile image to the given user
            $this->saveProfileImage($this->user);

            // set the form field values to the user object
            $this->setFormFieldValues($this->user);

            if ($this->saveUser()) {
                if ($old_email !== '' && strcasecmp($old_email, (string)$this->user->email) !== 0) {
                    $this->sendEmailChangedMail($old_email, (string)$this->user->email);
                }
                $this->wire('session')->set('valid', '1');
                // check if the site is multilingual
                if ($this->wire('languages') && count($this->wire('languages')) > 1) {
                    if ($old_user_lang != $this->user->language->id) {
                        $this->wire('session')->set('language', (string)$this->user->language->id);
                        // redirect to the local page with the new language
                        $this->redirectAfterSaving($this->wire('pages')->get($this->wire->page->id)->localUrl($this->wire('user')->language) . $this->segments);
                        return '';
                    }
                }
                // redirect to the page -> necessary to show new uploaded image
                $this->redirectAfterSaving($this->wire('page')->url . $this->segments);
                return '';
            } else {
                $this->savingUserProblemAlert();
            }
            $this->user->of(true); // set user to true again

            // clear all password fields (guarded - see the constructor for why these fields can be absent)
            $oldPassField = $this->getFormelementByName('oldpass');
            if ($oldPassField) {
                $oldPassField->setAttribute('value', '');
            }
            $passField = $this->getFormelementByName('pass');
            if ($passField) {
                $passField->setAttribute('value', '');
            }
            $passConfirmField = $this->getFormelementByName('pass-confirm');
            if ($passConfirmField) {
                $passConfirmField->setAttribute('value', '');
            }
        } else {
            if ($this->getSubmitWithAjax()) {
                $content .= $this->prependBody();
            }
        }

        if ($this->wire('session')->get('valid')) {
            $this->setAlert('alert_successClass', $this->_('Your profile data have been updated successfully.'));
            $this->wire('session')->remove('valid');
        }

        // render the form on the frontend
        return $content . parent::render();
    }
}
