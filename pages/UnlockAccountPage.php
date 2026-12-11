<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Page to unlock user account after account was locked due to multiple attempts to log in with the same email/username
 * and different password combinations
 * Account is locked inside the database with a code
 * User has to enter the password to unlock the account
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: UnlockAccountPage.php
 * Created: 02.03.2023
 */

use Exception;
use FrontendForms\Button as Button;
use FrontendForms\InputPassword;
use ProcessWire\User;
use ProcessWire\WireException;
use ProcessWire\WireLog;
use ProcessWire\WirePermissionException;
use Valitron\Validator;

class UnlockAccountPage extends FrontendLoginRegisterPages
{
    /**
     * Name of the validation rule checking the password of the locked account
     */
    public const PASSWORD_RULE = 'flrPasswordOfLockedAccount';

    protected bool $unlockAllowed = false; // true only if the form has been built for a valid code

    /**
     * Every form must have an ID, so let's add it via the constructor
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    public function __construct(string $id = 'unlockaccount-form')
    {
        parent::__construct($id);

        // if a user is logged in -> no need to be here -> let's redirect to the homepage
        $this->redirectToHomepage();

        // check query string contains as get parameter und lock code
        $this->checkForQueryString('unlockaccountcode');

        $this->initUnlockForm();
    }

    /**
     * Check the lock code and build the form for the password
     * The form is only built if a user with this code exists. Otherwise $unlockAllowed stays false
     * and render() must not process a submission - $this->user would be the guest user then.
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     * @throws Exception
     */
    protected function initUnlockForm(): void
    {
        $this->unlockAllowed = false;

        // the code is part of the URL: never send it to other websites via the referer
        $this->sendHeader('Referrer-Policy: no-referrer');

        // check if user with this lock code exists in the database - sets the user property
        if (!$this->checkForUser('unlockaccountcode')) {
            return;
        }

        // default settings
        $this->setMaxAttempts(5);
        $this->setMinTime(2); // 2 seconds
        $this->setMaxTime(600); // 10 minutes
        $this->setSubmitWithAjax($this->useAjax);
        $this->setAttribute('action', $this->wire('page')->url . '?unlockaccountcode=' . $this->queryString);
        $successMsg = $this->_('Your account is now unlocked.');
        $this->setSuccessMsg($successMsg . ' ' . $this->loginLink()->render());
        $this->setPrependBody(true); // this disables the display of the body text after successfull form submission

        $this->registerPasswordRule();

        // pass
        // The FrontendForms rule "checkPasswordOfUser" cannot be used here: it always checks the
        // password of the logged-in user, but the visitor of this page is a guest - so the
        // password never matched and no account could be unlocked.
        $pass = new InputPassword('password');
        $pass->setLabel($this->_('Password'));
        $pass->showPasswordToggle(!$this->loginregisterConfig['input_hide_passwordtoggle']);
        // the stored password may not meet the current password requirements
        $pass->removeRule('meetsPasswordConditions');
        $pass->setRule('required');
        $pass->setRule(self::PASSWORD_RULE, $this->user);
        $this->add($pass);

        $button = new Button('submit');
        $buttonText = $this->_('Unlock your account');
        $button->setAttribute('value', $buttonText);
        $this->add($button);

        $this->unlockAllowed = true;
    }

    /**
     * Register the validation rule checking the password of the locked account (given as parameter)
     * @return void
     */
    protected function registerPasswordRule(): void
    {
        Validator::addRule(
            self::PASSWORD_RULE,
            static function (string $field, mixed $value, array $params): bool {
                $user = $params[0] ?? null;
                return ($user instanceof User)
                    && $user->id
                    && !$user->isGuest()
                    && is_string($value)
                    && $user->pass->matches($value);
            },
            $this->_('The password is not correct.')
        );
    }

    /**
     * Only the hash of the lock code is stored in the database
     * @param string $code
     * @return string
     */
    protected function storedCodeValue(string $code): string
    {
        return TextHelper::hashCode($code);
    }

    /**
     * Remove the lock code and reset the failed logins counter of the account
     * Without the reset, the counter of the login page would still be at its maximum, and one
     * mistyped password after unlocking would lock the account again.
     * @return bool - true if the user has been saved
     * @throws WireException
     */
    protected function unlockAccount(): bool
    {
        $this->user->setOutputFormatting(false);
        $this->user->fl_unlockaccount = ''; // delete the lock code in the database
        try {
            $saved = (bool)$this->user->save();
        } catch (Exception $e) {
            $log = new WireLog();
            $log->save('unlock-account', 'Unlocking the account of user ' . $this->user->id . ' failed: ' . $e->getMessage());
            $saved = false;
        }
        $this->user->setOutputFormatting();
        if ($saved) {
            $this->wire('cache')->delete(LoginPage::failedLoginsCacheName($this->user));
        }
        return $saved;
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
        // no form has been built (unknown code): never process a submission and output the alert
        // directly - Form::render() only outputs the alert box if the form contains a button
        if (!$this->unlockAllowed) {
            return $content . $this->getAlert()->render();
        }

        // defense in depth: never save anything on the guest user
        if ($this->isValid() && $this->user->id && !$this->user->isGuest()) {
            if (!$this->unlockAccount()) {
                // the form's success message (see setSuccessMsg() above) is displayed regardless
                // of whether the save actually succeeds, so warn the visitor explicitly if it did not
                $this->savingUserProblemAlert();
            }
        } else {
            if ($this->getSubmitWithAjax()) {
                $content .= $this->prependBody();
            }
        }
        return $content . parent::render();
    }
}
