<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Class for a form to change the password if you have forgotten it
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: RecoveryLogindataPage.php
 * Created: 06.07.2022
 */

use Exception;
use FrontendForms\Button as Button;
use FrontendForms\Link;
use FrontendForms\Password as Password;
use FrontendForms\PasswordConfirmation as PasswordConfirmation;
use FrontendForms\Username as Username;
use ProcessWire\WireException;
use ProcessWire\WireLog;
use ProcessWire\WirePermissionException;

class RecoveryLogindataPage extends FrontendLoginRegisterPages
{
    /**
     * Number of seconds a recovery link is valid
     */
    public const RECOVERY_LINK_LIFETIME = 3600;

    protected bool $recoveryAllowed = false; // true only if the form has been built for a valid code

    /**
     * Every form must have an ID, so let's add it via the constructor
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function __construct(string $id = 'recoverylogindata-form')
    {
        parent::__construct($id);

        // if a user is logged in -> no need to be here -> let's redirect to the homepage
        $this->redirectToHomepage();

        // check if recovery get parameter exists
        $this->checkForQueryString('recoverylogindatacode');

        $this->initRecoveryForm();
    }

    /**
     * Check the recovery code and build the form for the new login data
     *
     * The form is only built if a user with this code exists and the code has not expired. In
     * every other case $recoveryAllowed stays false, and render() must not process a submission -
     * otherwise a submitted form would save the new password (and username) on the current
     * visitor, which is the guest user.
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    protected function initRecoveryForm(): void
    {
        $this->recoveryAllowed = false;

        // the code is part of the URL: never send it to other websites via the referer
        $this->sendHeader('Referrer-Policy: no-referrer');

        // check if user with this recovery code exists in the database - sets the user property
        if (!$this->checkForUser('recoverylogindatacode')) {
            return;
        }

        // the recovery link is only valid for a limited time
        if ($this->recoveryLinkExpired()) {
            $this->clearRecoveryCode();
            $this->setAlert('alert_dangerClass', $this->recoveryLinkExpiredText());
            $this->showForm = false;
            return;
        }

        // default settings
        $this->setMaxAttempts(5);
        $this->setMinTime(3); // 3 seconds
        $this->setMaxTime(600); // 10 minutes
        $this->setAttribute('action', $this->wire('page')->url . '?recoverylogindatacode=' . $this->queryString);
        $this->setSubmitWithAjax($this->useAjax);

        // create the success message and add username field depending on the login type (username/password or email/password)
        if ($this->loginregisterConfig['input_selectlogin'] == 'username') {
            $successMsg = $this->_('Your new login data have been saved. You can now log into your account.');

            // username (show only if username and password are selected as login data)
            $usernameText = '<p>' . $this->_('If you have forgotten your username too, you can enter a new one here. Otherwise, let this field empty and fill out only the password fields.') . '</p>';
            // sanitizers added: pageName, text
            // validation rules added: usernamesyntax, uniqueusername
            $username = new Username('username');
            // optional: the field stays empty if only the password should be changed
            $username->removeRule('required');
            // a username of another user would make saving the user fail with an exception
            $username->setRule('uniqueUsername');
            $username->getFieldWrapper()->prepend($usernameText);
            $this->add($username);
        } else {
            $successMsg = $this->_('Your new password has been saved, and you can log in into your account now.');
        }
        $this->setSuccessMsg($successMsg . ' ' . $this->loginLink()->render());

        // pass
        // sanitizers added: text
        // validation rules added: meetsPasswordConditions, required, safePassword
        $pass = new Password('password');
        $pass->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle']);
        $pass->showPasswordRequirements(); // show the conditions for the password
        $this->add($pass);

        // password confirmation
        // sanitizers added: text
        // validation rules added: meetsPasswordConditions, required, equals
        $passwordConfirm = new PasswordConfirmation('password-confirm', $this->getID() . '-password');
        $passwordConfirm->showPasswordToggle()->setLabel($this->_('Show password confirmation'));
        $this->add($passwordConfirm);

        $button = new Button('submit');
        $buttonText = $this->_('Save new password');
        if ($this->loginregisterConfig['input_selectlogin'] == 'username') {
            $buttonText = $this->_('Save new login data');
        }
        $button->setAttribute('value', $buttonText);
        $this->add($button);

        $this->recoveryAllowed = true;
    }

    /**
     * Send an HTTP header (extracted to be replaceable in tests)
     * @param string $header
     * @return void
     */
    protected function sendHeader(string $header): void
    {
        if (!headers_sent()) {
            header($header);
        }
    }

    /**
     * Only the hash of the recovery code is stored in the database
     * @param string $code
     * @return string
     */
    protected function storedCodeValue(string $code): string
    {
        return TextHelper::hashCode($code);
    }

