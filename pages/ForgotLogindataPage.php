<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Form to request your login data, if you have forgotten it
 * Sends an email with a link to create a new password if the account is verified or
 * sends an email with an activation link if the account is not verified till now.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: ForgotLogindataPage.php
 * Created: 06.07.2022
 */

use Exception;
use FrontendForms\Button as Button;
use FrontendForms\Email as Email;
use ProcessWire\User;
use ProcessWire\WireException;
use ProcessWire\WireLog;
use ProcessWire\WirePermissionException;

class ForgotLogindataPage extends FrontendLoginRegisterPages
{
    /**
     * Number of seconds after a recovery or reminder mail, in which no further mail is sent to the same account
     */
    public const MAIL_COOLDOWN = 300;

    /**
     * Every form must have an ID, so let's add it via the constructor
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function __construct(string $id = 'forgotlogindata-form')
    {
        parent::__construct($id);

        // if a user is logged in -> no need to be here -> let's redirect to the homepage
        $this->redirectToHomepage();

        // default settings
        $this->setMaxAttempts(5);
        $this->setMinTime(2);
        $this->setMaxTime(600);
        $this->setSuccessMsg($this->_('If the email address supplied was found, an email with further instructions will be sent to you. Please check your email account within the next few minutes, including any junk or spam folders.'));
        $this->setSubmitWithAjax($this->useAjax);

        // email field
        $email = new Email('email');
        $email->setRule('required');
        $this->add($email);

        // button object
        $button = new Button('submit');
        $buttonText = $this->_('Recover password');
        // change button text if username is used to log in
        if ($this->loginregisterConfig['input_selectlogin'] == 'username') {
            $buttonText = $this->_('Request login data');
        }
        $button->setAttribute('value', $buttonText);
        $this->add($button);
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
     * Render the form
     * @return string
     * @throws \DOMException
     * @throws \ProcessWire\WireException
     * @throws \ProcessWire\WirePermissionException
     */
    public function render(): string
    {
        $content = '';
        if (!$this->getSubmitWithAjax()) {
            $content .= $this->prependBody();
        }

        if ($this->isValid()) {
            // get the user by email
            $user = $this->wire('users')->get(
                'email=' . $this->wire('sanitizer')->selectorValue($this->getValue('email'))
            ); // get the user object

            // send only an email if the email address is stored in the database - the visitor always
            // sees the same neutral success message, so this page does not reveal whether an email
            // address is registered or not
            if ($user->id != 0) {
                $this->processRecoveryRequest($user);
            }
        } else {
            if ($this->getSubmitWithAjax()) {
                $content .= $this->prependBody();
            }
        }
        // render the form on the frontend
        return $content . parent::render();
    }

