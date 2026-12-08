<?php

namespace App\Support\Volumes;

use Illuminate\Validation\Rule;

/**
 * The rules for a form that gives an app's chart a volume that already exists, under a name chosen on
 * purpose (a restore on another cluster comes back under its own claim, and a chart that made a claim of the
 * same name would collide with it). Only a volume that takes a claim (Volume::takesClaim()) can be given one.
 */
final class VolumeRules
{
    public const ACCESS_MODES = ['ReadWriteOnce', 'ReadWriteMany', 'ReadWriteOncePod', 'ReadOnlyMany'];

    /** How a volume that follows the quota is sized: by the subscription, or by what it holds */
    public const SIZINGS = ['quota', 'usage'];

    // Names of claims and storage classes are DNS subdomain names
    private const NAME = '/^[a-z0-9]([-a-z0-9.]*[a-z0-9])?$/';

    /**
     * The rules for the fields under $prefix when the form is part of a bigger one ('storage.').
     *
     * @return array<string, mixed>
     */
    public static function rules(string $prefix = ''): array
    {
        $rules = [
            // Not a default: moving to an empty volume has to be what was meant
            'volume' => ['required', Rule::in(['existing', 'new'])],
            'claim' => ['required_if:volume,existing', 'nullable', 'string', 'max:253', 'regex:'.self::NAME],
            'access_mode' => ['nullable', Rule::in(self::ACCESS_MODES)],
            'storage_class' => ['nullable', 'string', 'max:253', 'regex:'.self::NAME],
            'size' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];

        $prefixed = [];

        foreach ($rules as $field => $field_rules) {
            // A rule that names the other field names it where it now is
            $prefixed[$prefix.$field] = array_map(
                fn ($rule) => is_string($rule) ? str_replace('required_if:volume,', "required_if:{$prefix}volume,", $rule) : $rule,
                $field_rules,
            );
        }

        return $prefixed;
    }

    /**
     * Blank follows the plan, then the server.
     *
     * @return array<int, mixed>
     */
    public static function sizingRules(): array
    {
        return ['nullable', Rule::in(self::SIZINGS)];
    }

    /**
     * The rules for this volume: one that can't be given a claim can only start with a new volume.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(Volume $volume, string $prefix = ''): array
    {
        $rules = self::rules($prefix);

        if (! $volume->takesClaim()) {
            $rules["{$prefix}volume"] = ['required', Rule::in(['new'])];
            $rules["{$prefix}claim"] = ['prohibited'];
        }

        return $rules;
    }
}
