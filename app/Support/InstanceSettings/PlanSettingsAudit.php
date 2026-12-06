<?php

namespace App\Support\InstanceSettings;

use App\AppInstance;
use App\AppPlan;
use App\Support\Facades\Application;
use Illuminate\Support\Arr;
use Throwable;

/**
 * What the app plans hold of the configurations, read from the database and changed in no way
 * (docs/app-plan-settings-plan.md, Slice 0). It is `SettingsAudit` for the plan's layer: which stored values are the
 * profile's default and which were chosen, which names nothing declares, which settings a plan adds under a name it
 * should not, and which settings the apps on a plan keep a value of their own for, so that a change to the plan does
 * not reach them.
 *
 * An instance keeps a value of its own for a name when `override.<name>` or `configurations.<name>` is in its settings,
 * whether or not the code reads it today.
 */
final class PlanSettingsAudit
{
    /** The most examples named for any one finding */
    private const EXAMPLES = 10;

    /** Under `override`, and not the name of a configuration */
    private const RESERVED = ['chart', 'pvc'];

    /** What a name a plan adds may be */
    private const NAME = '/^[A-Za-z][A-Za-z0-9_.-]*$/';

    /**
     * @return array<string, mixed>
     */
    public function run(): array
    {
        $report = [
            'plans' => 0,
            'profile_unavailable' => 0,
            'values' => ['default' => 0, 'changed' => 0, 'unstored' => 0],
            'undeclared' => $this->finding(),
            'refused_names' => $this->finding(),
            'kept' => $this->finding(),
        ];

        AppPlan::query()->with('application')->lazyById()->each(function (AppPlan $plan) use (&$report) {
            $this->inspect($plan, $report);
        });

        return $report;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function inspect(AppPlan $plan, array &$report): void
    {
        $report['plans']++;

        $stored = (array) Arr::get((array) $plan->settings, 'configurations', []);
        $added = (array) Arr::get((array) $plan->settings, 'additionalConfigs', []);

        try {
            $declared = (array) Application::profileFor($plan)->configurations();
        } catch (Throwable) {
            $report['profile_unavailable']++;

            return;
        }

        foreach ($declared as $name => $definition) {
            if (! array_key_exists($name, $stored)) {
                $report['values']['unstored']++;
            } elseif ($this->same($stored[$name], Arr::get((array) $definition, 'default'))) {
                $report['values']['default']++;
            } else {
                $report['values']['changed']++;
            }
        }

        foreach (array_keys($stored) as $name) {
            if (! array_key_exists($name, $declared) && ! array_key_exists($name, $added)) {
                $this->note($report['undeclared'], "plan {$plan->id}: {$name}");
            }
        }

        foreach (array_keys($added) as $name) {
            $name = (string) $name;

            if (array_key_exists($name, $declared)) {
                $this->note($report['refused_names'], "plan {$plan->id}: {$name} (the profile declares it)");
            } elseif (in_array(explode('.', $name)[0], self::RESERVED, true)) {
                $this->note($report['refused_names'], "plan {$plan->id}: {$name} (reserved under `override`)");
            } elseif (! preg_match(self::NAME, $name)) {
                $this->note($report['refused_names'], "plan {$plan->id}: {$name} (not a name)");
            }
        }

        $this->inspectApps($plan, array_unique(array_map('strval', [...array_keys($declared), ...array_keys($added)])), $report);
    }

    /**
     * @param  array<int, string>  $names
     * @param  array<string, mixed>  $report
     */
    private function inspectApps(AppPlan $plan, array $names, array &$report): void
    {
        $apps = 0;
        $keeping = [];

        AppInstance::query()
            ->where('plan_id', $plan->id)
            ->where('status', '!=', AppInstance::STATUS_EXAMPLE)
            ->lazyById()
            ->each(function (AppInstance $app_instance) use ($names, &$apps, &$keeping) {
                $apps++;
                $own = array_merge(
                    array_keys((array) Arr::get((array) $app_instance->settings, 'override', [])),
                    array_keys((array) Arr::get((array) $app_instance->settings, 'configurations', [])),
                );

                foreach (array_unique(array_intersect($names, array_map('strval', $own))) as $name) {
                    $keeping[$name] = ($keeping[$name] ?? 0) + 1;
                }
            });

        ksort($keeping);

        foreach ($keeping as $name => $count) {
            $this->note($report['kept'], "plan {$plan->id}: {$name} kept by {$count} of {$apps} apps");
        }
    }

    /** Whether two values are the same as stored, whatever type they came in */
    private function same(mixed $a, mixed $b): bool
    {
        return json_encode($a) === json_encode($b);
    }

    /**
     * @return array{count: int, examples: array<int, string>}
     */
    private function finding(): array
    {
        return ['count' => 0, 'examples' => []];
    }

    /**
     * @param  array{count: int, examples: array<int, string>}  $finding
     */
    private function note(array &$finding, string $what): void
    {
        $finding['count']++;

        if (count($finding['examples']) < self::EXAMPLES) {
            $finding['examples'][] = $what;
        }
    }
}
