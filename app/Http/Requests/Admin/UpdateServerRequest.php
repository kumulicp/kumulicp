<?php

namespace App\Http\Requests\Admin;

use App\Support\Volumes\VolumeRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Route is already gated by the 'can:admin' middleware group.
        return true;
    }

    public function rules(): array
    {
        $server = $this->route('server');

        return [
            'name' => 'string|required',
            'host' => 'string|required',
            'address' => 'string|required',
            'ip' => 'string|required',
            'internal_address' => 'string|required',
            'ca_cert' => 'nullable|string',
            'settings' => 'array|nullable',
            // The settings are free-form (what each driver reads varies). A key with a rule of its own
            // makes validated() drop the keys without one, so every key has to be named by a rule.
            'settings.*' => 'nullable',
            'settings.volume_sizing' => ['nullable', Rule::in(VolumeRules::SIZINGS)],
            'default_backup_server' => 'nullable|exists:servers,id',
            'is_backup_server' => 'nullable|boolean',
            // Which app servers can reach it. A database server has to say, as that can't be told from the
            // server itself; an SSO server with none is reachable from all of them
            'app_servers' => [Rule::requiredIf(fn () => $server?->type === 'database'), 'nullable', 'array', ...($server?->type === 'database' ? ['min:1'] : [])],
            'app_servers.*' => [Rule::exists('servers', 'id')->where('type', 'web')],
            // Blank means "leave unchanged" once a value has been saved —
            // only require it the first time this credential is set. What
            // these hold varies per driver — see each Profile::description().
            'api_key' => [Rule::requiredIf(fn () => ! $server?->api_key), 'nullable', 'string'],
            'api_secret' => [Rule::requiredIf(fn () => ! $server?->api_secret), 'nullable', 'string'],
        ];
    }
}