    /**
     * Send the recovery mail (or the activation reminder for a not activated account) to the user
     * Nothing is shown to the visitor here - problems are written to the log only, so the answer of
     * the page is the same for registered and not registered email addresses.
     * @param User $user
     * @return bool - true if a mail has been sent
     * @throws WireException
     * @throws WirePermissionException
     * @throws \DOMException
     */
    protected function processRecoveryRequest(User $user): bool
    {
        // only one mail per account within MAIL_COOLDOWN - otherwise anybody could flood the mailbox
        // of a registered user, and every request would invalidate the link of the previous mail
        if ($this->recoveryMailCooldownActive($user)) {
            return false;
        }
        $this->startRecoveryMailCooldown($user);

        // check if the account was activated or not
        if ($user->fl_activation) {
            // user has not activated his account till now - send a reminder email to activate the account
            // (sendReminderMail() switches to the stored user language and back on its own)
            $sent = $this->sendReminderMail($user);
            if (!$sent) {
                $this->logRecoveryProblem('Could not send the activation reminder to user ID ' . $user->id);
            }
            return $sent;
        }

        // store the recovery code first: if the mail was sent before and saving failed, the user
        // would get a link which does not work
        // only the hash of the code is stored - the link in the mail contains the code itself
        $recoveryCode = $this->createQueryCode();
        if (!$this->storeRecoveryCode($user, TextHelper::hashCode($recoveryCode), time())) {
            $this->logRecoveryProblem('Could not store the recovery code for user ID ' . $user->id);
            return false;
        }

        if ($this->wire('modules')->isInstalled('LanguageSupport')) {
            // get the ID of the user language as stored inside the db
            $this->stored_user_lang = $this->getSavedUserLanguage($user);

            // Change the language on $this->user, NOT on $user (the account the mail is being
            // sent to). This looks backwards, but $this->user is the actual current-visitor
            // User object (see Form::initUserAndLanguage(): $this->user = $this->wire('user')),
            // and ProcessWire's _() translation calls used further down (subject, title)
            // resolve against wire('user')->language - not against an arbitrary other User
            // object like $user.
            $this->user->setLanguage($this->stored_user_lang);
        }

        try {
            // add placeholders !!important!!
            $this->createGeneralPlaceholders();

            // email the user in his stored user language, which contains a link to set new login data
            if ($this->loginregisterConfig['input_selectlogin'] == 'username') {
                $requestText = $this->_('the login data (password and/or username)');
                $resetText = $this->_('the login data');
            } else {
                $requestText = $this->_('the password');
                $resetText = $this->_('the password');
            }

            $mail_sent = $this->sendLocalizedMail(
                $user,
                'input_passwordforgottentext',
                [
                    'logindata' => $requestText,
                    'resettext' => $resetText,
                    'recoverPasswordlink' => $this->createCodeLink('fl_recoverylogindatapage', $recoveryCode),
                ],
                sprintf($this->_('Action required to reset your %s'), $resetText),
                sprintf($this->_('Create a new %s'), $requestText)
            );
        } finally {
            // set the language on $this->user (see the comment above) back to the site language -
            // also if sending the mail threw an exception
            if ($this->wire('modules')->isInstalled('LanguageSupport')) {
                $this->user->setLanguage($this->site_language_id);
            }
        }

        if (!$mail_sent) {
            // the link has not been sent - remove the stored code again
            $this->storeRecoveryCode($user, '', '');
            $this->logRecoveryProblem('Could not send the recovery mail to user ID ' . $user->id);
            return false;
        }
        return true;
    }

    /**
     * Store the recovery code and its timestamp on the user
     * @param User $user
     * @param string $code
     * @param int|string $timestamp
     * @return bool - true if the user has been saved
     */
    protected function storeRecoveryCode(User $user, string $code, int|string $timestamp): bool
    {
        $user->of(false);
        $user->fl_recoverylogindata = $code; // save the code in the db
        $user->fl_recoverylogindatadatetime = $timestamp; // save the datetime string in the db
        $saved = (bool)$user->save();
        $user->of(true);
        return $saved;
    }

    /**
     * Check if a recovery/reminder mail has been sent to this account within MAIL_COOLDOWN
     * Stored per account in the database (WireCache), so a new session does not reset it
     * @param User $user
     * @return bool
     * @throws WireException
     */
    protected function recoveryMailCooldownActive(User $user): bool
    {
        return $this->wire('cache')->get(self::recoveryMailCooldownCacheName($user)) !== null;
    }

    /**
     * Start the cooldown for recovery/reminder mails of this account
     * @param User $user
     * @return void
     * @throws WireException
     */
    protected function startRecoveryMailCooldown(User $user): void
    {
        $this->wire('cache')->save(self::recoveryMailCooldownCacheName($user), time(), self::MAIL_COOLDOWN);
    }

    /**
     * Name of the cache entry holding the mail cooldown of an account
     * @param User $user
     * @return string
     */
    public static function recoveryMailCooldownCacheName(User $user): string
    {
        return 'flr-recovery-mail-cooldown-' . $user->id;
    }

    /**
     * Write a problem of the recovery process to the log instead of showing it to the visitor
     * @param string $message
     * @return void
     */
    protected function logRecoveryProblem(string $message): void
    {
        $log = new WireLog();
        $log->save('login-data-recovery', $message);
    }
}
