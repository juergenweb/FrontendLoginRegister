<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Class for logging out a user if he is logged in
 * Shows a logout button - the user is logged out after this button has been clicked (form with
 * CSRF protection), then an alert message is shown that the user has been logged out successfully
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: LogoutPage.php
 * Created: 06.07.2022
 */

use FrontendForms\Button;
use ProcessWire\WireException;
use ProcessWire\WirePermissionException;

class LogoutPage extends FrontendLoginRegisterPages
{
    /**
     * Set up the logout page: redirect a guest visitor to the homepage (nothing to log out),
     * otherwise build the logout form
     * The visitor is NOT logged out here - only after the logout form has been submitted (see render())
     * @throws WireException
     * @throws WirePermissionException
     */
    public function __construct()
    {
        parent::__construct('logout');

        // if user is guest -> redirect to homepage
        $this->redirectToHomepage(true);

        $this->initLogoutForm();
    }

    /**
     * Build the logout form
     *
     * Logging out on the plain page request is not used anymore: any other website could log a
     * visitor out by embedding the URL of this page (fe as an image source), and link previews
     * of browsers and messengers would do the same. The form is protected by a CSRF token.
     * @return void
     * @throws WireException
     */
    protected function initLogoutForm(): void
    {
        $this->setSubmitWithAjax(false); // the whole page has to be reloaded after the logout
        $this->disableCaptcha();
        $this->setMinTime(1);
        $this->setSuccessMsg($this->_('You have been successfully logged out.'));

        $button = new Button('submit');
        $button->setAttribute('value', $this->_('Log out'));
        $this->add($button);
    }

    /**
     * Log out the current visitor
     * @return void
     * @throws WireException
     */
    protected function performLogout(): void
    {
        $this->wire('session')->logout();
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

    /**
     * Render the logout form, or the success alert after the form has been submitted
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     */
    public function render(): string
    {
        if ($this->isValid()) {
            $this->performLogout();
        }
        return parent::render();
    }
}
