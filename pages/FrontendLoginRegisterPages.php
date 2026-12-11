<?php

declare(strict_types=1);

namespace FrontendLoginRegister;

/*
 * Base class for creating pages for the login/register process
 *
 * Created by Jürgen K.
 * https://github.com/juergenweb
 * File name: FrontendLoginRegisterPages.php
 * Created: 06.07.2022
 */

use FrontendForms\Alert;
use FrontendForms\Form as Form;
use ProcessWire\Field;
use ProcessWire\FrontendForms;
use ProcessWire\Page;
use ProcessWire\User;
use ProcessWire\WireException;
use ProcessWire\WirePermissionException;
use FrontendForms\Link as Link;

class FrontendLoginRegisterPages extends Form
{
    /**
     * Number of seconds a deletion link (and the related "deletion" session) is valid
     */
    public const DELETION_LINK_LIFETIME = 300;

    // mail sending (sendLocalizedMail, sendReminderMail, sendDeletionConfirmationMail, sender helpers)
    use SendsLocalizedMail;
    // verification codes and links (activation/deletion/recovery links, querystring code lookup)
    use CreatesVerificationLinks;
    // form-field factory (password/email/username/language/tfa fields, generic field creation)
    use BuildsFormFields;
    // profile image upload preview and saving
    use HandlesProfileImage;

    /* properties */
    protected string $redirectSuccess = '';
    protected string $queryString = ''; // The GET parameter of the querystring
    protected array $loginregisterConfig = []; // array that holds all module configuration properties
    protected array $frontendformsConfig = []; // array that holds all module configuration properties from FrontendForms
    protected bool $useAjax = false;

    /* objects */
    protected Page $login_page; // the login page object
    protected Page $delete_page; // the delete page object
    protected Page $delete_request_page; // the delete request page object
    protected FrontendForms $frontendForms; // the FrontendForms module object
    protected \ProcessWire\Language $stored_user_lang; // the user language as stored inside the database
    protected string $tmp_profile_image_dir_path = ''; // the path to the visitor's own temp folder for the profile image upload - use profileImageTempDirPath()
    protected Field $image_field; // the profile image field
    protected array $image_fields = []; // array containing all names of the image fields if present

    protected bool|string|int $prependBody = false; // select if the body text should be prepended to the form or not

    /**
     * Every form must have an ID, so let's add it via the constructor
     * @param string $id
     * @throws WireException
     * @throws WirePermissionException
     */
    public function __construct(string $id)
    {
        parent::__construct($id);

        // get module configuration data from FrontendLoginRegister module and create properties of each setting
        foreach ($this->wire('modules')->getConfig('FrontendLoginRegister') as $key => $value) {
            $this->loginregisterConfig[$key] = $value;
        }

        // add sender email address containing the host name to the config properties
        // this is important to send mails from shared hosts
        $this->loginregisterConfig['input_email'] = TextHelper::defaultSenderEmail($this->wire('config')->httpHost);

        // set FrontendForms object
        $this->frontendForms = $this->wire('modules')->get('FrontendForms');

        // set configuration properties form FrontendForms module configuration
        foreach ($this->wire('modules')->getConfig('FrontendForms') as $key => $value) {
            $this->frontendformsConfig[$key] = $value;
        }

        // Fallback if input_mailmodule is not present
        if (!array_key_exists('input_mailmodule', $this->loginregisterConfig)) {
            $this->loginregisterConfig['input_mailmodule'] = 'none';
        }

        $this->login_page = $this->wire('pages')->get('template=fl_loginpage');
        $this->delete_page = $this->wire('pages')->get('template=fl_deleteaccountpage');
        $this->delete_request_page = $this->wire('pages')->get('template=fl_deleterequestpage');

        // set the value of Ajax submission depending on the module configuration
        if (array_key_exists('input_useajax', $this->loginregisterConfig)) {
            $ajax = $this->loginregisterConfig['input_useajax'];
        } else {
            $ajax = 'inherit';
        }
        if ($ajax === 'inherit') {
            if (array_key_exists('input_ajaxformsubmission', $this->frontendformsConfig)) {
                $ajax = (bool)($this->frontendformsConfig['input_ajaxformsubmission']);
            } else {
                // set Ajax submission to false
                $ajax = false;
            }
        } else {
            $ajax = (bool)$ajax;
        }
        $this->useAjax = $ajax;
    }

