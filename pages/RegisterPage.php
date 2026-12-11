<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Class for creating a simple register form with at least username/email and password.
 * Can contain more fields if they were set in the backend config.
 * Sends an email with an activation link to the user
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: RegisterPage.php
 * Created: 06.07.2022
 */

use Exception;
use FrontendForms\Button as Button;
use FrontendForms\Privacy as Privacy;
use FrontendForms\PrivacyText as PrivacyText;
use ProcessWire\TfaEmail;
use ProcessWire\User;
use ProcessWire\WireException;
use ProcessWire\WireLog;
use ProcessWire\WirePermissionException;

class RegisterPage extends FrontendLoginRegisterPages
{
    protected Privacy $privacy; // the privacy field object with the checkbox
    protected PrivacyText $privacyText; // the privacy hint text only

    /**
     * Every form must have an ID, so let's add it via the constructor
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function __construct(string $id = 'register-form')
    {
        parent::__construct($id);

        // if a user is logged in -> no need to be here -> let's redirect to the homepage
        $this->redirectToHomepage();

        // set default form values
        $this->setMaxAttempts(5);
        $this->setMinTime(3);
        $this->setMaxTime(3600);
        $this->setSubmitWithAjax($this->useAjax);

        // create privacy objects and add them to the form object
        $this->privacy = new Privacy('privacy');
        $this->add($this->privacy);
        $this->privacyText = new PrivacyText('privacy-text');
        $this->add($this->privacyText);

        // add the various form fields dynamically depending on the settings in the backend
        $this->createFormFields('input_registration', $this);

        // Show or hide the display of the toggle checkbox next to password fields. Unlike the
        // profile form, the password field is mandatory for the registration form (enforced by
        // FrontendLoginRegister::validateFormFields(), which blocks saving the module config
        // without it), so the elements are guaranteed to exist here.
        $this->getFormelementByName('pass')->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle']);
        $this->getFormelementByName('pass-confirm')->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle']);

        // add the button
        $button = new Button('submit');
        $button->setAttribute('value', $this->_('Register'));
        $this->add($button);

        $this->setUploadPath($this->profileImageTempDirPath());
    }

    /**
     * Return the rendered form markup
     * @return string
     * @throws \DOMException
     * @throws \ProcessWire\WireException
     * @throws \ProcessWire\WirePermissionException
     */
    public function __toString(): string
    {
        return $this->render();
    }

    /**
     * Method to check if activation code is still stored inside the db by a given email address
     * @param string $email
     * @return User|null
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function getUserByActivationCode(string $email): User|null
    {
        $user = $this->wire('users')->get('email=' . $this->wire('sanitizer')->selectorValue($email));
        // check if the activation code exists
        if (($user->id > 0) && ($user->fl_activation)) {
            return $user;
        }
        return null;
    }

    /**
     * Create the new user from the submitted values, save it and send the activation mail
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     * @throws \DOMException
     */
    protected function processRegistration(): void
    {
        $activationCode = $this->createQueryCode(); // create the activation code

        // create a new user
        $newUser = new User();
        $newUser->of(false);

        // set page language as default user language if language support is enabled
        if ($this->wire('modules')->isInstalled('LanguageSupport')) {
            $newUser->setLanguage($this->user->language);
        }

        // set values for all fields inside the form
        $this->setFormFieldValues($newUser);

        // save the activation code
        $newUser->fl_activation = $activationCode;

        // add all roles depending on configuration settings to the new user
        foreach ($this->loginregisterConfig['input_roles'] as $role) {
            $newUser->addRole($role);
        }

        if (!$this->saveNewUser($newUser)) {
            $this->savingUserProblemAlert();
            $newUser->of(true);
            return;
        }

        // save uploaded profile image
        $this->saveProfileImage($newUser, 'register-form');

        // if TFA email is enabled - add it to the user
        if (($this->loginregisterConfig['input_tfa']) && ($this->wire('modules')->isInstalled('TfaEmail'))) {
            $tfa = new TfaEmail();
            $tfa->autoEnableUser($newUser);
        }

        if ($this->sendActivationMail($newUser)) {
            // add additional texts for the success alert
            $noEmailText = $this->_('If you do not see the email in a few minutes, check your “junk mail” folder or “spam” folder.');
            $registerNewText = $this->_('If you still have not received an email, please fill out the registration form again to receive a new activation link.');

            $successMsg = $this->_('Your account has been created successfully. To activate your account, please follow the instructions inside the mail that has been sent to you.');
            $this->getAlert()->setText($successMsg . '<br>' . $noEmailText . '<br>' . $registerNewText);
        } else {
            // output an error message that the mail could not be sent
            $this->generateEmailSentErrorAlert();
        }
        $newUser->of(true);
    }

