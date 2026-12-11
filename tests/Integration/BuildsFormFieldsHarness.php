<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use FrontendForms\Form;
use FrontendLoginRegister\BuildsFormFields;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/ValidatesFieldRules.php';

// Without a configured ProcessWire installation the parent classes of this harness do not exist,
// so stop here - the tests using it are skipped by IntegrationTestCase anyway.
if (FLR_INTEGRATION_PW_ROOT === null) {
    return;
}

/**
 * Minimal FrontendForms form using the BuildsFormFields trait, so the field factory methods can be
 * tested independently of the module configuration of the site (which fields are selected for the
 * registration and the profile form).
 */
class BuildsFormFieldsHarness extends Form
{
    use BuildsFormFields;
    use ValidatesFieldRules;

    public array $loginregisterConfig = [];
    public array $image_fields = [];

    /** @var string[] */
    public array $loggedMessages = [];

    public function __construct(string $id = 'flr-fields-form')
    {
        // FrontendForms reads the id of the submitted form from the request when a field is
        // created and prefixes the field name of the "equals" rule with it. Without a request
        // (CLI) the prefix is empty, and the password confirmation would be compared with a
        // field named "-<form id>-pass" instead of the password field.
        $_REQUEST[$id . '-form_id'] = $id;
        parent::__construct($id);
    }

    public function callCreatePass(?string $type = null): void
    {
        $this->createPass($type);
    }

    public function callCreateFormFields(string $needle): void
    {
        $this->createFormFields($needle, $this);
    }

    /**
     * Record log entries instead of writing them to the log file
     * @param string $message
     * @return void
     */
    protected function logSkippedFormField(string $message): void
    {
        $this->loggedMessages[] = $message;
    }
}