    /**
     * Get the path of the visitor's own temp folder for the profile image upload
     * The folder is only created on the first call (registration and profile form), not for every
     * visitor of every page of this module.
     *
     * Use a WireTempDir named after the visitor's own session ID instead of one folder shared by
     * all visitors, so concurrent profile image uploads from different people can never land in
     * - or get copied out of - the same directory (see saveProfileImage() for the corresponding
     * single-file copy). A fixed, non-empty name makes the directory persist across requests
     * (an auto-generated/empty name would be removed again at the end of this very request),
     * so the uploaded image survives a failed form submission (fe wrong password) until the form
     * is finally submitted. It also lives under site/assets/cache/ instead of site/modules/, so
     * it is not directly reachable over HTTP like the previous tmp_profile_image folder was.
     * @return string
     * @throws WireException
     */
    protected function profileImageTempDirPath(): string
    {
        if ($this->tmp_profile_image_dir_path === '') {
            $profileImageTempDir = $this->wire('files')->tempDir('flrProfileImage' . $this->wire('session')->id);
            $profileImageTempDir->setMaxAge(3600); // give visitors up to an hour to finish the form
            $this->tmp_profile_image_dir_path = $profileImageTempDir->get();
        }
        return $this->tmp_profile_image_dir_path;
    }

    /**
     * Select if you want to prepend the body to the form or not
     * If you prepend it, then the body text will not be displayed after successful form submission
     * @param bool $prepend
     * @return $this
     */
    public function setPrependBody(bool $prepend): self
    {
        $this->prependBody = $prepend;
        return $this;
    }

    /**
     * Method to prepend the body to the form by using the prepend() method.
     * This is more a type of experimental function
     * @return string
     * @throws \ProcessWire\WireException
     */
    protected function prependBody(): string
    {
        $content = '';
        $page = $this->wire('page');
        if ($page->hasField('body')) {
            // getFormatted() instead of ->body: with output formatting turned off (fe in API/CLI
            // context) ->body returns a LanguagesPageFieldValue object on multi-language sites
            // (or null if empty), which violates the string return type
            $body = (string)$page->getFormatted('body');
            if ($this->prependBody) {
                $this->prepend($body);
            } else {
                $content = $body;
            }
        }
        return $content;
    }

    /**
     * Get the user language as stored inside the database
     * Instead of taking the site language, this method grabs the user language directly from the db
     * @param User $user
     * @return \ProcessWire\Language
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function getSavedUserLanguage(User $user): \ProcessWire\Language
    {
        if ($user->id == 0) {
            // user is guest, so take the site language
            return $user->language;
        }

        // user exists inside the database
        $languageField = $this->wire('fields')->get('language');
        if ($languageField) {
            $storedIds = $languageField->type->loadPageField($user, $languageField);
            $profileLanguageId = (int)($storedIds[0] ?? 0);
            if ($profileLanguageId) {
                $language = $this->wire('pages')->get("id=$profileLanguageId");
                if ($language instanceof \ProcessWire\Language && $language->id) {
                    return $language;
                }
            }
        }

        // no (valid) language stored for this user - fe users created before language support was
        // installed or via API: fall back to the default language instead of failing with a TypeError
        $languages = $this->wire('languages');
        if ($languages) {
            return $languages->getDefault();
        }
        return $user->language;
    }

    /**
     * Set all user data entered inside a form to a user object
     * Will be saved later on to the user
     * @param User $user
     * @return void
     * @throws WireException
     */
    protected function setFormFieldValues(User $user): void
    {
        $userTemplateFieldNames = [];
        foreach ($user->template->fieldgroup as $userField) {
            $userTemplateFieldNames[] = $userField->name;
        }

        foreach ($this->formElements as $field) {
            // exclude password-confirm field if present
            $exclude_fields = [
                $this->getID() . '-pass-confirm',
                $this->getID() . '-oldpass'
            ];

            /*
             * check if we are on the registration page
             * if yes, exclude profile image
             * On the registration page saveProfileImage() adds the image itself, because the user
             * needs an id first. On the profile page the image field is NOT excluded on purpose:
             * saveProfileImage() only copies the uploaded file to the files folder of the user,
             * and the file name written to the image field here adds it to the user. Without an
             * upload the value is empty, which leaves the existing image untouched.
             */
            if (get_class($this) == 'FrontendLoginRegister\RegisterPage') {
                // check if $field is of Fieldtypeimage - exclude it on the registration page
                if (get_class($field) == 'FrontendForms\FileUploadSingle') {
                    $exclude_fields[] = $field->getAttribute('name');
                }
            }

            if (($field->getAttribute('name')) && (!in_array($field->getAttribute('name'), $exclude_fields))) {
                $field_name = $field->getAttribute('name');
                $cleaned_field_name = str_replace($this->getID() . '-', '', $field_name);
                // only write values to real fields of the user template - never to protected system
                // fields (roles, admin theme), the internal fields of this module (fl_*) or to
                // non-field elements like the submit button or the privacy checkbox
                $target_field_name = ($cleaned_field_name == 'username') ? 'name' : $cleaned_field_name;
                if (!ModuleConfigHelper::isWritableUserField($target_field_name, $userTemplateFieldNames)) {
                    continue;
                }
                // do not overwrite empty password fields on the profile form
                if ($cleaned_field_name != 'pass') {
                    $value = $this->getValue($field_name);
                    // add sanitizer for email and username for security reasons
                    // all other fields will be sanitized with text by default
                    // NOTE: these checks must run BEFORE the "username" -> "name" rename below,
                    // otherwise $cleaned_field_name can never still equal 'username' here
                    if ($cleaned_field_name == 'email') {
                        $value = $this->wire('sanitizer')->email($value);
                    }
                    if ($cleaned_field_name == 'username') {
                        $value = $this->wire('sanitizer')->pageName($value);
                    }
                    // username has to be changed to name as stored inside the database
                    if ($cleaned_field_name == 'username') {
                        $cleaned_field_name = 'name';
                    }
                    $user->$cleaned_field_name = $value;
                } else {
                    if ($this->getValue($field_name)) {
                        $user->$cleaned_field_name = $this->getValue($field_name);
                    }
                }
            }
        }
    }

