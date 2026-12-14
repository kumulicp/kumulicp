<?php

namespace App\Support\InstanceSettings;

/**
 * The settings a chart has that a plan can add for itself, read from the chart's default values and, when it has one,
 * its values.schema.json (docs/plan-config-drafts-plan.md, section 6).
 *
 * A plan-added setting is written into the chart's values at its name with the dashes turned into dots
 * (`ingress-tls-enabled` is `ingress.tls.enabled`, see HelmChart::valuesWithAdditionalConfigs()), so a setting is
 * listed under the name that gives its path back. What can't be given back is left out: lists, maps with nothing
 * under them, and keys that contain a dash or a dot themselves.
 */
final class ChartSettingsCatalog
{
    /** How deep a path may go, so a recursive schema can't run away */
    private const MAX_DEPTH = 8;

    /** The most settings a chart lists */
    private const MAX_SETTINGS = 2000;

    /**
     * @param  array<string, mixed>  $values  the chart's values.yaml
     * @param  array<string, mixed>|null  $schema  the chart's values.schema.json
     * @return array<int, array{name: string, path: string, type: string, default: mixed, description: string|null, options: array<int, mixed>|null}>
     */
    public function settings(array $values, ?array $schema = null): array
    {
        $settings = [];

        $this->walk($values, $schema, [], $settings);

        usort($settings, fn (array $a, array $b) => strcmp($a['path'], $b['path']));

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $values  the defaults at this level
     * @param  array<string, mixed>|null  $schema  the schema of this level
     * @param  array<int, string>  $segments  the path to this level
     * @param  array<int, array<string, mixed>>  $settings
     */
    private function walk(array $values, ?array $schema, array $segments, array &$settings): void
    {
        if (count($segments) >= self::MAX_DEPTH) {
            return;
        }

        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];

        foreach (array_unique([...array_keys($values), ...array_keys($properties)]) as $key) {
            $key = (string) $key;

            if (count($settings) >= self::MAX_SETTINGS) {
                return;
            }

            // The name turns every dash into a dot, so a key with either can't be given back, and a plan only takes a
            // name that starts with a letter (PlanSettingsForm::NAME)
            if (! preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $key)) {
                continue;
            }

            $has_default = array_key_exists($key, $values);
            $default = $values[$key] ?? null;
            $child_schema = is_array($properties[$key] ?? null) ? $properties[$key] : null;
            $path = [...$segments, $key];

            // A map is walked into, whether the defaults or only the schema say what is in it
            if ($this->isMap($default) || ($default === null && is_array($child_schema['properties'] ?? null))) {
                $this->walk(is_array($default) ? $default : [], $child_schema, $path, $settings);

                continue;
            }

            // Lists and empty maps have nothing a single value could be given for
            if (is_array($default) || is_object($default) || in_array($this->schemaType($child_schema), ['array', 'object'], true)) {
                continue;
            }

            $settings[] = $this->setting($path, $has_default ? $default : ($child_schema['default'] ?? null), $child_schema);
        }
    }

    /**
     * @param  array<int, string>  $path
     * @param  array<string, mixed>|null  $schema
     * @return array{name: string, path: string, type: string, default: mixed, description: string|null, options: array<int, mixed>|null}
     */
    private function setting(array $path, mixed $default, ?array $schema): array
    {
        $options = $this->options($schema);

        return [
            'name' => implode('-', $path),
            'path' => implode('.', $path),
            'type' => $options !== null ? 'enum' : $this->type($default, $schema),
            'default' => $default,
            'description' => $this->description($schema),
            'options' => $options,
        ];
    }

    // The type a plan setting has: the schema's when it names one, else what the default is
    private function type(mixed $default, ?array $schema): string
    {
        $type = $this->schemaType($schema);

        if ($type === 'boolean' || (! $type && is_bool($default))) {
            return 'bool';
        }

        // A number the default shows has a fraction can't be an int
        if ($type === 'integer' || ($type === 'number' && ! is_float($default)) || (! $type && is_int($default))) {
            return 'int';
        }

        return is_string($default) && str_contains($default, "\n") ? 'textarea' : 'string';
    }

    // What a chart limits a setting to, if it does and a plan setting can hold them: a choice is kept as text, so
    // only a list of strings is one (a number the chart limits to is left a number)
    private function options(?array $schema): ?array
    {
        $enum = $schema['enum'] ?? null;

        if (! is_array($enum) || ! array_is_list($enum) || $enum === [] || array_filter($enum, fn ($option) => ! is_string($option))) {
            return null;
        }

        return $enum;
    }

    private function description(?array $schema): ?string
    {
        foreach (['description', 'title'] as $key) {
            if (isset($schema[$key]) && is_string($schema[$key]) && trim($schema[$key]) !== '') {
                return trim($schema[$key]);
            }
        }

        return null;
    }

    // The schema's type, or its first when it has several and null is one of them
    private function schemaType(?array $schema): ?string
    {
        $type = $schema['type'] ?? null;

        if (is_array($type)) {
            $named = array_values(array_filter($type, fn ($candidate) => is_string($candidate) && $candidate !== 'null'));
            $type = $named[0] ?? null;
        }

        return is_string($type) ? $type : null;
    }

    // A map with something in it, as opposed to a list or an empty one
    private function isMap(mixed $value): bool
    {
        return is_array($value) && $value !== [] && ! array_is_list($value);
    }
}
