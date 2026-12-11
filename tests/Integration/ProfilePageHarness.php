<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendLoginRegister\ProfilePage;
use ProcessWire\Page;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ValidatesFieldRules.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Test harness for ProfilePage.
 * Uses the real constructor (so the form fields are built from the module configuration of the
 * site) and must therefore only be created while a user is logged in.
 * - Submitted values are simulated (submittedValue()/getValue()), fields without a simulated
 *   value keep the stored value of the user.
 * - isValid() can be forced to true to simulate a valid submission.
 * - Redirects are recorded instead of being executed (a redirect exits the process).
 * - validateFieldRules() (see ValidatesFieldRules) runs the validation rules of the form fields
 *   against simulated values.
 */
class ProfilePageHarness extends ProfilePage
{
    use ValidatesFieldRules;

    private bool $simulateSubmission = false;

    /** @var array<string, string> - simulated values by field name without the form id */
    private array $simulatedValues = [];

    /** @var array<string, string> - simulated uploaded image file names by image field name */
    public array $uploadedImages = [];

    /** @var string[] */
    public array $redirects = [];

    public function simulateSubmission(array $values = [], bool $valid = true): self
    {
        $this->simulatedValues = $values;
        $this->simulateSubmission = $valid;
        return $this;
    }

    public function isValid(): bool
    {
        return $this->simulateSubmission;
    }

    protected function submittedValue(string $name): ?string
    {
        return $this->simulatedValues[$name] ?? null;
    }

    public function getValue(string $name): string|array|null
    {
        $name = str_replace($this->getID() . '-', '', $name);
        if (array_key_exists($name, $this->simulatedValues)) {
            return $this->simulatedValues[$name];
        }
        // not submitted: keep the stored value of the user
        $fieldName = ($name === 'username') ? 'name' : $name;
        $value = $this->user->getUnformatted($fieldName);
        if ($value instanceof Page) {
            return (string)$value->id;
        }
        return is_scalar($value) ? (string)$value : null;
    }

    protected function uploadedProfileImageName(string $fieldname): string
    {
        return $this->uploadedImages[$fieldname] ?? '';
    }

    protected function profileImageRemovalRequested(string $fieldname): bool
    {
        return false;
    }

    protected function redirectAfterSaving(string $url): void
    {
        $this->redirects[] = $url;
    }

    public function callRequireCurrentPasswordForAccountDataChanges(): void
    {
        $this->requireCurrentPasswordForAccountDataChanges();
    }

    public function callSaveProfileImage(\ProcessWire\User $user): void
    {
        $this->saveProfileImage($user);
    }

    public function tempDirPath(): string
    {
        return $this->profileImageTempDirPath();
    }

    /** @return string[] */
    public function imageFieldNames(): array
    {
        return $this->image_fields;
    }
}