    /**
     * Activate a user account: remove the activation code, clear the reminder timestamp and store
     * the date of activation
     * The reminder timestamp has to be cleared too, otherwise an account which was activated after
     * the reminder mail had been sent would still look like a pending account to the LazyCron jobs
     * @param User $user
     * @return bool - true if the user has been saved
     */
    protected function activateUserAccount(User $user): bool
    {
        $user->setOutputFormatting(false);
        $user->fl_activation = ''; // delete the activation code
        $user->fl_reminderdatetime = ''; // delete the reminder timestamp
        $user->fl_activationdatetime = time(); // set the activation time stamp
        $saved = (bool)$user->save();
        $user->setOutputFormatting();
        return $saved;
    }

    /**
     * Set the CSS class and the text of an alert box in a single call
     * Removes all other state classes first, so only one state (success/danger/warning) is active at a time
     * @param string $cssClass - one of 'alert_successClass', 'alert_dangerClass', 'alert_warningClass'
     * @param string $text
     * @param Alert|null $alert - the alert instance to change; defaults to the form's own alert box (getAlert())
     * @return void
     */
    protected function setAlert(string $cssClass, string $text, ?Alert $alert = null): void
    {
        $alert = $alert ?? $this->getAlert();
        $alert->removeCSSClass('alert_successClass')
            ->removeCSSClass('alert_dangerClass')
            ->removeCSSClass('alert_warningClass')
            ->setCSSClass($cssClass)
            ->setText($text);
    }

    /**
     * Check if a mail of a certain type has been sent to this account within its cooldown period
     * Stored per account in the database (WireCache), so a new session does not reset it
     * @param User $user
     * @param string $type - fe "unlock" or "reminder"
     * @return bool
     * @throws WireException
     */
    protected function mailCooldownActive(User $user, string $type): bool
    {
        return $this->wire('cache')->get(self::mailCooldownCacheName($user, $type)) !== null;
    }

    /**
     * Start the cooldown period for a mail of a certain type for this account
     * @param User $user
     * @param string $type - fe "unlock" or "reminder"
     * @param int $seconds
     * @return void
     * @throws WireException
     */
    protected function startMailCooldown(User $user, string $type, int $seconds = 300): void
    {
        $this->wire('cache')->save(self::mailCooldownCacheName($user, $type), time(), $seconds);
    }

    /**
     * Name of the cache entry holding the mail cooldown of an account
     * @param User $user
     * @param string $type
     * @return string
     */
    public static function mailCooldownCacheName(User $user, string $type): string
    {
        return 'flr-mail-cooldown-' . $type . '-' . $user->id;
    }

    /**
     * Start the "deletion" session: a guest clicked the deletion link and is redirected to the
     * login page first; after the login he will be redirected back to the deletion page
     * The time is stored too, so the session expires together with the deletion link and does not
     * redirect later, unrelated logins of the same browser session to the deletion page.
     * @param string $queryString - the deletion query string (fe "deleteaccountcode=...")
     * @return void
     * @throws WireException
     */
    protected function startDeletionSession(string $queryString): void
    {
        $this->wire('session')->set('deletion', $queryString);
        $this->wire('session')->set('deletion_time', time());
    }

    /**
     * Check if a "deletion" session is present and not expired
     * An expired session is removed
     * @return bool
     * @throws WireException
     */
    protected function hasValidDeletionSession(): bool
    {
        $session = $this->wire('session');
        if (!$session->get('deletion')) {
            return false;
        }
        $started = (int)$session->get('deletion_time');
        if ((time() - $started) > self::DELETION_LINK_LIFETIME) {
            $this->clearDeletionSession();
            return false;
        }
        return true;
    }

