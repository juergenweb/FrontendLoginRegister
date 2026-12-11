<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Class for deleting a user via a deletion link and his password
 * Shows a form for entering the password. Afterwards the user will be deleted
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: DeleteAccountPage.php
 * Created: 06.07.2022
 */

use Exception;
use FrontendForms\Alert;
use FrontendForms\Button as Button;
use FrontendForms\InputCheckbox;
use FrontendForms\Link;
use FrontendForms\Password as Password;
use ProcessWire\WireException;
use ProcessWire\WireLog;
use ProcessWire\WirePermissionException;

class DeleteAccountPage extends FrontendLoginRegisterPages
{
    protected bool $deletionAllowed = false; // true only if the deletion form has been built for the logged-in user

    /**
     * Every form must have an ID, so let's add it via the constructor
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function __construct(string $id = 'deletion-form')
    {
        parent::__construct($id);

        // check if a querystring is present in the get parameter - Otherwise redirect to the homepage
        $this->checkForQueryString('deleteaccountcode');

        // user has to be logged in to be able to delete his account on this page
        if ($this->wire('user')->isGuest()) {
            // create a session for usage in login page and add query string as session value
            $deletion_code = $this->wire('input')->queryStringClean(['validNames' => ['deleteaccountcode']]);
            $this->startDeletionSession($deletion_code);

            // redirect to the login page
            $this->wire('session')->redirect($this->login_page->url);
        }

        $this->clearDeletionSession();

        $this->initDeletionForm();
    }

    /**
     * Check the deletion code and build the deletion form
     *
     * The form (password + confirmation checkbox) is only built if all checks pass. In every
     * other case $deletionAllowed stays false, and render() must not delete anything - otherwise
     * a submission of an (empty) form would skip the password check and the check below that the
     * code belongs to the logged-in user.
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    protected function initDeletionForm(): void
    {
        $this->deletionAllowed = false;

        // check if user exists first
        if (!$this->checkForUser('deleteaccountcode')) {
            return;
        }

        // The code alone identifies which account it belongs to, but not that the person
        // currently logged in IS that account - without this check, any logged-in visitor who
        // gets hold of someone else's deletion code (and that account's password) could delete
        // that other account instead of their own. Treat a mismatch the same way checkForUser()
        // itself treats "no user found" - same alert, same hidden form - so this doesn't reveal
        // anything about whether the code is valid for some other account.
        if ($this->user->id !== $this->wire('user')->id) {
            $this->setAlert('alert_dangerClass', $this->_('Sorry, but no user was found with this code.'));
            $this->showForm = false;
            return;
        }

        // superusers must not delete their own account on the frontend - deleting the last
        // superuser would lock everybody out of the admin area
        if ($this->accountDeletionForbidden($this->user)) {
            $this->setAlert('alert_dangerClass', $this->superuserDeletionText());
            $this->showForm = false;
            return;
        }

        // afterwards check if the deletion link is not expired
        if ($this->checkForDeletionLinkExpired()) {
            return;
        }

        // default settings
        $this->setMaxAttempts(3);
        $this->setMinTime(2);
        $this->setSuccessMsg($this->_('Your account has been successfully deleted.'));
        $this->setAttribute('action', $this->wire('page')->url . '?deleteaccountcode=' . $this->queryString);
        $this->setSubmitWithAjax($this->useAjax);
        $this->disableCaptcha();

        // password
        $pass = new Password('pass');
        $pass->setRule('checkPasswordOfUser', $this->user);
        // no need to display the password requirements here
        $pass->showPasswordRequirements(false);
        $pass->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle']);
        $this->add($pass);

        // create info box for account deletion
        $info = new Alert();
        $info->setAttribute('id', 'deletion-hint');
        $info->setCSSClass('alert_warningClass');
        $text = '<p>' . $this->_('Are you sure that you want to delete your whole account?') . '<br>';
        $text .= $this->_('Your profile and related account information will be deleted forever!') . '<br>';
        $text .= $this->_('Please note that there is no option to restore the account once it is deleted.') . '<br>';
        $text .= $this->_('If you are absolutely sure, please tick the box below to confirm your deletion.') . '</p>';
        $info->setText($text);
        $this->add($info);

        // confirmation checkbox
        $confirm = new InputCheckbox('confirm-deletion');
        $confirm->setLabel($this->_('I have read the notes above and confirm to delete my account.'));
        $confirm->setRule('required')->setCustomMessage($this->_('You have to confirm the deletion of your account.'));
        $this->add($confirm);

        // button
        $button = new Button('submit');
        $button->setAttribute('value', $this->_('Delete account'));
        $this->add($button);

        $this->deletionAllowed = true;
    }

    /**
     * Delete the account after the deletion form has been submitted successfully
     * Checks once more that the form has actually been built for this account, that the account
     * is the one of the logged-in user and that it is not a superuser account.
     * @return bool - true if the account has been deleted
     * @throws WireException
     */
    protected function deleteConfirmedAccount(): bool
    {
        if (!$this->deletionAllowed) {
            return false;
        }
        if ($this->user->id !== $this->wire('user')->id) {
            return false;
        }
        if ($this->accountDeletionForbidden($this->user)) {
            return false;
        }
        try {
            return (bool)$this->wire('users')->delete($this->user);
        } catch (WireException $e) {
            // fe a locked user page - ProcessWire throws instead of returning false; show the
            // error alert instead of an error page and keep the reason in the log
            $log = new WireLog();
            $log->save('account-deletion', 'Could not delete user ID ' . $this->user->id . ': ' . $e->getMessage());
            return false;
        }
    }

