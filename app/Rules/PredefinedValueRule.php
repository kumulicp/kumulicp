<?php

namespace App\Rules;

use App\Support\InstanceSettings\PredefinedValues;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;

/**
 * The rules of a setting, for a value that holds predefined values such as `{url}` (docs/predefined-setting-values-plan.md).
 * The text is not what an app will have, so the rules (`url`, `max:255`, ...) are checked against it with each token
 * replaced by an example, and a token written wrong is refused with what it was probably meant to be.
 */
class PredefinedValueRule implements ValidationRule
{
    /**
     * @param  array<int, mixed>  $rules  the rules the setting has
     * @param  array<int, string>|null  $only  the tokens it allows, null for all of them
     */
    public function __construct(private array $rules, private ?array $only = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if ($mistake = PredefinedValues::mistake($value, $this->only)) {
            $fail($mistake['suggestion']
                ? __('admin.predefined_values.unknown', ['token' => '{'.$mistake['token'].'}', 'suggestion' => '{'.$mistake['suggestion'].'}'])
                : __('admin.predefined_values.not_allowed', ['token' => '{'.$mistake['token'].'}']));

            return;
        }

        // Under a name of its own: an attribute with a dot in it is a path, to the validator
        $validator = Validator::make(['value' => PredefinedValues::example($value, $this->only)], ['value' => $this->rules], [], ['value' => $attribute]);

        foreach ($validator->errors()->all() as $message) {
            $fail($message);
        }
    }
}