    /**
     * Remove all session values of the "deletion" process
     * @return void
     * @throws WireException
     */
    protected function clearDeletionSession(): void
    {
        $session = $this->wire('session');
        $session->remove('deletion');
        $session->remove('deletion_time');
        $session->remove('showed');
    }

    /**
     * Check if an account must not be deleted via the frontend
     * Superuser accounts are excluded: deleting the last superuser would lock everybody out of the
     * admin area, so superusers have to be managed in the backend.
     * @param User $user
     * @return bool - true if the account must not be deleted on the frontend
     */
    protected function accountDeletionForbidden(User $user): bool
    {
        return $user->isSuperuser();
    }

    /**
     * The text shown if a superuser tries to delete the own account on the frontend
     * @return string
     */
    protected function superuserDeletionText(): string
    {
        return $this->_('Superuser accounts cannot be deleted on the frontend. Please use the user administration in the backend instead.');
    }

    /**
     * Set alert for the error message if there occurs an error during the storage of a user
     * @return void
     */
    public function savingUserProblemAlert(): void
    {
        $this->setAlert('alert_warningClass', $this->_('A technical problem occurred during the saving of the user data, so the user data could not be saved. Please try it once more. If the problem persists please contact the webmaster of this site.'));
    }

    /**
     * Convert the values of a text box to an array
     * Each value has to be written on a new line
     * Pure logic lives in FrontendLoginRegister\TextHelper (unit-tested there) - this
     * method just delegates so existing callers/hooks keep working unchanged.
     * @param string|null $textarea - the value of the textarea field
     * @return array
     */
    protected function newLineToArray(string|null $textarea = null): array
    {
        return TextHelper::newLineToArray($textarea);
    }

    /**
     * Method to render a link to the login page
     * @return Link
     */
    public function ___loginLink(): Link
    {
        $link = new Link('login');
        $link->setPageLink($this->login_page);
        $link->setLinkText($this->_('Login?'));
        return $link;
    }

    /**
     * Redirect to homepage in user language if a user is logged in
     * @param bool $guest - if it should be checked for guest status -> set to true, otherwise it checks for
     *     logged-in user
     * @return void
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function redirectToHomepage(bool $guest = false): void
    {
        if ($guest) {
            $true = $this->wire('user')->isGuest();
        } else {
            $true = $this->wire('user')->isLoggedIn();
        }
        if ($true) {
            $this->wire('session')->redirect($this->homepageUrl());
        }
    }

    /**
     * Get the URL of the homepage in the language of the current visitor
     * On a single-language site (or without language support) this is the plain homepage URL
     * @return string
     * @throws WireException
     * @throws WirePermissionException
     */
    protected function homepageUrl(): string
    {
        $homepage = $this->wire('pages')->get(1);
        if (($this->wire('languages')) && (count($this->wire('languages')) > 1)) {
            // on multi-language site
            return $homepage->localUrl($this->wire('user')->language);
        }
        return $homepage->url;
    }

    /**
     * Get the date format depending on the user language
     * @param User $user
     * @return string
     * @throws WireException
     */
    protected function getDateFormat(User $user): string
    {
        if ($this->wire('modules')->isInstalled('LanguageSupport')) {
            // settings for multi-language site
            if ($user->language->isDefault()) {
                $date_property = 'input_dateformat';
            } else {
                $date_property = 'input_dateformat__' . $user->language->id;
            }
            // check if a date format in the given language exists
            if (array_key_exists($date_property, $this->frontendformsConfig)) {
                return $this->frontendformsConfig[$date_property];
            } else {
                // otherwise, use the default format
                return $this->frontendformsConfig['input_dateformat'];
            }
        } else {
            return $this->frontendformsConfig['input_dateformat'];
        }
    }

    /**
     * Get the redirect url set via setRedirectSuccess() - an empty string if none is set or if it
     * does not point to the own site
     * @return string
     */
    protected function getRedirectSuccess(): string
    {
        // only URLs of the own site are used - otherwise a redirect target taken from untrusted
        // input would create an open redirect
        if (TextHelper::isInternalUrl($this->redirectSuccess, (string)$this->wire('config')->httpHost)) {
            return $this->redirectSuccess;
        }
        return '';
    }

    /**
     * Redirect to a certain page after successful form submission (used by the login form)
     * Only URLs of the own site are accepted: root-relative paths (fe "/profile/") or absolute
     * URLs with the host of the site. Other URLs are ignored.
     * @param string $url - the url of the target
     * @return FrontendLoginRegisterPages
     */
    public function setRedirectSuccess(string $url): self
    {
        $this->redirectSuccess = trim($url);
        return $this;
    }
}