    /**
     * Save the new user and write a log entry if it fails (fe two registrations with the same
     * e-mail address at the same time)
     * @param User $newUser
     * @return bool
     */
    protected function saveNewUser(User $newUser): bool
    {
        try {
            return (bool)$newUser->save();
        } catch (Exception $e) {
            $log = new WireLog();
            $log->save('registration', 'Saving a new user failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Send the mail with the activation link in the language of the new user
     * The language of the visitor is restored afterward - even if the mail module throws an exception.
     * @param User $newUser
     * @return bool - true if the mail has been sent
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function sendActivationMail(User $newUser): bool
    {
        $languageSupport = $this->wire('modules')->isInstalled('LanguageSupport');
        try {
            if ($languageSupport) {
                // get the ID of the user language as stored inside the db
                $this->stored_user_lang = $this->getSavedUserLanguage($newUser);

                // Change the language on $this->user, NOT on $newUser. This looks backwards, but
                // $this->user is the actual current-visitor User object (see
                // Form::initUserAndLanguage(): $this->user = $this->wire('user')), and
                // ProcessWire's _() translation calls further down (subject, title) resolve
                // against wire('user')->language - not against an arbitrary other User object
                // like $newUser.
                $this->user->setLanguage($this->stored_user_lang);
            }

            // add placeholders !!important!!
            $this->createGeneralPlaceholders();

            return $this->sendLocalizedMail(
                $newUser,
                'input_activationtext',
                [
                    'currentdatetimevalue' => $this->wire('datetime')->date($this->getDateFormat($newUser), time()),
                    'verificationlink' => $this->createActivationLink($newUser),
                    'notregisteredlink' => $this->createNotRegisteredLink($newUser),
                ],
                $this->_('Action required to activate your account'),
                $this->_('Please click the link to verify your registration')
            );
        } finally {
            if ($languageSupport) {
                // set back the language to the site language
                $this->user->setLanguage($this->site_language_id);
            }
        }
    }

    /**
     * Remind the owner of a not activated account, who has filled out the registration form again
     * At most one reminder mail per LoginPage::MAIL_COOLDOWN (shared with the login page) -
     * otherwise anyone could flood the mailbox of this address by submitting the form again and
     * again (the max attempts of the form are bound to the session, a new session resets them).
     * Within the cooldown the same message is shown, but no mail is sent.
     * @param User $user
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function remindUnactivatedUser(User $user): void
    {
        if (!$this->mailCooldownActive($user, 'reminder')) {
            if (!$this->sendReminderMail($user)) {
                return;
            }
            $this->startMailCooldown($user, 'reminder', LoginPage::MAIL_COOLDOWN);
        }
        // overwrite alert message
        $this->setAlert('alert_warningClass', $this->_('It seems that you have already registered before but have forgotten to activate your account. To activate your account, please follow the instructions inside the mail that have been sent to you.'));
        // do not display the form
        $this->showForm = false;
    }

    /**
     * Render the form
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     * @throws \DOMException
     */
    public function render(): string
    {
        $content = '';
        if (!$this->getSubmitWithAjax()) {
            $content .= $this->prependBody();
        }
        // add privacy notice if set
        $privacyType = 1;
        if (array_key_exists('input_privacy', $this->loginregisterConfig)) {
            $privacyType = (int)$this->loginregisterConfig['input_privacy'];
        }

        // create and add the privacy notice type
        switch ($privacyType) {
            case(1): // checkbox has been selected
                // remove PrivacyText element
                $this->remove($this->privacyText);
                break;
            case(2): // text only has been selected
                // remove Privacy element
                $this->remove($this->privacy);
                break;
            default: // show none of them has been selected
                // remove both
                $this->remove($this->privacyText);
                $this->remove($this->privacy);
        }

        if ($this->isValid()) {
            $this->processRegistration();
        } else {
            // the form is not valid, so check if email address exists but is not verified
            // or in other words: check if user has been registered twice and has not confirmed his first registration
            $email_field_name = $this->getAttribute('id') . '-email';

            // check if there is an error inside the email field
            if (array_key_exists($email_field_name, $this->formErrors)) {
                $email = $this->getValue($email_field_name);

                // run only if an email address was entered
                if ($email) {
                    // get the user
                    $user = $this->getUserByActivationCode($email);
                    if (!is_null($user)) {
                        $this->remindUnactivatedUser($user);
                    }
                }
            }
            if ($this->getSubmitWithAjax()) {
                $content .= $this->prependBody();
            }
        }
        // render the form on the frontend
        return $content . parent::render();
    }
}