    /**
     * Unlock the account after the login data have been recovered
     * The recovery link has been sent to the e-mail address of the account, so the visitor is the
     * owner of the account - an account locked after too many failed logins would otherwise stay
     * locked with the new password too. Called before the user is saved.
     * @return void
     */
    protected function unlockRecoveredAccount(): void
    {
        $this->user->fl_unlockaccount = ''; // remove the lock code
    }

    /**
     * Reset the failed logins counter of the account after the login data have been saved
     * @return void
     * @throws WireException
     */
    protected function resetFailedLoginsOfRecoveredAccount(): void
    {
        $this->wire('cache')->delete(LoginPage::failedLoginsCacheName($this->user));
    }

    /**
     * Check if the recovery link of the found user has expired
     * @return bool
     */
    protected function recoveryLinkExpired(): bool
    {
        $created = (int)$this->user->getUnformatted('fl_recoverylogindatadatetime');
        return (time() - $created) > self::RECOVERY_LINK_LIFETIME;
    }

    /**
     * Remove the recovery code and its timestamp from the found user
     * @return bool - true if the user has been saved
     */
    protected function clearRecoveryCode(): bool
    {
        $this->user->setOutputFormatting(false);
        $this->user->fl_recoverylogindata = '';
        $this->user->fl_recoverylogindatadatetime = '';
        $saved = (bool)$this->user->save();
        $this->user->setOutputFormatting();
        return $saved;
    }

    /**
     * The text shown if the recovery link has expired
     * @return string
     * @throws WireException
     */
    protected function recoveryLinkExpiredText(): string
    {
        $link = new Link('forgot-logindata');
        $link->setPageLink($this->wire('pages')->get('template=fl_forgotlogindatapage'));
        $link->setLinkText($this->_('Request a new link'));
        return sprintf(
            $this->_('Sorry, but this link has expired. It was only valid for one hour. %s'),
            $link->render()
        );
    }

    /**
     * Get the submitted (raw) username
     * @return string|null - null if no username was submitted
     * @throws WireException
     */
    protected function submittedUsername(): ?string
    {
        $value = $this->wire('input')->post($this->getID() . '-username');
        return is_string($value) ? $value : null;
    }

    /**
     * Allow the user to enter the own current username
     * The visitor is not logged in, so the uniqueUsername rule would reject the own username as
     * already in use. Must run before isValid().
     * @return void
     * @throws WireException
     */
    protected function allowOwnUsername(): void
    {
        $username = $this->getFormelementByName('username');
        $submitted = $this->submittedUsername();
        if (!$username || $submitted === null) {
            return;
        }
        if ($this->wire('sanitizer')->pageName(trim($submitted)) === $this->user->name) {
            $username->removeRule('uniqueUsername');
        }
    }

    /**
     * Save the user and write a log entry if it fails (fe username in use)
     * @return bool
     */
    protected function saveUser(): bool
    {
        try {
            return (bool)$this->user->save();
        } catch (Exception $e) {
            $log = new WireLog();
            $log->save('login-data-recovery', 'Saving the new login data of user ' . $this->user->id . ' failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Return the rendered form markup
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     */
    public function __toString(): string
    {
        return $this->render();
    }

    /**
     * Render the form
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     */
    public function render(): string
    {
        $content = '';
        if (!$this->getSubmitWithAjax()) {
            $content .= $this->prependBody();
        }
        // no form has been built (unknown or expired code): never process a submission and output
        // the alert directly - Form::render() only outputs the alert box if the form contains a button
        if (!$this->recoveryAllowed) {
            return $content . $this->getAlert()->render();
        }

        $this->allowOwnUsername();

        // defense in depth: never save new login data on the guest user
        if ($this->isValid() && $this->user->id && !$this->user->isGuest()) {
            // grab the user and store the new password
            $this->user->setOutputFormatting(false);
            $this->user->fl_recoverylogindata = ''; // delete the recovery code
            $this->user->fl_recoverylogindatadatetime = ''; // delete the recovery code time stamp
            // save username only if the value is present
            if (($this->loginregisterConfig['input_selectlogin'] == 'username') && ($this->getValue('username'))) {
                $this->user->name = $this->getValue('username');
            }
            $this->user->pass = $this->getValue('password');
            $this->unlockRecoveredAccount();
            if ($this->saveUser()) {
                $this->resetFailedLoginsOfRecoveredAccount();
            } else {
                // the form's success message (see setSuccessMsg() in the constructor) is displayed
                // regardless of whether the save below actually succeeds, so warn the visitor
                // explicitly if it did not
                $this->savingUserProblemAlert();
            }
            $this->user->setOutputFormatting();
        } else {
            if ($this->getSubmitWithAjax()) {
                $content .= $this->prependBody();
            }
        }

        // render the form on the frontend
        return $content . parent::render();
    }
}
