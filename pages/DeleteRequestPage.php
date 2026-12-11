<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Class for requesting a deletion link for the user account
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: DeleteRequestPage.php
 * Created: 06.07.2022
 */

use Exception;
use FrontendForms\Email;
use FrontendForms\Button as Button;
use FrontendForms\Password as Password;
use ProcessWire\User;
use ProcessWire\WireException;
use ProcessWire\WirePermissionException;

class DeleteRequestPage extends FrontendLoginRegisterPages
{
    /**
     * Max. number of deletion requests with a wrong password per account within FAILED_DELETION_REQUESTS_PERIOD
     */
    public const MAX_FAILED_DELETION_REQUESTS = 5;

    /**
     * Number of seconds failed deletion requests are counted (and the account stays blocked)
     */
    public const FAILED_DELETION_REQUESTS_PERIOD = 3600;

    protected bool $superuserBlocked = false; // true if a logged-in superuser opened this page

    /**
     * Every form must have an ID, so let's add it via the constructor
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function __construct(string $id = 'deleteaccount-form')
    {
        parent::__construct($id);

        // redirect visitors who are not allowed to use this page to the homepage:
        // everybody if account deletion is disabled, guests if the page is not publicly reachable
        if (ModuleConfigHelper::deletionRequestRedirectRequired(
            (bool)$this->loginregisterConfig['input_deleteProfile'],
            (bool)$this->loginregisterConfig['input_publicDeletion'],
            $this->user->isLoggedin()
        )) {
            $this->wire('session')->redirect($this->homepageUrl());
        }

        // superusers must not delete their own account on the frontend (see accountDeletionForbidden())
        if ($this->user->isLoggedin() && $this->accountDeletionForbidden($this->user)) {
            $this->setAlert('alert_dangerClass', $this->superuserDeletionText());
            $this->showForm = false;
            $this->superuserBlocked = true;
            return;
        }

        // default settings
        $this->setMaxAttempts(5);
        $this->setMinTime(2);
        $this->setMaxTime(3600);
        $this->setSuccessMsg($this->_('A link to complete your account deletion has been sent to your email address.'));
        $this->setSubmitWithAjax($this->useAjax);
        // disable CAPTCHA if user is logged in
        if ($this->user->isLoggedin()) {
            $this->disableCaptcha();
        }

        // show email field only if a user is not logged in and the deletion page is publicly reachable
        if ($this->loginregisterConfig['input_publicDeletion'] && (!$this->user->isLoggedin())) {
            // user email field
            $email = new Email('email');
            $email->setRule('required');
            $this->add($email);
        }

        // password field
        // sanitizers added: text
        // validation rules added: required, checkPasswordOfUser
        $pass = new Password('pass');

        // remove unnecessary validation rules
        $pass->removeRule('safePassword');
        $pass->removeRule('meetsPasswordConditions');

        // remove password requirement text on this form
        $pass->showPasswordRequirements(false);

        // check for password and email match
        if ($this->loginregisterConfig['input_publicDeletion'] && (!$this->user->isLoggedin())) {
            $pass->setRule('matchEmail', 'email');
        } else {
            $pass->setRule('checkPasswordOfUser', $this->user);
        }

        $pass->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle']);
        $this->add($pass);

        // button object
        $button = new Button('submit');
        $button->setAttribute('value', $this->_('Request the deletion link'));
        $this->add($button);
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
     * Render the form markup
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
        // superuser: no form has been built - output only the alert (Form::render() only outputs
        // the alert box if the form contains a button) and never process a submission
        if ($this->superuserBlocked) {
            return $content . $this->getAlert()->render();
        }

        // publicly reachable variant: if too many wrong passwords were submitted for this account, do
        // not even check the password anymore - otherwise the different answer for a correct password
        // would still reveal it
        $blockedUser = (!$this->user->isLoggedin() && $this->deletionFormSubmitted())
            ? $this->userFromSubmittedEmail() : null;
        if ($blockedUser && $this->tooManyFailedDeletionRequests($blockedUser)) {
            $this->setAlert('alert_dangerClass', $this->tooManyFailedDeletionRequestsText());
            return $content . parent::render();
        }

        if ($this->isValid()) {
            // determine the account the deletion link is for: the logged-in user, or - on the publicly
            // reachable variant of this form - whoever the submitted (and password-verified) email belongs to
            if ($this->user->isLoggedin()) {
                $targetUser = $this->user;
            } else {
                $targetUser = $this->wire('users')->get(
                    'email=' . $this->wire('sanitizer')->selectorValue($this->getValue('email'))
                );
            }

            if (!$targetUser->id) {
                // should not happen, since the matchEmail rule already validated the password against this
                // email during isValid() - guarded here defensively instead of failing on the type check below
                $this->generateEmailSentErrorAlert();
            } elseif ($refusal = $this->deletionRequestRefusal($targetUser)) {
                $this->setAlert('alert_dangerClass', $refusal);
            } else {
                $this->resetFailedDeletionRequests($targetUser);
                $this->sendDeletionLink($targetUser);
            }
        } else {
            // count a wrong password on the publicly reachable variant of this form for the account the
            // email address belongs to - the session based max attempts can be reset with a new session
            if (!$this->user->isLoggedin() && $this->deletionFormSubmitted()) {
                $this->registerFailedDeletionRequestFromInput();
            }
            if ($this->getSubmitWithAjax()) {
                $content .= $this->prependBody();
            }
        }
        // render the form on the frontend
        return $content . parent::render();
    }

    /**
     * Check if a deletion link may be sent to this account
     * @param User $user
     * @return string|null - the alert text if the request has to be refused, null otherwise
     * @throws WireException
     */
    protected function deletionRequestRefusal(User $user): ?string
    {
        if ($this->accountDeletionForbidden($user)) {
            // superuser accounts cannot be deleted on the frontend - this also covers the publicly
            // reachable variant of this form, where the account is identified by email + password
            return $this->superuserDeletionText();
        }
        if ($this->tooManyFailedDeletionRequests($user)) {
            return $this->tooManyFailedDeletionRequestsText();
        }
        if ($user->fl_unlockaccount) {
            return $this->_('Your account is locked. Please unlock your account first with the link we have sent to your email address. Afterwards, you can request a deletion link.');
        }
        if ($user->fl_activation) {
            return $this->_('Your account has not been activated yet. A not activated account will be deleted automatically, so there is no need to request a deletion link.');
        }
        return null;
    }

