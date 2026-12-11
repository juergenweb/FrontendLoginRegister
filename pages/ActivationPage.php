<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Class for activating a user via an activation code sent with a query string
 * If the user clicks on the link inside the activation email he will be redirected to this page.
 * The page only shows a confirmation button - the account is activated (or deleted, if the user
 * has not registered) after this button has been clicked and the form has been submitted.
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: activation.php
 * Created: 06.07.2022
 */

use FrontendForms\Alert;
use FrontendForms\Button;
use FrontendForms\Link;
use ProcessWire\WireException;
use ProcessWire\WirePermissionException;

class ActivationPage extends FrontendLoginRegisterPages
{
    protected Alert $alert; // the alert object, used if no confirmation form can be shown
    protected bool $verify = false; // verify the account (true) or delete the user (false)
    protected bool $userFound = false; // true if a user with the given code exists
    protected ?string $renderedMarkup = null; // the markup of the first render() call

    /**
     * Set up the activation page: redirect an already-logged-in visitor home, then read which of
     * the two possible query strings (activation code, or "I did not register this" code) is
     * present and build the confirmation form for it
     * @throws WireException
     * @throws WirePermissionException
     */
    public function __construct()
    {
        parent::__construct('activation');

        // if a user is logged in -> no need to be here -> let's redirect to the homepage
        $this->redirectToHomepage();

        // check for the presence of activation code or not registered code
        $activation_code = $this->checkForQueryString('activationcode', false);
        $not_registered_code = $this->checkForQueryString('notregisteredcode', false);

        // no query string present at all, so redirect to the homepage
        if ((!$not_registered_code) && (!$activation_code)) {
            $this->wire('session')->redirect($this->homepageUrl());
        }

        if ($not_registered_code) {
            // delete the user from the database
            $this->initConfirmation(false, $not_registered_code);
        } else {
            // verify the user account
            $this->initConfirmation(true, $activation_code);
        }
    }

    /**
     * Look up the user the code belongs to and build the confirmation form
     *
     * Activating or deleting the account must never happen on the plain GET request of the link:
     * many mail providers and security gateways (fe Microsoft Defender Safe Links) open every link
     * inside an email automatically to scan it. Without a confirmation step such a scan could
     * delete the account (the "I have not registered" link) or activate an account that somebody
     * else has registered with a foreign email address. A link scanner does not submit forms, so
     * the action only runs after the confirmation form (protected by the CSRF token) is submitted.
     * @param bool $verify - true: activate the account, false: delete the account
     * @param string $code - the sanitized code from the query string
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function initConfirmation(bool $verify, string $code): void
    {
        $this->verify = $verify;
        $this->queryString = $code;
        $this->alert = new Alert();

        // check if user with this activation code exists in the database
        $this->userFound = $this->checkQueryStringUser('activation');
        if (!$this->userFound) {
            $this->setAlert('alert_dangerClass', $this->_('Sorry, but something went wrong. This activation code has already been used, is not valid anymore or was not found in the database.'), $this->alert);
            return;
        }

        // the activation link has expired, but the LazyCron job has not deleted the account yet
        // (LazyCron only runs on page views, so this can take a while on sites with few visitors)
        if ($verify && $this->isActivationExpired()) {
            $this->userFound = false;
            $this->deleteExpiredAccount();
            return;
        }

        $codeName = $verify ? 'activationcode' : 'notregisteredcode';
        $this->setAttribute('action', $this->wire('page')->url . '?' . $codeName . '=' . $code);
        $this->setSubmitWithAjax($this->useAjax);
        $this->disableCaptcha();
        $this->setMinTime(1);

        if ($verify) {
            $this->setSuccessMsg(sprintf(
                $this->_('Your account has been successfully activated. %s'),
                $this->loginLink()->render()
            ));
            $hint = $this->_('Please click the button below to activate your account.');
            $buttonText = $this->_('Activate my account');
        } else {
            $this->setSuccessMsg(sprintf(
                $this->_('Thank you for your feedback! The corresponding user account has been permanently deleted and you will not receive any further mails from %s.'),
                $this->wire('pages')->get('/')->httpUrl
            ));
            $hint = $this->_('You have stated that you have not registered for this account. Please click the button below to delete the account permanently.');
            $buttonText = $this->_('Delete the account');
        }

        $info = new Alert();
        $info->setAttribute('id', 'activation-hint');
        $info->setCSSClass('alert_warningClass');
        $info->setText($hint);
        $this->add($info);

        $button = new Button('submit');
        $button->setAttribute('value', $buttonText);
        $this->add($button);
    }

    /**
     * Check if the activation period of the found user has expired
     * Uses the same rule as the LazyCron job which deletes not activated accounts
     * (AccountCleanupHelper::isDeletionDue()), so a link stops working at the same moment the
     * account becomes due for deletion - independent of when the LazyCron job actually runs.
     * @return bool
     */
    protected function isActivationExpired(): bool
    {
        return AccountCleanupHelper::isDeletionDue(
            (int)$this->user->getUnformatted('created'),
            (int)$this->user->getUnformatted('fl_reminderdatetime'),
            (int)($this->loginregisterConfig['input_remind'] ?? 0),
            (int)($this->loginregisterConfig['input_delete'] ?? 0)
        );
    }

