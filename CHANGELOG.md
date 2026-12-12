# Change Log
All notable changes to this project will be documented in this file.

## 23-04-26
-Fixing bug showing the wrong registration date inside activation email

## [1.0.1] 23-05-03
- Fixing errors on PW installations where Language Support module is not enabled
- Fixing problems by mails which will be send via Hook
- Setting page language as default language on new registrations 

## [1.0.2] 23-05-06
- Fixing som bugs
- Adding support for image upload. Now user image can also be uploaded on registration and profile form
- Adding various new configuration settings inside the module configuration for the profile image

## [1.0.3] 23-05-10
PLEASE UPDATE FRONTENDFORMS TO THE LATEST VERSION BEFORE UPDATE
- Adding image preview of new image before upload

## [1.2.5] 23-10-10
There were a lot of undocumented changes done in the last half year so the version number is not much higher.

In this update, the module will be prepared to support the new Ajax form submission functionality and a lot of code improvements were done too.

## [1.2.6] 23-10-29
New configuration setting for "Accept the privacy" added.

Until this version, only a checkbox to accept the privacy policy has been added to the registration form. Since this version you can select, if you want to display a checkbox, a text or nothing at all.

## [1.2.7] 23-10-30
New configuration setting to remove JS and CSS file on the frontend.

By default, a CSS and JS file for this module will be added on the frontend. If you want to disable the embedding of these files, you can do it via a new configuration setting in the backend.
A usecase for this scenario could be, that you want to copy the content of these files and include it in your own CSS and JS files.

## [1.2.8] 23-10-31
Minor bug fixes, a new method setPrependBody() added and new configuration settings added

This is the finale version before the module will be added to the module directory of ProcessWire. I have optimized some code and text and I have added the new method setPrependBody(), which allows you to enable/disable the visibility of the body text after successful form submission.
The last addition is a new configuration setting, which let you disable the toggle checkbox next to each password fields. This toggle checkbox let you display entered passwords in plain text. With this new feature, you can remove this checkbox from each password field inside this module.

## [1.2.9] 23-12-28
Due to problems of the static method secondsToReadable() in certain IDEs, I have switched to a non-static method. This method is originally from the FrontendForms module. I have copied this function to this module. Be aware to update this module first (or contemporaneously with FrontendForms) before you update FrontendForms. Otherwise you will run into problems if you are using TfaEmail 2-factor authentification and have not updated this module, but you are running the latest FrontendForms the version.

