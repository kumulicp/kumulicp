<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Organization\OrganizationFilter as Filter;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrganizationFilter extends Controller
{
    /**
     * Set the universal organization filter, or clear it with no organization.
     */
    public function update(Request $request, Filter $filter)
    {
        $data = $request->validate(['organization' => ['nullable', 'integer']]);

        if (! $filter->select($request->user(), $request, $data['organization'] ?? null)) {
            throw ValidationException::withMessages(['organization' => __('messages.rule.org_suborganization')]);
        }

        return back();
    }
}