    /**
     * Delete an account whose activation link has expired and inform the visitor
     * The account would be deleted by the LazyCron job anyway - deleting it right now frees the
     * email address and the username, so the visitor can register once more immediately.
     * @return void
     * @throws WireException
     */
    protected function deleteExpiredAccount(): void
    {
        if ($this->wire('users')->delete($this->user)) {
            $text = $this->expiredAccountDeletedText();
        } else {
            $text = $this->_('Sorry, but this activation link has expired.');
        }
        $this->setAlert('alert_dangerClass', $text, $this->alert);
    }

    /**
     * The text shown after an account has been deleted because its activation link has expired
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function expiredAccountDeletedText(): string
    {
        return sprintf(
            $this->_('Your account has been deleted, because the activation link has expired. To get an account, you have to register once more. %s'),
            $this->registerLink()->render()
        );
    }

    /**
     * Method to render a link to the registration page
     * @return Link
     */
    public function ___registerLink(): Link
    {
        $link = new Link('register');
        $link->setPageLink($this->wire('pages')->get('template=fl_registerpage'));
        $link->setLinkText($this->_('Register now'));
        return $link;
    }

    /**
     * Activate or delete the account the code belongs to
     * Only called after the confirmation form has been submitted successfully
     * @return bool - true on success
     * @throws WireException
     */
    protected function performConfirmedAction(): bool
    {
        if ($this->verify) {
            return $this->activateUserAccount($this->user);
        }
        // use the Users API (like DeleteAccountPage and the LazyCron jobs do), so hooks on
        // Users::delete run and the page is validated as a user page before it is deleted
        return (bool)$this->wire('users')->delete($this->user);
    }

    /**
     * Render the confirmation form or the result of the confirmed action
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     */
    public function render(): string
    {
        // render() can be called more than once per request (fe echo in the template plus
        // __toString()) - the action must only run once and every call must return the same
        // markup, otherwise the second call would report the already used code as invalid
        if ($this->renderedMarkup !== null) {
            return $this->renderedMarkup;
        }

        // no user with this code -> no form, only the error alert
        if (!$this->userFound) {
            return $this->renderedMarkup = $this->alert->render();
        }

        if ($this->isValid()) {
            if (!$this->performConfirmedAction()) {
                if ($this->verify) {
                    // output warning message that a problem occurs during saving of user
                    $this->savingUserProblemAlert();
                } else {
                    // problem deleting the user - same wording as DeleteAccountPage::render()
                    // uses for the same failure
                    $this->setAlert(
                        'alert_dangerClass',
                        $this->_('Unfortunately there was a technical problem deleting your account. Please try it once more or contact the webmaster of the site.')
                    );
                }
            }
        }

        return $this->renderedMarkup = parent::render();
    }

    /**
     * Return the rendered markup
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     */
    public function __toString(): string
    {
        return $this->render();
    }
}
