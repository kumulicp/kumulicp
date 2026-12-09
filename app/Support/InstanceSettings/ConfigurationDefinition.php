<?php

namespace App\Support\InstanceSettings;

use App\AppPlan;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * The one shape of a configuration's definition, whoever declared it (docs/app-plan-settings-plan.md, Slice 1): a
 * profile's `$configurations`, a setting an extension adds, what the catalog detector works out for a chart, or a
 * setting a plan adds for itself. `normalize()` fills what a definition leaves out, and `rules()` and `cast()` are
 * what the admin's pages validate and store a value with, the instance's page and the plan's alike.
 *
 * What is declared is never overridden: the label, description and group come from the definition, else from
 * StandardSettings for a name every app shares, else from the name. Keys a definition has that are not listed here
 * (a plugin's own) are kept.
 */
final class ConfigurationDefinition
{
    /** Where a definition comes from */
    public const PROFILE = 'profile';

    public const PLAN = 'plan';

    private const STRING_TYPES = ['string', 'enum', 'password', 'textarea'];

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public static function normalize(string $name, array $raw, string $origin = self::PROFILE): array
    {
        $type = (string) ($raw['type'] ?? 'string');

        return array_merge($raw, [
            'name' => $name,
            'type' => $type,
            'default' => $raw['default'] ?? null,
            'label' => $raw['label'] ?? StandardSettings::label($name) ?? Str::headline($name),
            'description' => $raw['description'] ?? StandardSettings::description($name),
            'group' => $raw['group'] ?? StandardSettings::group($name) ?? self::guessGroup($name),
            'options' => $raw['options'] ?? null,
            'editor' => $raw['editor'] ?? null,
            'validations' => $raw['validations'] ?? '',
            'persistent' => (bool) ($raw['persistent'] ?? false),
            'personalized' => (bool) ($raw['personalized'] ?? false),
            'aspect' => $raw['aspect'] ?? null,
            'secret' => $type === 'password' || (bool) ($raw['secret'] ?? false),
            'origin' => $origin,
        ]);
    }

    /**
     * Whether the customer may change a configuration for an app on the plan (docs/app-plan-settings-plan.md, Slice 6):
     * what the plan chose for it (`customerEditable.<name>`), else what the profile's definition says. A plan that
     * says nothing leaves it to the profile.
     *
     * @param  array<string, mixed>|null  $definition
     */
    public static function personalized(?array $definition, ?AppPlan $plan, string $name): bool
    {
        $chosen = (array) Arr::get((array) $plan?->settings, 'customerEditable', []);

        return array_key_exists($name, $chosen)
            ? (bool) $chosen[$name]
            : (bool) Arr::get((array) $definition, 'personalized', false);
    }

    /**
     * A name's first part, as the pages grouped them before there were standard names.
     */
    private static function guessGroup(string $name): string
    {
        return str_contains($name, '-') ? Str::before($name, '-') : 'general';
    }

    /**
     * The rules a value of the definition is validated with: its own, and the one its type implies.
     *
     * An app's pin is a value, so only text may be empty. A plan may keep a blank (`$blank`): one that declares no rules
     * of its own is then allowed to be empty, whatever its type but a switch, and what it declares is taken as it is.
     *
     * @param  array<string, mixed>  $definition
     * @return array<int, mixed>
     */
    public static function rules(array $definition, bool $blank = false): array
    {
        $type = (string) ($definition['type'] ?? 'string');
        $rules = $definition['validations'] ?? [];
        $rules = is_array($rules) ? $rules : array_filter(explode('|', (string) $rules));

        if ($blank) {
            $rules = $rules === [] && $type !== 'bool' ? ['nullable'] : $rules;
        } elseif (! in_array($type, self::STRING_TYPES, true)) {
            $rules = array_values(array_filter($rules, fn ($rule) => $rule !== 'nullable'));
        }

        $implied = ['int' => 'integer', 'bool' => 'boolean', 'yaml' => 'array', 'json' => 'json'][$type] ?? 'string';

        return in_array($implied, $rules, true) ? $rules : [...$rules, $implied];
    }

    /**
     * A value as the configuration's type keeps it: a number, a switch, a list, JSON as it decodes, a password encrypted.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function cast(array $definition, mixed $value): mixed
    {
        return match ($definition['type'] ?? 'string') {
            'int' => (int) $value,
            'bool' => in_array($value, [true, 1, '1', 'on'], true),
            'yaml' => (array) $value,
            'json' => json_decode((string) $value, true),
            'password' => Crypt::encryptString((string) $value),
            default => (string) ($value ?? ''),
        };
    }
}