    /**
     * Create the deletion code, store it and send the deletion link to the user
     * The code is stored first: if the mail was sent before and saving failed, the user would get a
     * link which does not work. If the mail cannot be sent, the stored code is removed again.
     * @param User $targetUser
     * @return bool - true if the link has been sent
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function sendDeletionLink(User $targetUser): bool
    {
        $deleteCode = $this->createQueryCode(); // create the deletion code

        $targetUser->of(false);
        // only the hash of the code is stored, the plain code is sent by mail only
        $targetUser->fl_deleteaccount = TextHelper::hashCode($deleteCode);
        $targetUser->fl_deleteaccountdatetime = time(); // save the datetime string in the db
        $saved = (bool)$targetUser->save();
        $targetUser->of(true);
        if (!$saved) {
            // output warning message that a problem occurs during saving of user
            $this->savingUserProblemAlert();
            return false;
        }

        if ($this->wire('modules')->isInstalled('LanguageSupport')) {
            // get the ID of the user language as stored inside the db
            $this->stored_user_lang = $this->getSavedUserLanguage($targetUser);

            // Change the language on $this->user, NOT on $targetUser (the account the link is
            // emailed to). This looks backwards, but $this->user is the actual current-visitor
            // User object (see Form::initUserAndLanguage(): $this->user = $this->wire('user')),
            // and ProcessWire's _() translation calls below (subject, title) resolve against
            // wire('user')->language - not against an arbitrary other User object.
            $this->user->setLanguage($this->stored_user_lang);
        }

        try {
            // add placeholders !!important!!
            $this->createGeneralPlaceholders();

            // send an email with the deletion link to the user in the stored user language, not the site language
            $mail_sent = $this->sendLocalizedMail(
                $targetUser,
                'input_deleteaccounttext',
                [
                    'deleteaccountlink' => $this->createCodeLink('fl_deleteaccountpage', $deleteCode),
                    'expirationtime' => $this->deletionLinkLifetimeText(),
                ],
                $this->_('Action required to delete your account'),
                $this->_('Please click the link inside the mail')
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
            $targetUser->of(false);
            $targetUser->fl_deleteaccount = '';
            $targetUser->fl_deleteaccountdatetime = '';
            $targetUser->save();
            $targetUser->of(true);
            // output an error message that the mail could not be sent
            $this->generateEmailSentErrorAlert();
            return false;
        }
        return true;
    }

    /**
     * Check if this form has been submitted in the current request
     * @return bool
     * @throws WireException
     */
    protected function deletionFormSubmitted(): bool
    {
        return $this->wire('input')->post($this->getID() . '-form_id') === $this->getID();
    }

