<?php

namespace App\Console\Commands;

use App\Support\InstanceSettings\PlanSettingsAudit;
use App\Support\InstanceSettings\SettingsAudit;
use Illuminate\Console\Command;

/**
 * Reads what the app instances keep in their settings, and says what is odd about it: keys nothing knows, values
 * nothing reads, overrides that are ignored, features stored in more than one shape. It changes nothing, so it is
 * safe to run on a copy of production, or on production (see docs/instance-settings-plan.md, Slice 0).
 */
class AuditSettings extends Command
{
    protected $signature = 'settings:audit {--plans : Report what the app plans hold of the configurations instead} {--json : Print the whole report as JSON}';

    protected $description = 'Report what the app instances keep in their settings: unknown keys, values nothing reads, ignored overrides (read only)';

    /** What each finding of the plans' report is, in the order they are printed */
    private const PLAN_FINDINGS = [
        'undeclared' => 'Values a plan holds for a name that neither its profile nor the plan declares',
        'refused_names' => 'Settings a plan adds under a name it should not have: the profile\'s, a reserved one, or one that is not a name',
        'kept' => 'Settings the apps on a plan keep a value of their own for (a pin, or the instance\'s own value), so a change to the plan does not reach them',
    ];

    /** What each finding is, in the order they are printed */
    private const FINDINGS = [
        'ignored_overrides' => 'Overrides that were not read, and were set aside when the rule changed (an override of a persistent configuration was not)',
        'dead_values' => 'Values in `configurations` of one that is neither persistent nor personalized (nothing reads them)',
        'undeclared' => 'Names in `override` or `configurations` that no profile or plan declares',
        'both_layers' => 'Names with both an override and a value of the instance\'s own',
        'null_values' => 'Overrides and values that are null (a null counts as set)',
        'feature_overrides' => 'Features with `override: true`',
        'release_names' => 'Instances that keep the release\'s name in `override.chart`',
        'legacy_volume_keys' => 'Volume keys the volume stack takes out: `existing_claim`, `chart_storage`, `override.pvc`',
        'plans_with_flags' => 'Configurations a plan adds with a flag of its own (`persistent`, `personalized`, `aspect`)',
    ];

    public function handle(): int
    {
        if ($this->option('plans')) {
            return $this->plans();
        }

        $report = (new SettingsAudit)->run();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->components->info("{$report['instances']} instances read".($report['profile_unavailable'] ? ", {$report['profile_unavailable']} of them with no profile to say what their configurations are" : ''));

        $this->components->twoColumnDetail('<fg=gray>Top-level key</>', '<fg=gray>instances (built in / plugin / unknown)</>');

        foreach ($report['keys'] as $key => $by_source) {
            $this->components->twoColumnDetail(
                $key.(isset($report['unknown_keys'][$key]) ? ' <fg=yellow>(not known)</>' : ''),
                ($by_source[SettingsAudit::BUILT_IN] ?? 0).' / '.($by_source[SettingsAudit::PLUGIN] ?? 0).' / '.($by_source[SettingsAudit::UNKNOWN] ?? 0),
            );
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Feature shape (its keys)</>', '<fg=gray>features</>');

        foreach ($report['feature_shapes'] as $shape => $count) {
            $this->components->twoColumnDetail($shape, (string) $count);
        }

        foreach (self::FINDINGS as $finding => $label) {
            $found = $report[$finding];

            $this->newLine();
            $this->components->twoColumnDetail($label, $found['count'].(isset($found['instances']) ? " in {$found['instances']} instances" : ''));

            foreach ($found['examples'] as $example) {
                $this->line("    {$example}");
            }
        }

        return self::SUCCESS;
    }

    private function plans(): int
    {
        $report = (new PlanSettingsAudit)->run();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->components->info("{$report['plans']} plans read".($report['profile_unavailable'] ? ", {$report['profile_unavailable']} of them with no profile to say what their configurations are" : ''));

        $this->components->twoColumnDetail('<fg=gray>Values the profiles declare</>', '<fg=gray>stored</>');
        $this->components->twoColumnDetail('the profile\'s default', (string) $report['values']['default']);
        $this->components->twoColumnDetail('changed from the default', (string) $report['values']['changed']);
        $this->components->twoColumnDetail('not stored yet', (string) $report['values']['unstored']);

        foreach (self::PLAN_FINDINGS as $finding => $label) {
            $found = $report[$finding];

            $this->newLine();
            $this->components->twoColumnDetail($label, (string) $found['count']);

            foreach ($found['examples'] as $example) {
                $this->line("    {$example}");
            }
        }

        return self::SUCCESS;
    }
}