    /**
     * The text shown if the account could not be deleted
     * @return string
     */
    protected function deletionErrorText(): string
    {
        return $this->_('Unfortunately there was a technical problem deleting your account. Please try it once more or contact the webmaster of the site.');
    }

    /**
     * Log out the visitor after the own account has been deleted
     * Otherwise the deleted user would still count as logged in until the end of the request
     * (fe for the navigation of the template), and the session data would be kept.
     * @return void
     * @throws WireException
     */
    protected function logoutDeletedUser(): void
    {
        $this->wire('session')->logout();
    }

    /**
     * Method to render a link to request a new deletion link if it has been expired
     * @return Link
     */
    public function ___requestLink(): Link
    {
        $link = new Link('request-link');
        $link->setPageLink($this->delete_request_page);
        $link->setLinkText($this->_('request'));
        return $link;
    }

    /**
     * Check if the deletion link is expired or not
     * @return bool - returns true if the link is expired
     * @throws WireException
     * @throws WirePermissionException
     */
    private function checkForDeletionLinkExpired(): bool
    {
        if ((time() - (int)$this->user->getUnformatted('fl_deleteaccountdatetime')) > self::DELETION_LINK_LIFETIME) {
            $this->setAlert('alert_dangerClass', sprintf($this->_('Your deletion link is expired. It was only valid for %1$s. Please %2$s for a new deletion link.'),
                $this->deletionLinkLifetimeText(), $this->requestLink()->render()));
            $this->showForm = false;

            // delete deletion code and time
            $this->user->of(false);
            $this->user->fl_deleteaccount = '';
            $this->user->fl_deleteaccountdatetime = '';
            if (!$this->user->save()) {
                // the expired code could not be cleared - not user-facing (the "link expired"
                // alert above stays correct either way), but worth a log entry so a stale code
                // sitting in the database does not go unnoticed
                $log = new WireLog();
                $log->save('deletion-code-cleanup', 'Could not clear expired deletion code for user ID ' . $this->user->id);
            }
            $this->user->of(true);
            return true;
        }
        return false;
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
        // No deletion form has been built (unknown/foreign/expired code, superuser account): never
        // process a submission in this case (see initDeletionForm()) and output the alert directly -
        // Form::render() only outputs the alert box if the form contains a button.
        if (!$this->deletionAllowed) {
            return $content . $this->getAlert()->render();
        }

        if ($this->isValid()) {
            // delete the user
            if ($this->deleteConfirmedAccount()) {
                $this->logoutDeletedUser();
            } else {
                // problem deleting the user - set an alert to inform the user
                $this->setAlert('alert_dangerClass', $this->deletionErrorText());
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
     * Only the hash of the deletion code is stored in the database
     * @param string $code
     * @return string
     */
    protected function storedCodeValue(string $code): string
    {
        return TextHelper::hashCode($code);
    }
}
