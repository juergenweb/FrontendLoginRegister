<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ProfilePageHarness.php';

use ProcessWire\HookEvent;
use ProcessWire\User;
use ProcessWire\WireException;
use function ProcessWire\wire;

/**
 * Integration coverage for ProfilePage:
 * - A new password can only be set together with the correct old password (the old password
 *   field was bound to a field that does not exist, so it was never required).
 * - Changing the e-mail address or the username needs the current password, and an info mail
 *   is sent to the old e-mail address after the e-mail address has been changed.
 * - A username of another user is rejected by the validation, and a failing save shows an error
 *   instead of an exception.
 * - A new profile image with the same file name as the old one is kept after saving.
 *
 * The fields of the profile form depend on the module configuration of the site, so tests for
 * fields which are not part of the profile form are skipped.
 */
final class ProfilePageIntegrationTest extends IntegrationTestCase
{
    /** @var User[] */
    private array $createdUsers = [];

    private array $hookIds = [];

    /** @var string[] */
    private array $tmpFiles = [];

    private string $password = '';

    protected function tearDown(): void
    {
        if (FLR_INTEGRATION_PW_ROOT === null) {
            parent::tearDown();
            return;
        }
        foreach ($this->hookIds as $hookId) {
            wire()->removeHook($hookId);
        }
        $this->hookIds = [];
        $this->wire('users')->setCurrentUser($this->wire('users')->getGuestUser());
        foreach ($this->createdUsers as $user) {
            $this->wire('pages')->uncache($user);
            $fresh = $this->wire('users')->get($user->id);
            if ($fresh->id) {
                $this->wire('users')->delete($fresh);
            }
        }
        $this->createdUsers = [];
        foreach ($this->tmpFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tmpFiles = [];

        parent::tearDown();
    }

    public function testANewPasswordWithoutTheOldPasswordIsRejected(): void
    {
        $this->loginTestUser();
        $page = new ProfilePageHarness();
        $this->skipWithoutField($page, 'pass');

        $newPassword = $this->strongPassword();
        $errors = $page->validateFieldRules([
            'oldpass' => '',
            'pass' => $newPassword,
            'pass-confirm' => $newPassword,
        ]);

        $this->assertArrayHasKey('profile-form-oldpass', $errors);
    }

    public function testANewPasswordWithAWrongOldPasswordIsRejected(): void
    {
        $this->loginTestUser();
        $page = new ProfilePageHarness();
        $this->skipWithoutField($page, 'pass');

        $newPassword = $this->strongPassword();
        $errors = $page->validateFieldRules([
            'oldpass' => 'wrong-' . $this->password,
            'pass' => $newPassword,
            'pass-confirm' => $newPassword,
        ]);

        $this->assertArrayHasKey('profile-form-oldpass', $errors);
    }

    public function testANewPasswordWithTheCorrectOldPasswordIsAccepted(): void
    {
        $this->loginTestUser();
        $page = new ProfilePageHarness();
        $this->skipWithoutField($page, 'pass');

        $newPassword = $this->strongPassword();
        $errors = $page->validateFieldRules([
            'oldpass' => $this->password,
            'pass' => $newPassword,
            'pass-confirm' => $newPassword,
        ]);

        $this->assertArrayNotHasKey('profile-form-oldpass', $errors);
    }

    public function testAProfileFormWithEmailOrUsernameAlwaysHasACurrentPasswordField(): void
    {
        $this->loginTestUser();
        $page = new ProfilePageHarness();
        if (!$page->getFormelementByName('email') && !$page->getFormelementByName('username')) {
            $this->markTestSkipped('The profile form contains neither the e-mail nor the username field.');
        }

        $this->assertNotFalse($page->getFormelementByName('oldpass'));
    }

    public function testChangingTheEmailAddressNeedsTheCurrentPassword(): void
    {
        $user = $this->loginTestUser();
        $page = new ProfilePageHarness();
        $this->skipWithoutField($page, 'email');

        $values = ['email' => 'new-' . $user->email, 'oldpass' => ''];
        $page->simulateSubmission($values, false);
        $page->callRequireCurrentPasswordForAccountDataChanges();

        $this->assertArrayHasKey('profile-form-oldpass', $page->validateFieldRules($values));
    }

    public function testChangingTheEmailAddressWithTheCurrentPasswordIsAccepted(): void
    {
        $user = $this->loginTestUser();
        $page = new ProfilePageHarness();
        $this->skipWithoutField($page, 'email');

        $values = ['email' => 'new-' . $user->email, 'oldpass' => $this->password];
        $page->simulateSubmission($values, false);
        $page->callRequireCurrentPasswordForAccountDataChanges();

        $this->assertArrayNotHasKey('profile-form-oldpass', $page->validateFieldRules($values));
    }

    public function testChangingTheUsernameNeedsTheCurrentPassword(): void
    {
        $user = $this->loginTestUser();
        $page = new ProfilePageHarness();
        $this->skipWithoutField($page, 'username');

        $values = ['username' => $user->name . '-new', 'oldpass' => ''];
        $page->simulateSubmission($values, false);
        $page->callRequireCurrentPasswordForAccountDataChanges();

        $this->assertArrayHasKey('profile-form-oldpass', $page->validateFieldRules($values));
    }

    public function testKeepingEmailAndUsernameDoesNotNeedTheCurrentPassword(): void
    {
        $user = $this->loginTestUser();
        $page = new ProfilePageHarness();
        if (!$page->getFormelementByName('email') && !$page->getFormelementByName('username')) {
            $this->markTestSkipped('The profile form contains neither the e-mail nor the username field.');
        }

        $values = ['oldpass' => ''];
        if ($page->getFormelementByName('email')) {
            $values['email'] = $user->email;
        }
        if ($page->getFormelementByName('username')) {
            $values['username'] = $user->name;
        }
        $page->simulateSubmission($values, false);
        $page->callRequireCurrentPasswordForAccountDataChanges();

        $this->assertArrayNotHasKey('profile-form-oldpass', $page->validateFieldRules($values));
    }

    public function testTheUsernameOfAnotherUserIsRejected(): void
    {
        $other = $this->createTestUser();
        $this->loginTestUser();
        $page = new ProfilePageHarness();
        $this->skipWithoutField($page, 'username');

        $errors = $page->validateFieldRules(['username' => $other->name, 'oldpass' => $this->password]);

        $this->assertArrayHasKey('profile-form-username', $errors);
    }

    public function testAFailingSaveShowsAnErrorInsteadOfAnException(): void
    {
        $user = $this->loginTestUser();
        $page = new ProfilePageHarness();
        // a duplicate username cannot be used for this: ProcessWire keeps the old name and saves
        // the rest of the user in this case
        $userId = $user->id;
        $this->hookIds[] = wire()->addHookBefore('Pages::save', function (HookEvent $event) use ($userId) {
            $saved = $event->arguments(0);
            if ($saved && (int)$saved->id === $userId) {
                throw new WireException('flr test: save failure');
            }
        });

        $page->simulateSubmission([]);
        $page->render();

        $this->assertSame([], $page->redirects);
    }

    public function testChangingTheEmailAddressSendsAnInfoMailToTheOldAddress(): void
    {
        $user = $this->loginTestUser();
        $oldEmail = $user->email;
        $page = new ProfilePageHarness();
        $this->skipWithoutField($page, 'email');

        $recipients = [];
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use (&$recipients) {
            $recipients = array_merge($recipients, array_keys((array)$event->object->to));
            $event->replace = true;
            $event->return = 1;
        });

        $newEmail = 'new-' . $oldEmail;
        $page->simulateSubmission(['email' => $newEmail]);
        $page->render();

        $this->assertCount(1, $page->redirects);
        $this->wire('pages')->uncache($user);
        $this->assertSame($newEmail, $this->wire('users')->get($user->id)->email);
        $this->assertSame([$oldEmail], $recipients);
    }

