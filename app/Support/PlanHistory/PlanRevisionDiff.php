<?php

namespace App\Support\PlanHistory;

use App\AppPlan;
use App\Support\Facades\Application;
use Illuminate\Support\Str;
use Throwable;

/**
 * What differs between two states of a plan, as rows the history page shows: the setting, and what it was and is.
 * The value of a password (and of anything named like a secret) is never shown, only that it changed.
 */
final class PlanRevisionDiff
{
    /** What is shown in place of a value that is not shown */
    public const HIDDEN = '••••••';

    private const SECRET_NAME = '/password|secret|token/i';

    /**
     * @param  array<string, mixed>|null  $before  null for a plan that had no state before
     * @param  array<string, mixed>  $after
     * @return array<int, array{path: string, label: string, from: string|null, to: string|null, hidden: bool}>
     */
    public function rows(AppPlan $plan, ?array $before, array $after): array
    {
        $secrets = $this->passwords($plan, $before, $after);
        $old = PlanSnapshot::leaves($before ?? []);
        $new = PlanSnapshot::leaves($after);
        $rows = [];

        foreach (PlanSnapshot::changed($before, $after) as $path) {
            $hidden = $this->hidden($path, $secrets);

            $rows[] = [
                'path' => $path,
                'label' => $this->label($path),
                'from' => $this->shown($old, $path, $hidden),
                'to' => $this->shown($new, $path, $hidden),
                'hidden' => $hidden,
            ];
        }

        return $rows;
    }

    /**
     * The names of the configurations that hold a password: the plan's own and, as they may have changed since, the
     * ones the states being compared added.
     *
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     * @return array<int, string>
     */
    private function passwords(AppPlan $plan, ?array $before, array $after): array
    {
        $definitions = [
            ...$this->declared($plan),
            ...(array) ($before['settings']['additionalConfigs'] ?? []),
            ...(array) ($after['settings']['additionalConfigs'] ?? []),
            ...$plan->additionalConfigs(),
        ];

        $names = [];

        foreach ($definitions as $name => $definition) {
            if (is_array($definition) && (($definition['type'] ?? null) === 'password' || ! empty($definition['secret']))) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    private function declared(AppPlan $plan): array
    {
        try {
            return Application::configurations($plan->application, $plan, true);
        } catch (Throwable) {
            // A plan whose app has no profile still has a history to look at
            return [];
        }
    }

    /**
     * @param  array<int, string>  $passwords
     */
    private function hidden(string $path, array $passwords): bool
    {
        if (str_starts_with($path, 'settings.configurations.') && in_array(substr($path, strlen('settings.configurations.')), $passwords, true)) {
            return true;
        }

        return (bool) preg_match(self::SECRET_NAME, (string) Str::afterLast($path, '.'));
    }

    // "settings.configurations.ingress-tls-enabled" is "Ingress Tls Enabled"; "settings.basic.max" is "Basic › Max"
    private function label(string $path): string
    {
        $path = Str::after(Str::after($path, 'settings.'), 'configurations.');

        return collect(explode('.', $path))->map(fn (string $part) => Str::headline($part))->implode(' › ');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function shown(array $values, string $path, bool $hidden): ?string
    {
        if (! array_key_exists($path, $values) || $values[$path] === null) {
            return null;
        }

        if ($hidden) {
            return self::HIDDEN;
        }

        return match (true) {
            is_bool($values[$path]) => $values[$path] ? 'true' : 'false',
            is_scalar($values[$path]) => (string) $values[$path],
            default => (string) json_encode($values[$path], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };
    }
}
