<?php

namespace App\Rules;

use App\Organization;
use App\Support\Facades\AccountManager;
use Illuminate\Contracts\Validation\Rule;

class GroupNameNotUsed implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct(private ?Organization $organization = null)
    {
        //
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        // The same name can be used in another organization, so only the one the group is for counts
        $groups = $this->organization ? AccountManager::account($this->organization)->groups() : AccountManager::groups();

        return is_null($groups->find($value));
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('messages.rule.group_name_not_used');
    }
}