    /**
     * Get the account the submitted email address belongs to
     * @return User|null - null if no email was submitted or no account has this email
     * @throws WireException
     */
    protected function userFromSubmittedEmail(): ?User
    {
        $email = $this->wire('sanitizer')->email((string)$this->wire('input')->post($this->getID() . '-email'));
        if (!$email) {
            return null;
        }
        $user = $this->wire('users')->get('email=' . $this->wire('sanitizer')->selectorValue($email));
        return $user->id ? $user : null;
    }

    /**
     * Register a failed deletion request with the submitted email address and password
     * Only counts if an account with this email exists and the password is wrong
     * @return void
     * @throws WireException
     */
    protected function registerFailedDeletionRequestFromInput(): void
    {
        $user = $this->userFromSubmittedEmail();
        if (!$user) {
            return;
        }
        $pass = (string)$this->wire('input')->post($this->getID() . '-pass');
        if (!$user->pass->matches($pass)) {
            $this->registerFailedDeletionRequest($user);
        }
    }

    /**
     * Count a failed deletion request (wrong password) for an account
     * The counter is stored per account in the database (WireCache), not in the session, so it
     * cannot be reset by starting a new session.
     * @param User $user
     * @return int - the number of failed requests within the blocking period
     * @throws WireException
     */
    protected function registerFailedDeletionRequest(User $user): int
    {
        $count = $this->failedDeletionRequests($user) + 1;
        $this->wire('cache')->save(
            self::failedDeletionRequestsCacheName($user),
            $count,
            self::FAILED_DELETION_REQUESTS_PERIOD
        );
        return $count;
    }

    /**
     * Get the number of failed deletion requests for an account within the blocking period
     * @param User $user
     * @return int
     * @throws WireException
     */
    protected function failedDeletionRequests(User $user): int
    {
        return (int)$this->wire('cache')->get(self::failedDeletionRequestsCacheName($user));
    }

    /**
     * Check if deletion requests for this account are blocked because of too many wrong passwords
     * @param User $user
     * @return bool
     * @throws WireException
     */
    protected function tooManyFailedDeletionRequests(User $user): bool
    {
        return $this->failedDeletionRequests($user) >= self::MAX_FAILED_DELETION_REQUESTS;
    }

    /**
     * Reset the failed deletion requests counter of an account
     * @param User $user
     * @return void
     * @throws WireException
     */
    protected function resetFailedDeletionRequests(User $user): void
    {
        $this->wire('cache')->delete(self::failedDeletionRequestsCacheName($user));
    }

    /**
     * The text shown if deletion requests for an account are blocked
     * @return string
     */
    protected function tooManyFailedDeletionRequestsText(): string
    {
        return $this->_('Too many attempts with a wrong password were made for this account. For security reasons, no deletion link can be requested for this account at the moment. Please try it again in one hour.');
    }

    /**
     * Name of the cache entry holding the failed deletion requests counter of an account
     * @param User $user
     * @return string
     */
    public static function failedDeletionRequestsCacheName(User $user): string
    {
        return 'flr-failed-deletion-requests-' . $user->id;
    }
}
