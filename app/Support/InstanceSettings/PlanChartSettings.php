<?php

namespace App\Support\InstanceSettings;

use App\AppPlan;
use App\AppVersion;
use App\Support\Facades\Application;
use App\Support\VersionUpdates\ChartPackage;
use App\Support\VersionUpdates\ChartRepositoryResolver;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The settings of the chart a plan runs that the plan doesn't have yet, for the box that adds one
 * (docs/plan-config-drafts-plan.md, section 6). The chart is the one of the plan's active version: the plan follows
 * its version group, and the group carries the chart.
 *
 * Reading a chart means downloading it from its repository, so what is read is kept: a chart version never changes,
 * so it is kept for a day, and a failure for a minute, so a repository that is slow or down is not asked again on
 * every open of the box.
 */
final class PlanChartSettings
{
    public const AVAILABLE = 'available';

    public const UNAVAILABLE = 'unavailable';

    private const TTL = 86400;

    private const FAILURE_TTL = 60;

    public function __construct(
        private ChartRepositoryResolver $repositories = new ChartRepositoryResolver,
        private ChartSettingsCatalog $catalog = new ChartSettingsCatalog,
    ) {}

    /**
     * What the plans can add: the settings the charts of all of them have, less the names any of them has already.
     * `unavailable` when a plan has no chart to read or it can't be read, so the box falls back to a typed name.
     *
     * @param  iterable<int, AppPlan>  $plans
     * @param  AppVersion|null  $version  the version whose chart to read, instead of the plans' enabled one: the
     *                                    version a draft is for
     * @return array{status: string, settings: array<int, array<string, mixed>>}
     */
    public function forPlans(iterable $plans, ?AppVersion $version = null): array
    {
        $common = null;
        $taken = [];

        foreach ($plans as $plan) {
            $settings = ($chart_version = $version ?? $plan->activeVersion()) ? $this->forVersion($chart_version) : null;

            if ($settings === null) {
                return $this->unavailable();
            }

            $named = array_column($settings, null, 'name');
            $common = $common === null ? $named : array_intersect_key($common, $named);
            $taken = array_merge($taken, $this->taken($plan));
        }

        if ($common === null) {
            return $this->unavailable();
        }

        return [
            'status' => self::AVAILABLE,
            'settings' => array_values(array_diff_key($common, array_flip($taken))),
        ];
    }

    /**
     * The settings of the version's chart, or null when it has none to read or it can't be read.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function forVersion(AppVersion $version): ?array
    {
        $chart_name = $version->chartName();
        $chart_version = $version->setting('chart_version');

        if (! $chart_name || ! $chart_version || ! $version->helmRepo()) {
            return null;
        }

        $key = 'chart-settings:'.sha1($version->helmRepo().'|'.$chart_name.'|'.$chart_version);

        if (($cached = Cache::get($key)) !== null) {
            return $cached['settings'] ?? null;
        }

        // One download for everyone who opens the box while the chart is not kept yet
        try {
            return Cache::lock($key.':lock', 30)->block(10, function () use ($key, $version, $chart_name, $chart_version) {
                if (($cached = Cache::get($key)) !== null) {
                    return $cached['settings'] ?? null;
                }

                return $this->download($key, $version, $chart_name, (string) $chart_version);
            });
        } catch (LockTimeoutException) {
            return null;
        }
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function download(string $key, AppVersion $version, string $chart_name, string $chart_version): ?array
    {
        try {
            ['repository' => $repository] = $this->repositories->resolve($version, $this->repositories->servers($version));
            $package = ChartPackage::fromArchive($repository->package($chart_version));
            $settings = $this->catalog->settings($package->values, $package->schema);
        } catch (Throwable $exception) {
            Log::warning("Could not read the settings of chart {$chart_name} {$chart_version}: {$exception->getMessage()}");
            Cache::put($key, ['failed' => true], self::FAILURE_TTL);

            return null;
        }

        Cache::put($key, ['settings' => $settings], self::TTL);

        return $settings;
    }

    /**
     * The names the plan has already: the app's own and the ones the plan added.
     *
     * @return array<int, string>
     */
    private function taken(AppPlan $plan): array
    {
        return array_map('strval', array_keys([
            ...Application::configurations($plan->application, $plan, true),
            ...$plan->additionalConfigs(),
        ]));
    }

    /**
     * @return array{status: string, settings: array<int, never>}
     */
    private function unavailable(): array
    {
        return ['status' => self::UNAVAILABLE, 'settings' => []];
    }
}
