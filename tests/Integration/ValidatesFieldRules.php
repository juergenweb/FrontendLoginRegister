<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

use Valitron\Validator;

/**
 * Validate simulated values against the validation rules of the fields of a form, in the same way
 * as FrontendForms does, but without the submission guards (CSRF token, timing, form id), which
 * cannot be passed in a CLI test. Fields without a simulated value are not validated - FrontendForms
 * removes the rules of fields that are not inside the POST data too.
 * Only for harness classes extending a FrontendForms form.
 */
trait ValidatesFieldRules
{
    /**
     * @param array<string, string> $values - by field name without the form id
     * @return array - the errors by prefixed field name
     */
    public function validateFieldRules(array $values): array
    {
        $data = [];
        foreach ($values as $name => $value) {
            $data[$this->getID() . '-' . $name] = $value;
        }
        $v = new Validator($data);
        foreach ($this->formElements as $element) {
            if (!method_exists($element, 'getRules')) {
                continue;
            }
            $name = (string)$element->getAttribute('name');
            if (!array_key_exists($name, $data)) {
                continue;
            }
            foreach ($element->getRules() as $validatorName => $parameters) {
                $v->rule($validatorName, $name, ...($parameters['options'] ?? []));
            }
        }
        $v->validate();
        return $v->errors();
    }
}