    public function testSavingWithoutChangingTheEmailAddressSendsNoMail(): void
    {
        $this->loginTestUser();
        $page = new ProfilePageHarness();

        $mails = 0;
        $this->hookIds[] = wire()->addHookBefore('WireMail::send', function (HookEvent $event) use (&$mails) {
            $mails++;
            $event->replace = true;
            $event->return = 1;
        });

        $page->simulateSubmission([]);
        $page->render();

        $this->assertCount(1, $page->redirects);
        $this->assertSame(0, $mails);
    }

    public function testANewProfileImageWithTheSameFileNameIsKept(): void
    {
        $user = $this->loginTestUser();
        $page = new ProfilePageHarness();
        $imageFields = $page->imageFieldNames();
        if (!$imageFields) {
            $this->markTestSkipped('The profile form contains no image field.');
        }
        $fieldName = $imageFields[0];

        // the old image
        $oldImage = $this->wire('files')->tempDir('flrProfilePageTest')->get() . 'avatar.png';
        file_put_contents($oldImage, $this->png(1));
        $this->tmpFiles[] = $oldImage;
        $user->of(false);
        $user->getUnformatted($fieldName)->add($oldImage);
        $user->save($fieldName);
        $this->assertCount(1, $user->getUnformatted($fieldName));

        // the new image with the same file name, uploaded to the visitor's temp folder
        $newData = $this->png(2);
        $uploaded = $page->tempDirPath() . 'avatar.png';
        file_put_contents($uploaded, $newData);
        $this->tmpFiles[] = $uploaded;
        $page->uploadedImages[$fieldName] = 'avatar.png';

        $page->callSaveProfileImage($user);
        $user->save();

        $this->wire('pages')->uncache($user);
        $images = $this->wire('users')->get($user->id)->getUnformatted($fieldName);
        $this->assertCount(1, $images);
        $file = $images->first()->filename;
        $this->assertFileExists($file);
        $this->assertSame($newData, file_get_contents($file));
    }

    private function skipWithoutField(ProfilePageHarness $page, string $name): void
    {
        if (!$page->getFormelementByName($name)) {
            $this->markTestSkipped('The profile form does not contain the field "' . $name . '".');
        }
    }

    private function createTestUser(): User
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
        return $user;
    }

    private function loginTestUser(): User
    {
        $user = $this->createTestUser();
        $this->wire('users')->setCurrentUser($user);
        return $user;
    }

    private function strongPassword(): string
    {
        return 'Fl7!' . bin2hex(random_bytes(6)) . 'Qz9#';
    }

    /**
     * A small, valid PNG of the given width (1 or 2 pixels), so old and new image differ
     */
    private function png(int $width): string
    {
        $data = [
            1 => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgYGAAAAAEAAH2FzhVAAAAAElFTkSuQmCC',
            2 => 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAIAAAB7QOjdAAAAC0lEQVR4nGNgAAMAAAcAAbKGrPQAAAAASUVORK5CYII=',
        ];
        return (string)base64_decode($data[$width]);
    }
}