## [1.3.0] 24-01-18
Support for [Postmark mail service](https://postmarkapp.com/) added.

Due to a user request by mayks in the support forum (https://processwire.com/talk/topic/28352-frontendloginregister-a-configurable-module-for-fast-implementation-of-an-user-management-system-based-on-frontendforms/?do=findComment&comment=238466), where he asked about to add support for sending mails with Postmark, I have added this feature now.

There are 2 ProcessWire modules in the modules directory which implement the Postmark service in Processwire:

- [WireMailPostmark](https://processwire.com/modules/wire-mail-postmark/) by Netcarver
- [WireMailPostmarkApp](https://processwire.com/modules/wire-mail-postmark-app/) by NB Communication

Both modules do pretty the same, only the module configuration is slightly different.

If you have installed one of them, you will be able to send mails from this module via the Postmark service.

I have added a new field to the module configuration which let you select, if you want to send the mails of this module via the Postmark service or not.

Please note: This new field is only visible if you have installed one of the modules mentionend above. If not, you will not see this new field.

I have planned to make this module working with other 3rd party mail service modules too, but for now I have only implemented and tested Postmark.

You have to update FrontendForms to at least version 2.1.57 to be able to update this module, because most of the code changes are done in FrontendForms. The reason for that is, that this addition should be usable in other modules based on FrontendForms too and therefore placing the code directly in FrontendForms was the best way to make this feature applicable in any child module as well.

## [1.3.1] 24-01-19

As the next step, support for an additional mailing module added: [WireMailSmtp](https://processwire.com/modules/wire-mail-smtp/) by Horst.

## [1.3.2] 24-01-21

Support for sending mails with [WireMailPHPMailer](https://processwire.com/modules/altivebirit/) added.

## [1.3.3] 24-07-13

Some bugs fixed for inputfield dependencies usage.

## [1.3.4] 24-07-13

Wrong Ajax settings check fixed on various pages of the module.

## [1.3.5] 2024-12-18

Support for usage of url segements on profile page added.

- **Image picker select added**

The default input select field for selecting the email template has been replaced by a nice image picker select like in FrontendForms.

- **Support for RockLanguage added**

If you have installed the [RockLanguage](https://processwire.com/modules/rock-language/) module by Bernhard Baumrock, this module now supports the sync of the language files. This means that you do not have to take care about new translations after you have downloaded a new version of FrontendLoginRegister. All new translations (at the moment only German translations) will be synced with your your ProcessWire language files. 

Please note: The sync will only take place if you are logged in as Superuser and $config->debug is set to true (take a look at the [docs](https://www.baumrock.com/en/processwire/modules/rocklanguage/docs/)).

The (old) CSV files usage is still supported.

## [1.3.6] 2025-01-04

- **Support for making account deletion page public viewable added**

Due to a user request, a new configuration field (checkbox) appears to make the deletion request page for a user account publicly visible if needed. In the past, this page was only visible when the user was logged in.

If the page is publicly viewable, the user must enter his email address and password in the form and a link to delete the user account will be sent to the user. Once the user is logged in, all he has to do is to enter the password to receive the deletion link.

- **Support for multilanguage fields in user template added**

The following multilanguage fields, which can be used in the user template will be supported now:

* FieldtypeTextLanguage
* FieldtypeTextareaLanguage
* FieldtypeUrlLanguage

These fieldtypes were not supported in the past and the usage of them inside the user template led to an error. This should be fixed now after this update.

## [1.3.7] 2025-02-01

- **Missing redirect on Ajax submission added**

If Ajax form submission and TFA were enabled, but the current user has no TFA enabled, then the Ajax redirect after successful login did not worked. This has been fixed now and the user will be redirected to another page. The page is set inside the module configuration.

- **Display of CAPTCHA disabled if user is already logged in**

It does not make sense and is not really userfriendly to use a CAPTCHA on non-public reachable pages. Therefore I have disabled the display/usage of a CAPTCHA on pages, that can only be displayed after login. To be more precious: The display of a CAPTCHA is now disabled on the "Delete request page" if a user is logged in and on the "Delete account page".

## [1.3.8] 2025-08-25

- **Selective loading of assets added**

Now the backend JavaScript file will be only loaded on the module configuration page of this module instead of all pages. This helps to decrease the loading time.

- **Configuration field for custom sender email address removed**

The configuration field where you can set a custom email address as the sender email address has been removed. Using a custom email address for sending emails can cause stopping of sending emails on shared hosts, because often times shared hosts only allow sending emails containing the name of the host inside the email address. If you are using a custom email address can stop sending the emails in this case. 

To prevent such a behaviour, this configuration field is now removed and the no-changeable email address noreply@yourhostname.com will be used instead (yourhostname.com will be replaced with the actual host name).

## [1.3.9] 2025-10-07

- **Updates for PHP 8.4**

Some deprecated code parts have been re-written to be compatible with PHP 8.4.

## [1.3.10] 2025-10-07

- **Image preview removed**

Due to significant changes inside the FrontendForms module, the image preview feature does not work anymore. So it has been removed now.


## [2.0.0] 2025-09-05

* **Complete refactoring of the module**

The entire module structure has been refactored and improved with the help of AI.

* **Added unit and integration tests**

Added comprehensive unit and integration tests to improve stability and reliability.

* **Fixed bugs and security issues**

The entire module was analyzed for potential bugs and security vulnerabilities. Identified issues have been fixed.


## [2.0.1] 2026-12-11

* **Fixed: activated accounts could be deleted by the LazyCron job**

The account activation only removed the activation code, but not the timestamp of the reminder mail. Since the deletion job selected users by this timestamp, a user who activated the account after receiving the reminder mail was deleted later on. The activation now clears the reminder timestamp too, and the deletion job only takes users into account which still have a pending activation code.

* **Fixed: LazyCron jobs called protected mail methods**

sendReminderMail() and sendDeletionConfirmationMail() are called by the module class from outside FrontendLoginRegisterPages, so they are public now.

* **Fixed: reminder mail was sent every hour if the automatic deletion was disabled**

The date of the reminder mail is now always stored after sending, independent of the deletion setting.

* **Tests**

The decision logic of the LazyCron jobs has been moved to the new helper class AccountCleanupHelper (unit-tested). Regression tests for all 3 bugs added. "composer test" now runs all suites (like FrontendForms), integration tests are skipped if no ProcessWire installation is configured. Added tests/README.md with the rules for writing tests.

Two integration tests (createFormField() and the profile image preview for guests) no longer depend on the fields selected in the module configuration, so they do not get skipped anymore on sites where only email and password are selected for the registration form.

* **GitHub Actions workflow added**

The test suite now runs on GitHub Actions on every push to main and on every pull request, with PHP 8.2, 8.3, 8.4 and 8.5. Only the unit tests run there - the integration tests need a local ProcessWire installation and are skipped automatically.

## [2.1.0] 2026-12-11

* **Fixed: invalid default sender address if $config->httpHosts contains a port ([#1](https://github.com/juergenweb/FrontendLoginRegister/issues/1))**

The default sender address was built as "noreply@" + $config->httpHost. If the matching entry in $config->httpHosts contains a port (fe "example.com:8443"), the result was an invalid address like "noreply@example.com:8443". The port is now removed by the new helper methods TextHelper::hostWithoutPort() and TextHelper::defaultSenderEmail(), which are used for the sender email, the fallback sender name and the notes of the "From name" configuration field. The host in the subject of the 2FA code email no longer contains the port either.

* **Fixed: module config could not be saved if no field was selected for the registration or profile form**

If all fields were removed from one of these field pickers, the submitted value was missing and validateFormFields() crashed with a TypeError. The validation now reports the missing mandatory fields as usual.

* **Fixed: public account deletion was switched off by a translation import**

After a translation import, the module config is saved without a form submission. setAccessGuest() compared the setting against $_POST and therefore removed the guest role from the account deletion page. It now uses the config data that is actually saved.

* **Fixed: mangled umlauts on the translation import page**

The checkbox for importing the mail texts was added via DOMDocument without UTF-8 support, so all non-ASCII characters of the page were mangled and a complete HTML document (doctype, html and body tags) was inserted into the admin page. The new helper class DomHelper handles UTF-8 fragments correctly.

* **Fixed: module config page crashed if InputfieldCKEditor is not installed**

InputfieldCKEditor is not part of the ProcessWire core in newer versions. The email text fields now use InputfieldCKEditor, InputfieldTinyMCE or a plain textarea, depending on what is installed.

* **Fixed: module config page changed the fieldgroup of the user template in memory**

The title field was added to the live fieldgroup object of the user template to offer it as username field. If this fieldgroup was saved in the same request, the user template got a title field. A plain array is used now. In addition, the config page reads the stored configuration of ProcessProfile instead of loading the module, which required the permission to execute ProcessProfile.

* **Fixed: installation could stop half way**

If a page with the same name (fe "login") already existed under the homepage, or the site has no "body" field, the installation threw an exception after the user fields had already been created. The pages now get a unique name (fe "login-1"), the body field is only used if it exists, and templates, fieldgroups and pages left over from an earlier, incomplete installation are reused instead of being created twice.

* **Fixed: uninstallation could stop half way**

The user fields (including their data) were deleted before it was checked whether the templates of the module are still used by other pages. This check now runs first, before anything gets deleted, and shows which templates are affected.

* **Fixed: installation/uninstallation crashed if ProcessUser had no stored "showFields" setting**

The activation date column is only added to/removed from the user list if ProcessUser has a stored list of columns. Otherwise the configuration is left untouched, because a list containing only the new column would replace the default columns.

* **Fixed: translation import on single-language sites**

A missing translation led to an empty page title and name, so the page could not be saved. Title, name and body are now only replaced if a translation exists, the page name is made unique among the sibling pages and umlauts are converted the same way as on multi-language sites (fe "ü" becomes "ue").

* **Fixed: wrong mail texts when importing several languages at once**

The language files of the mail texts were included one after another in the same scope, so a text missing in one language file was taken over from the previously imported language. The new helper class MailTextHelper loads each file in an isolated scope.

* **Fixed: __call() of the module replaced the ProcessWire method handling completely**

Calling a method that does not exist on the module silently returned null, and methods added via addHookMethod() did not work. All calls which are not a page class of this module (fe LoginPage()) are now passed on to Wire::__call(), which throws an exception for unknown methods.

* **Fixed: validateFormFields() changed the return value of InputfieldAsmSelect::processInput()**

The hook set the return value to the HookEvent object itself. It no longer touches the return value.

* **Fixed: the previously visited page was overwritten by partially rendered pages**

setPageVisitedSession() is hooked after Page::render, so every page rendered inside a template ($otherPage->render()) overwrote the page which is used for the redirect after login. Only the requested page is stored now - not Ajax requests and not the 404 page - and the session is only written if the value changes. The decision logic lives in the new helper class PageTrackingHelper.

* **Security: activation page changed accounts on the plain page request**

The activation link and the "I have not registered" link activated or deleted the account as soon as the page was opened. Many mail providers and security gateways open every link inside an email automatically to scan it, so an account could be deleted before the user clicked anything, or an account registered with a foreign email address could be activated without the owner of the address. The page now only shows a confirmation button; the account is activated or deleted after the form (protected by a CSRF token) has been submitted.

* **Fixed: activation page deleted users without the Users API**

Deleting an unregistered account used $page->delete() instead of $users->delete(), so hooks on Users::delete did not run. It now uses the Users API like DeleteAccountPage and the LazyCron jobs.

* **Fixed: expired activation links still worked**

An activation link stayed valid until the LazyCron job deleted the account, and LazyCron only runs on page views. The activation page now checks the same deadline as the LazyCron job. An expired link no longer activates the account; the account is deleted instead, so the visitor can register again right away. The page tells the visitor that the account was deleted because the activation link has expired and shows a link to the registration page (new hookable method registerLink()).

* **Fixed: activation page could only be rendered once**

A second call of render() (fe echo in the template plus __toString()) reported the code that had just been used as invalid. The markup of the first call is reused now and the action only runs once.

* **Fixed: redirect from the activation page ignored the language of the visitor**

If no code was present, the page redirected to "/" instead of the homepage in the visitor's language. The new method homepageUrl() is used for this redirect and by redirectToHomepage().

* **Removed unused properties $fl_activation and $fl_activationdatetime from ActivationPage**

* **Security: account deletion page could delete an account without its password**

The deletion form (password + confirmation) is only built if the code belongs to the logged-in user and has not expired, but render() processed a submission in every case. A submitted empty form could therefore delete the account the code belongs to - also the account of somebody else - without the password check. A submission is now only processed if the deletion form has actually been built for the account of the logged-in user, and this is checked once more right before the deletion. If no form is built, the alert (fe "no user found", "link expired") is now shown as well - Form::render() only outputs the alert box if the form contains a button.

* **Security: superusers could delete their own account on the frontend**

Deleting the last superuser locks everybody out of the admin area. The deletion request page and the account deletion page now refuse superuser accounts with a translatable message; superusers have to be managed in the backend.

* **Fixed: prependBody() failed with output formatting turned off**

With output formatting turned off (fe in API or CLI context) $page->body returns a LanguagesPageFieldValue object on multi-language sites, so prependBody() threw a TypeError. The formatted value of the body field is used now.

* **Fixed: an aborted account deletion redirected later logins to the deletion page**

If a guest clicked the deletion link, he was sent to the login page and a "deletion" session was stored. If he did not log in, this session stayed, and every later login in the same browser session was redirected to the deletion page. The session now expires together with the deletion link (5 minutes) and is removed completely when the deletion page is opened.

* **Fixed: user stayed logged in after deleting the own account**

The deleted user still counted as logged in until the end of the request and the session data was kept. The visitor is now logged out right after the deletion.

* **Fixed: failing account deletion showed an error page**

ProcessWire throws an exception instead of returning false if a user cannot be deleted (fe a locked user page). The exception is caught now, logged in the "account-deletion" log and the visitor sees the error alert.

* **Removed unused properties $fl_deleteaccount and $fl_deleteaccountdatetime from DeleteAccountPage**

* **Security: deletion request page allowed unlimited password guessing**

On the publicly reachable variant of the deletion request page, email and password are checked for guests. Failed attempts were only counted in the session, so a new session allowed new attempts, and the account was never locked. Wrong passwords are now counted per account in the database (WireCache): after 5 wrong passwords within one hour, no deletion link can be requested for this account and the password is no longer checked for it. In addition, locked and not yet activated accounts get a message instead of a deletion link.

* **Fixed: deletion request page showed a useless form to guests if account deletion is disabled**

If account deletion is disabled in the module configuration, only logged-in users were redirected. Now every visitor is redirected to the homepage (in the visitor's language). The rule lives in ModuleConfigHelper::deletionRequestRedirectRequired().

* **Fixed: deletion link was sent before the deletion code was stored**

If saving failed, the user got a link which did not work. The code is now stored first; if the mail cannot be sent, the code is removed again.

* **Fixed: language not restored if sending the deletion link mail threw an exception**

The language of the visitor is temporarily switched to the stored language of the user for the mail. It is now restored in a finally block.

* **Security: password recovery links never expired**

The time of the recovery request was stored, but never checked, so a link from an old mail worked forever. Recovery links are now valid for one hour (RecoveryLogindataPage::RECOVERY_LINK_LIFETIME). An expired code is removed and the visitor gets a link to request a new one.

* **Security: password recovery page processed submissions with an invalid code**

With an unknown or expired code the form was only hidden, but a submitted form was still processed - and the new password (and in username mode the new username) was saved on the current visitor, which is the guest user. The form is now only built and processed for a valid code, and new login data are never saved on the guest user.

* **Security: "forgot login data" page revealed registered email addresses**

For a not activated account the page showed a different message than for unknown addresses, and problems with sending the mail or saving the user were only shown for registered addresses. The visitor now always gets the same neutral message; problems are written to the "login-data-recovery" log.

* **Security: unlimited recovery mails**

Anybody could trigger any number of recovery mails to a registered address, and every request invalidated the link of the previous mail. Only one recovery (or activation reminder) mail per account is sent within 5 minutes now (ForgotLogindataPage::MAIL_COOLDOWN, stored in WireCache, so a new session does not reset it).

* **Fixed: recovery link was sent before the recovery code was stored**

The code is now stored first and removed again if the mail cannot be sent. The language of the visitor is restored in a finally block, also if sending the mail throws an exception.

* **Removed unused properties $fl_recoverylogindata and $fl_recoverylogindatadatetime from ForgotLogindataPage**

* **Fixed: mails failed for users without a stored language**

getSavedUserLanguage() failed with a TypeError if no language was stored for a user (fe users created before language support was installed or via API). All mails of the module (registration, recovery, deletion, reminder, unlock) use it. It now falls back to the default language.

* **Fixed: setRedirectSuccess() had no effect**

The URL set via setRedirectSuccess() was never used. It is now used as redirect target after a successful login (the deletion link still has priority). Only URLs of the own site are accepted (root-relative paths or absolute URLs with the host of the site, see TextHelper::isInternalUrl()), so it cannot be abused as an open redirect.

* **Fixed: "previous page" redirect after an Ajax login**

getRedirectPageIdAfterLogin() removes the "prevPage" session value, but was called twice during an Ajax login, so the second call fell back to the login page. The result is now computed only once per request.

* **Fixed: a temp folder was created for every visitor of every page of the module**

The temp folder for profile image uploads is now only created by the registration and profile form (profileImageTempDirPath()).

* **Security hardening: form values are only written to fields of the user template**

setFormFieldValues() wrote every form element to the user, including buttons and checkboxes without a user field. Values are now only written to fields of the user template - never to roles, admin_theme or the internal fl_* fields of this module (see ModuleConfigHelper::isWritableUserField()).

* **Security: login brute force protection could be bypassed with a new session**

The account was only locked after 5 failed attempts with the same username/email within one session (FrontendForms max attempts), so a new session (fe a script without session cookie) allowed unlimited password guessing, and ProcessWire's login throttle was not reached because the password is checked by the form validation. Wrong passwords are now counted per account in the database (WireCache); after 5 wrong passwords within one hour the account is locked with the existing unlock mechanism - also if the unlock mail cannot be sent. The max attempts of the form stay active in addition.

* **Security: locked accounts revealed a correct password**

The lock was only checked after the password, so a correct password got a different answer ("still blocked") than a wrong one. A locked account now gets the same answer for every login attempt, without checking the password, and the unlock mail is sent at most once every 5 minutes.

* **Fixed: unlimited activation reminders via the login form**

Every login with the correct password of a not activated account sent a reminder mail. It is now sent at most once every 5 minutes.

* **Fixed: Tfa hooks were registered once per login form instance**

With more than one login form on a page, the hooks on Tfa::start and TfaEmail::emailCode were added several times, which could send more than one code mail. They are now registered only once per request.

* **Security: logout on a plain page request**

Opening the logout page logged the visitor out immediately, so any other website could log visitors out (fe by embedding the URL of the logout page as an image source), and so could link previews of browsers and messengers. The logout page now shows a logout button (form with CSRF protection), and the visitor is logged out after this form has been submitted. Existing links to the logout page keep working.

* **Fixed: logout already happened when the LogoutPage object was created**

The logout was done in the constructor, so any code that created the object (fe a module rendering pages for a search index on behalf of a logged-in editor) logged the user out. The logout now only happens in render(), after the logout form has been submitted.

* **Security: new password on the profile page without the old password**

The field "Old password" of the profile form was only required together with a field named "newpass", but the field for the new password is named "pass". So the old password was never required, and anyone with access to a logged-in session (fe an unlocked computer) could set a new password and take over the account permanently. The old password is now required as soon as a new password has been entered. It is no longer checked against the current password requirements, because it may have been set before they were configured.

* **Security: e-mail address and username on the profile page could be changed without the password**

Anyone with access to a logged-in session could change the e-mail address to their own and request new login data afterward. Changing the e-mail address or the username now needs the current password. If the profile form contains no password fields, a field "Current password" is added for this purpose. After the e-mail address has been changed, an info mail is sent to the old e-mail address, so the owner of the account notices it (all texts are translatable). A failing info mail is written to the log "profile" and does not stop the saving process.

* **Fixed: username of another user on the profile page was silently ignored**

The username field had no check, whether the username is already in use. ProcessWire keeps the old name in this case and saves the rest of the user, so the visitor got the success message, but the username had not been changed. The username field now validates that the username is not in use by another user (this applies to the registration form too). Saving the profile is wrapped in a try/catch block - a failing save shows the error message and is written to the log "profile".

* **Fixed: new profile image with the same file name as the old one disappeared**

The old images were removed and the new image file was copied to the files folder of the user in one step. ProcessWire deletes the files of removed images when the user is saved, so it deleted the new image too, if it had the same file name. The removal of the old images is now saved first, and the new image is added afterward. The registration and the profile page use the same code for this now.

* **Fixed: username field on the login data recovery page was required and had no uniqueness check**

The text above the username field says that the field can stay empty if only the password should be changed, but the field was required. Besides, it did not check whether the username is in use by another user - ProcessWire kept the old name in this case without any message. The field is optional now, rejects usernames of other users and accepts the own current username. Saving the new login data is wrapped in a try/catch block - a failing save shows the error message, is written to the log "login-data-recovery" and the recovery link keeps working.

* **Fixed: account stayed locked after the login data have been recovered**

An account locked after too many failed logins stayed locked with the new password too. The recovery link is sent to the e-mail address of the account, so the visitor is the owner of the account: the lock code and the failed logins counter are removed after the new login data have been saved.

* **Security: recovery code stored in plain text**

Anyone able to read the database (fe a backup) could use every open recovery link. Only the SHA-256 hash of the recovery code is stored now, the link in the mail contains the code itself. Recovery links sent before this update do not work anymore and have to be requested again. Looking up a user by an empty code is refused for all code links now.

* **Security: recovery code could be sent to other websites as referer**

The recovery code is part of the URL of the recovery page. The page now sends the header "Referrer-Policy: no-referrer", so browsers do not send this URL to other websites (fe when loading external fonts or following an external link).

* **Security: unlimited reminder mails via the registration form**

Filling out the registration form with the e-mail address of a not activated account sent a reminder mail every time. The max attempts of the form are bound to the session, so anyone could flood this mailbox by using a new session again and again. The reminder mail is now sent at most once per 5 minutes and account - shared with the reminder of the login page. Within this time the same message is shown, but no mail is sent.

* **Fixed: error handling when creating an account**

If the mail module threw an exception while sending the activation mail, the visitor kept the language of the new user. The language is now restored in a finally block. Besides, an exception while saving the new user (fe two registrations with the same e-mail address at the same time) is caught now: the error message for saving problems is shown and the problem is written to the log "registration".

* **Removed: unused method RegisterPage::getDeleteDateTime()**

The method was not used anywhere in the module and has been removed together with its tests.

* **Fixed: locked accounts could not be unlocked**

The unlock page checked the entered password with the FrontendForms rule "checkPasswordOfUser". This rule always checks the password of the logged-in user, but the visitor of the unlock page is a guest - so the password never matched and no account could be unlocked. The password is now checked against the locked account with an own validation rule. It is no longer checked against the current password requirements, because the stored password may have been set before they were configured.

* **Fixed: unknown unlock code was not handled**

With an unknown code, the form was still built and processed on the guest user. Now no form is built, the alert is shown, and a submission is never processed (and never saved on the guest user).

* **Fixed: account was locked again after one wrong password**

The failed logins counter of the login page was not reset when an account was unlocked, so one mistyped password afterward locked the account again. Unlocking now resets the counter. A failing save is written to the log "unlock-account".

* **Fixed: unlock form used the id of the account deletion form**

The unlock form used the id "deletion-form" of the account deletion form, so both forms shared their session data (fe attempts and blocking). The id is now "unlockaccount-form".

* **Security: unlock code stored in plain text and sent as referer**

Only the SHA-256 hash of the unlock code is stored now, the link in the mail contains the code itself. If the unlock mail is sent again (after the mail cooldown), a new code is created, because the code of the first mail is no longer known - the link of the first mail does not work anymore then. Unlock links sent before this update do not work anymore, a new one is sent with the next login attempt. The unlock page sends the header "Referrer-Policy: no-referrer" now.

* **Removed: unused property UnlockAccountPage::$fl_unlockaccount**

* **Fixed: not activated accounts were never deleted if the reminder mail failed**

With reminders enabled, the deletion period of a not activated account started at the date the reminder mail was sent. This date is only stored if the mail has been sent successfully - so if the mail server rejected the address (typical for spam registrations), the account was never deleted, its activation link never expired, and the LazyCron job tried to send the reminder again every hour. If no reminder has been sent, the deletion period now starts at the date the reminder was due (registration date + reminder days). An account is still never deleted before its reminder was due.

* **Fixed: numeric usernames were dropped by ArrayHelper::arrayKeysMulti()**

PHP converts numeric string keys (fe the username "12345") to integers, and the method dropped all integer keys as list indexes. Now only the keys of lists are dropped, all other keys are returned as strings.

* **Fixed: ArrayHelper::searchMultiArray() could return a single character or throw a TypeError**

Rows which are no arrays are skipped now (on a string, the hash index returned a single character), and only string values are returned.

* **Fixed: inline scripts were damaged on the translation import page**

The HTML4 parser of libxml (DOMDocument::loadHTML()) damages inline scripts - fe a string "</div>" inside a script was removed. DomHelper now replaces script blocks by placeholders before parsing and puts them back unchanged afterward.

* **Fixed: notes of the mail import checkbox at the wrong position, cut at an "&"**

On the translation import page, the notes "Please note: This will overwrite..." were inserted between the language select and the checkbox instead of below the checkbox. Besides, the text was passed as value of createElement(), which reads an "&" as entity - a translation containing an "&" was cut. The markup is now inserted by the new method DomHelper::insertAfterSelects(), which adds the notes below the checkbox as text node.

* **Security hardening: two-factor authentication field protected against frontend forms**

The field "tfa_type" (two-factor authentication method) has been added to ModuleConfigHelper::PROTECTED_USER_FIELDS, so it can never be written from a frontend form. Before, it was only protected by being hidden in the field selection of the module configuration - if it ever ended up in a form, 2FA could have been switched off without the password.

* **Fixed: redirect after login led to a page of the module**

Only the login and the logout page were excluded from remembering the previously visited page. So after fe activating the account and logging in, "redirect to the previous page" led back to the activation page (without code), which redirected to the homepage at once. All pages of this module (templates with the prefix "fl_") are excluded now.

* **Fixed: wrong deletion date in the reminder mail**

The deletion date in the reminder mail was calculated as "today + days since registration + deletion days", which was always too late (fe 9 days instead of 3). It is now calculated with the same rules as the real deletion of the account (new method AccountCleanupHelper::deletionTimestamp()). If deletion is disabled, the placeholder stays empty. The unused method TimeHelper::daysToDelete() has been removed.

* **Fixed: possible TypeError in TextHelper::convertUmlauts()**

If iconv() cannot convert the text, it returns false, which caused a TypeError because of the string return type. The text is now returned without transliteration in this case.

* **Removed: unused method newLineToArray()**

TextHelper::newLineToArray() and its wrapper in FrontendLoginRegisterPages were not used anywhere and have been removed.

* **Improved: the "pages" folder is read only once per request**

config/templatePages.php called getAllClasses() once per page, and every call read the "pages" folder again - 10 times on every request, because the module is autoloaded. The result is now cached, and only PHP files are used (new method InstallHelper::pageClassesFromFiles()).

* **Fixed: noindex pages were listed in the sitemap**

The registration, login and "request login data" pages were marked as noindex, but also included in the SeoMaestro sitemap, which search engines report as an error. All pages of the module are excluded from the sitemap now (new installations only).

* **Security: the deletion code is stored as a hash**

Like the recovery and unlock codes, only a SHA-256 hash of the account deletion code is stored in the database now, so a deletion link cannot be created from a database dump. The activation code stays as it is, because the reminder mails create the activation link from the stored code.

* **Fixed: wrong and outdated texts in the config files**

The description of the page "Create new login data" described the request page, the logout page description contained a grammar mistake, and the field descriptions did not mention that some codes are stored as a hash. Existing translations of these texts have to be updated. Already installed fields keep their old descriptions.

* **Fixed: the password confirmation could be left empty on registration**

The confirmation field was only required together with an "oldpass" field, which does not exist on the registration form, and the "equals" rule is skipped for empty values. So a registration with an empty confirmation was accepted. The confirmation is required on the registration form now.

* **Fixed: changing the e-mail address on the profile page forced a new password**

The new password and its confirmation were required as soon as the old password was entered. Since the old password is also needed to change the e-mail address or the username, users had to set a new password for that too. The new password is optional now, the confirmation is required if a new password has been entered, and the old password is still required for a new password.

* **Fixed: a deleted or unsupported field broke the registration and profile page**

A field selected in the module configuration which has been deleted afterwards, or a field type without a matching FrontendForms class, ended in a TypeError. Such fields are skipped now and a message is written to the log "form-fields".

* **Fixed: language not restored if building a cron mail failed**

sendReminderMail() and sendDeletionConfirmationMail() switch to the language of the recipient. If building the mail threw an exception, the language was not switched back. Both use try/finally now.

* **Removed: unused method createTfa()**

There is no field named "tfa", and "tfa_type" cannot be selected in the module configuration, so this method was never called.

* **Updated: German translations of the changed config texts**

The German translations of the changed page and field descriptions (config/templatePages.php, config/userFields.php) have been updated in languages/de.csv and in the RockLanguage files. A new unit test (ConfigTranslationsTest) checks that every translatable text of the config files has a German translation in both places.

* **Fixed: the frontend script was never cached**

The version in the query string of the frontend script contained the current time, so the script was loaded again on every page view. The version is now the module version plus the modification time of the file. The minified file (frontendloginregister-frontend.min.js) is loaded now if it exists - before, it was never used.

* **Fixed: assets inserted at every "</body>" and "</head>"**

If a page contained "</body>" or "</head>" in its content (fe in a code example or a textarea), the script and the stylesheet were inserted there too. Now the stylesheet is inserted only before the first "</head>" and the script only before the last "</body>" - the page content always lies between them (new class AssetHelper).

* **Fixed: deletion hint in the module configuration**

The hint "an unverified user account will be deleted X day(s) after the registration" was shown with an empty number of days if the deletion was disabled when the page was loaded. The backend script also replaced document.onreadystatechange (and so the handler of another script) and defined global functions. It has been rewritten: it uses addEventListener, has no globals, and updates the texts on page load and while typing.

* **Fixed: image preview with "remove" or "clear" in the field name**

removePreview() and removeImageTag() replaced the first occurrence of "remove"/"clear" in the id instead of its ending, so the preview did not react if the form id or the field name contained one of these words.

* **Added: JavaScript tests**

The JavaScript files are tested with Node's own test runner (tests/js, no npm packages needed). The tests run as part of "composer test" if Node.js is installed, otherwise they are skipped.

* **Changed: the JavaScript functions are in their own namespace**

The frontend functions showPreview(), removePreview() and removeImageTag() are no longer global functions, but members of the namespace object window.FrontendLoginRegister (fe FrontendLoginRegister.showPreview(event)). The inline event handlers of the profile image upload have been changed accordingly. The backend script adds no global names at all. If you call one of these functions in your own templates, use the new names.

* **Fixed: unverified accounts were never deleted if the deletion mail failed**

deleteUnverifiedUser() deleted an account only if the deletion confirmation mail could be sent. For an address the mail server rejects (fe a typo during the registration), the account was never deleted, and sending was tried again every hour. The account is deleted now in any case, and a failed mail is written to the log "account-cleanup".

* **Fixed: an error with one user stopped the whole cron job**

remindAccount() and deleteAccount() processed all users without error handling. An exception (fe an SMTP timeout) stopped the job for all following users and ended up in the request of the visitor who triggered LazyCron. Every user is processed separately now (new methods remindUsers() and deleteUsers()), and errors are written to the log "account-cleanup".

* **Fixed: remindUser() changed the language of the request**

remindUser() switched the language (including the locale) to the language of the reminded user for the rest of the request. This was not necessary, because sendReminderMail() switches the language itself and switches it back afterward.

* **Fixed: unsuitable pages in the "Redirection" setting**

The pages offered as redirect target after login contained unpublished pages and the 404 page, which end on a 404 page for normal users. They are excluded now (new method redirectPagesSelector()).

* **Fixed: template file not deleted during uninstallation**

uninstallTemplatesAndPages() built the file name from the template object. If the template did not exist anymore (fe after an aborted uninstallation), the file "templates/.php" was checked instead of the template file, so the file was left behind (new method deleteTemplateFile()).

* **Fixed: unreplaced placeholder [[DAYSTODELETE]] in the English reminder email**

The English default text of the reminder email contained the placeholder [[DAYSTODELETE]], which is not supported, so it appeared unreplaced in the mail. The sentence uses [[DELETEDATE]] now, like the German text. Already saved texts in the module configuration are not changed - please replace the placeholder there manually if you use the English default text.

* **Changed: lifetime of the deletion link is no longer hard-coded in the texts**

The deletion email supports the placeholder [[EXPIRATIONTIME]] now, and the default texts use it instead of "5 minutes". The "deletion link expired" message also uses the value of DELETION_LINK_LIFETIME (new method FrontendLoginRegisterPages::deletionLinkLifetimeText()).

* **Fixed: placeholder information of the email texts in the module configuration**

[[LOGINDATA]] and [[RESETTEXT]] had the same description, although they contain different texts - both are described correctly now. [[EXPIRATIONTIME]] is listed for the deletion email, and the key of [[LOGINTYPE]] does not contain a trailing space anymore. The German translations have been updated.

* **Fixed: wording of the default email texts**

English: removed the doubled word "account account", "login into" is "log in to" now, and the deletion confirmation says "was deleted on". The English language file declares the ProcessWire namespace like the German one. German: "Konto" is used consistently instead of a mix of "Konto" and "Account".

* **Removed: unused session-based account lock in LoginPage**

LoginPage::handleFailedLoginAttempt() locked an account only if a session entry with the submitted usernames/emails existed, but this entry was never written - neither by FrontendForms nor by this module - so the code was never executed. Accounts are locked by the failed-logins counter per account only (registerFailedLogin(), lockAccountAfterFailedLogins()), which also works across sessions. The method has been replaced by ajaxBodyAfterFailedLogin(), which only adds the body text again on Ajax submissions. LoginPage::arrayKeysMulti() and ArrayHelper::arrayKeysMulti(), which were only used there, have been removed. addLogFailedLoginAttempt() checks its conditions only once now.

## [2.1.1] 2026-12-11

* **Fixed: module could not be loaded on sites without Composer ("Class FrontendLoginRegister\InstallHelper not found")**

The constructor included config/templatePages.php, which calls getAllClasses() and therefore InstallHelper, before the class folders (helpers, pages, traits) were registered with the ProcessWire class loader. The test suite did not notice this, because it always uses the Composer autoloader. The folders are registered at the beginning of the constructor now, and getAllClasses() reads the pages folder via __DIR__. The new unit test ModuleClassLoadingTest checks that the constructor registers the folders before it uses any class or includes a config file, and that every class file can be found by the ProcessWire class loader.

* **Fixed: missing German translations**

24 texts of the module (fe "Superuser accounts cannot be deleted on the frontend...", the activation page buttons, the profile page notice about a changed e-mail address and the uninstall message) had no German translation in languages/de.csv and were shown in English. The new unit test ModuleTranslationsTest checks every translatable text of the module, the pages, traits, helpers and config files against languages/de.csv, so a new text without translation is noticed by the test suite.

* **Fixed: texts of the traits were not translated (fe the links inside the activation mail)**

The traits used $this->_() for their texts. ProcessWire looks up these translations in the file of the class using the trait and its parent classes, but never in the trait file, where the translations are stored - so texts like "I have registered for an account - activate my account now", the reminder and deletion mail subjects and the password field labels of the profile form were always shown in English. The traits use __() now, which takes the translation from the file it is written in. ModuleTranslationsTest checks that no trait uses $this->_() anymore and also covers __() calls.

## [2.2.0] 2026-12-12

* **Fixed: no space after the code in the TFA email**

The code for [[TFACODE]] was wrapped in a <div>. The default texts put the placeholder inside a paragraph, and a <div> is not allowed there, so the mail client closed the paragraph before the code and the space after it got lost. The code is wrapped in a <span> now (new method MailTextHelper::codeMarkup(), which also escapes the code). The saved mail texts do not have to be changed.

* **Tests: integration tests failed if a CAPTCHA was set in the FrontendForms config**

The test harnesses of RecoveryLogindataPage and UnlockAccountPage replace isValid(), so FrontendForms never built the CAPTCHA field, and render() failed with "Call to a member function setAttribute() on null" if fe the SliderCaptcha was selected globally. The harnesses disable the CAPTCHA now, because it is not part of these tests.

* **Added: main switch for the frontend component**

The first field of the module configuration is now a switch (InputfieldToggle) to turn the complete component off in the frontend if needed - without setting the pages to unpublished. It is switched on by default.
If it is switched off, all pages of the module are hidden, so they are no longer found by $pages->find() (fe the site search) or listed in menus, and visitors get the 404 page. Superusers can still view the pages and see a notice that the component is switched off. Pages which were already hidden before are marked as such and stay hidden when the component is switched on again - only the pages hidden by the switch become visible again. The LazyCron jobs keep running.
New helper FrontendSwitchHelper and AssetHelper::insertAfterOpeningTag(), covered by unit tests, and FrontendSwitchIntegrationTest. All new texts are translatable and translated into German. The switch is described in the README (section "Switching the frontend component on and off").

* **Changed: "Old password" is now called "Current password" on the profile page**

The label of the field for the password of the user in the "Change password" section of the profile form has been changed from "Old password" to "Current password" (German: "Aktuelles Passwort"), also in the error messages.
