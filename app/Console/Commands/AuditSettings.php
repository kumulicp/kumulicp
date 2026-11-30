<?php

namespace App\Console\Commands;

use App\Support\InstanceSettings\SettingsAudit;
use Illuminate\Console\Command;

/**
 * Reads what the app instances keep in their settings, and says what is odd about it: keys nothing knows, values
 * nothing reads, overrides that are ignored, features stored in more than one shape. It changes nothing, so it is
 * safe to run on a copy of production, or on production (see docs/instance-settings-plan.md, Slice 0).
 */
class AuditSettings extends Command
{
    protected $signature = 'settings:audit {--json : Print the whole report as JSON}';

    protected $description = 'Report what the app instances keep in their settings: unknown keys, values nothing reads, ignored overrides (read only)';

    /** What each finding is, in the order they are printed */
    private const FINDINGS = [
        'ignored_overrides' => 'Overrides of a persistent configuration (ignored today: only a configuration that is not persistent reads its override)',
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
        $report = (new SettingsAudit)->run();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->components->info("{$report['instances']} instances read".($report['profile_unavailable'] ? ", {$report['profile_unavailable']} of them with no profile to say what their configurations are" : ''));

        $this->components->twoColumnDetail('<fg=gray>Top-level key</>', '<fg=gray>instances (built in / plugin / unknown)</>');

        foreach ($report['keys'] as $key => $by_source) {
            $this->components->twoColumnDetail(
                $key.(array_key_exists($key, SettingsAudit::KNOWN_KEYS) ? '' : ' <fg=yellow>(not known)</>'),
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
}
