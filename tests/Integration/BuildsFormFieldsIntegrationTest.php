<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/BuildsFormFieldsHarness.php';

use ProcessWire\User;

/**
 * Integration coverage for the BuildsFormFields trait:
 * - The password confirmation is required on the registration form.
 * - On the profile form, the old password alone (fe to confirm a new e-mail address) does not
 *   force the user to set a new password, but a new password still needs the confirmation.
 * - Deleted fields and fields without a matching FrontendForms class are skipped instead of
 *   making the whole page fail.
 */
final class BuildsFormFieldsIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

    private string $password = '';

    protected function tearDown(): void
    {
        if (FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown();
            return;
        }
        $this->wire('users')->setCurrentUser($this->wire('users')->getGuestUser());
        foreach ($this->createdUsers as $user) {
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];
        unset($_REQUEST['flr-fields-form-form_id']);
        parent::tearDown();
    }

    public function testThePasswordConfirmationIsRequiredOnTheRegistrationForm(): void
    {
        $form = new BuildsFormFieldsHarness();
        $form->callCreatePass();

        $errors = $form->validateFieldRules(['pass' => $this->strongPassword(), 'pass-confirm' => '']);

        $this->assertArrayHasKey('flr-fields-form-pass-confirm', $errors);
    }

    public function testAMatchingPasswordConfirmationIsAcceptedOnTheRegistrationForm(): void
    {
        $form = new BuildsFormFieldsHarness();
        $form->callCreatePass();

        $password = $this->strongPassword();
        $errors = $form->validateFieldRules(['pass' => $password, 'pass-confirm' => $password]);

        $this->assertArrayNotHasKey('flr-fields-form-pass-confirm', $errors);
    }

    public function testTheOldPasswordAloneDoesNotForceANewPasswordOnTheProfileForm(): void
    {
        $this->loginTestUser();
        $form = new BuildsFormFieldsHarness();
        $form->callCreatePass('input_profile');

        $errors = $form->validateFieldRules(['oldpass' => $this->password, 'pass' => '', 'pass-confirm' => '']);

        $this->assertSame([], $errors);
    }

    public function testANewPasswordNeedsTheConfirmationOnTheProfileForm(): void
    {
        $this->loginTestUser();
        $form = new BuildsFormFieldsHarness();
        $form->callCreatePass('input_profile');

        $errors = $form->validateFieldRules([
            'oldpass' => $this->password,
            'pass' => $this->strongPassword(),
            'pass-confirm' => '',
        ]);

        $this->assertArrayHasKey('flr-fields-form-pass-confirm', $errors);
    }

    public function testANewPasswordStillNeedsTheOldPasswordOnTheProfileForm(): void
    {
        $this->loginTestUser();
        $form = new BuildsFormFieldsHarness();
        $form->callCreatePass('input_profile');

        $newPassword = $this->strongPassword();
        $errors = $form->validateFieldRules(['oldpass' => '', 'pass' => $newPassword, 'pass-confirm' => $newPassword]);

        $this->assertArrayHasKey('flr-fields-form-oldpass', $errors);
    }

    public function testThePasswordOfTheUserIsLabelledAsCurrentPasswordOnTheProfileForm(): void
    {
        $this->loginTestUser();
        $form = new BuildsFormFieldsHarness();
        $form->callCreatePass('input_profile');

        $this->assertSame('Current password', $form->getFormelementByName('oldpass')->getLabel()->getText());
    }

    public function testDeletedAndUnsupportedFieldsAreSkipped(): void
    {
        // admin_theme is a FieldtypeModule field, which has no matching FrontendForms class
        $unsupported = $this->wire('fields')->get('admin_theme');
        if (!$unsupported) {
            $this->markTestSkipped('The field "admin_theme" does not exist on this site.');
        }
        $email = $this->wire('fields')->get('email');

        $form = new BuildsFormFieldsHarness();
        $form->loginregisterConfig = ['input_test' => [999999999, $unsupported->id, $email->id]];
        $form->callCreateFormFields('input_test');

        $this->assertFalse($form->getFormelementByName('admin_theme'));
        $this->assertNotFalse($form->getFormelementByName('email'));
        $this->assertCount(2, $form->loggedMessages);
    }

    private function loginTestUser(): User
    {
        $this->password = $this->strongPassword();
        $user = new User();
        $user->of(false);
        $user->name = 'flr-integration-test-' . bin2hex(random_bytes(4));
        $user->email = $user->name . '@example.com';
        $user->pass = $this->password;
        $guestRole = $this->wire('roles')->get('guest');
        if ($guestRole->id) {
            $user->addRole($guestRole);
        }
        $user->save();
        $this->createdUsers[] = $user;
        $this->wire('users')->setCurrentUser($user);
        return $user;
    }

    private function strongPassword(): string
    {
        return 'Fl7!' . bin2hex(random_bytes(6)) . 'Qz9#';
    }
}
