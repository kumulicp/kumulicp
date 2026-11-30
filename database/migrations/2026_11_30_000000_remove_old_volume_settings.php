<?php

use App\AppInstance;
use App\AppPlan;
use App\Integrations\ServerManagers\Kubernetes\Charts\NextcloudChart;
use App\Integrations\ServerManagers\Kubernetes\Charts\WordpressChart;
use App\Support\Facades\Application;
use App\Support\Volumes\VolumeSettingsMigrator;
use App\Updates\Aspects\ReleaseAspect;
use App\UpdateState;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// The cleanup of docs/volumes-and-settings-plan.md: the places each chart used to keep its volumes in are deleted,
// now that every chart reads volumes.<name> and the release that copied them has run and been checked. First the
// copy is run once more, so nothing is deleted that was not copied. The old keys are part of the release's
// fingerprint (the configurations), so each release that was up to date is stamped again afterwards: an app
// renders as it did and is not shown as out of date. Its down() can't put the keys back: the archive from
// `backup:charts` has what each app was given.
return new class extends Migration
{
    // Where Nextcloud's and WordPress's subcharts kept their volumes, in a configuration the chart takes as it is
    private const BLOB_PLACES = ['redis.master.persistence', 'redis.replica.persistence', 'mariadb.primary.persistence'];

    private const BLOB_KEYS = ['enabled', 'size', 'storageClass', 'accessMode', 'existingClaim'];

    public function up(): void
    {
        Artisan::call('volumes:migrate');

        $aspect = new ReleaseAspect;
        $current = $this->current($aspect);

        foreach (AppPlan::query()->lazyById() as $plan) {
            $this->write('app_plans', $plan->id, $plan->settings ?? [], $this->cleaned($plan->settings ?? [], $plan));
        }

        foreach (AppInstance::query()->lazyById() as $instance) {
            $cleaned = $this->cleaned($instance->settings ?? [], $instance);
            Arr::forget($cleaned, ['existing_claim', 'chart_storage', 'override.pvc']);

            $this->write('app_instances', $instance->id, $instance->settings ?? [], $cleaned);
        }

        $this->restamp($aspect, $current);
    }

    public function down(): void
    {
        // What was deleted is in the archive backup:charts took before the volumes release
    }

    /**
     * The releases that are up to date now, by instance id.
     *
     * @return array<int, true>
     */
    private function current(ReleaseAspect $aspect): array
    {
        $current = [];

        foreach (UpdateState::where('aspect', $aspect->key())->lazyById() as $state) {
            $instance = AppInstance::find($state->app_instance_id);

            try {
                if ($instance && $state->fingerprint === $aspect->fingerprint($instance)) {
                    $current[$instance->id] = true;
                }
            } catch (Throwable $exception) {
                Log::warning("Could not check the release of app instance {$state->app_instance_id}: {$exception->getMessage()}");
            }
        }

        return $current;
    }

    /**
     * @param  array<int, true>  $current
     */
    private function restamp(ReleaseAspect $aspect, array $current): void
    {
        foreach (array_keys($current) as $id) {
            $instance = AppInstance::find($id);

            try {
                $now = $aspect->fingerprint($instance);
            } catch (Throwable $exception) {
                // Worked out again by the next scan
                continue;
            }

            UpdateState::where('app_instance_id', $id)->where('aspect', $aspect->key())->update(['fingerprint' => $now, 'current_fingerprint' => $now]);
        }
    }

    /**
     * The settings without the configurations a chart kept a volume in, and without those configurations among a
     * plan's added ones. One that the app's profile still has is the app's, and is kept: the generic app's
     * `persistence-enabled` switches its list on, and a catalog chart's configurations are its own.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function cleaned(array $settings, AppPlan|AppInstance $subject): array
    {
        $blobs = $this->hasBlobs($subject);
        $listed = array_keys(Application::profileFor($subject)->configurations());
        $old = fn (array $configurations) => Arr::except(VolumeSettingsMigrator::legacyConfigurations($configurations), $listed);

        if (is_array($configurations = Arr::get($settings, 'configurations'))) {
            $configurations = array_diff_key($configurations, $old($configurations));

            foreach ($blobs ? self::BLOB_PLACES : [] as $place) {
                if (is_array(Arr::get($configurations, $place))) {
                    Arr::forget($configurations, array_map(fn ($key) => "{$place}.{$key}", self::BLOB_KEYS));
                }
            }

            $settings['configurations'] = $configurations;
        }

        if (is_array($added = Arr::get($settings, 'additionalConfigs'))) {
            $settings['additionalConfigs'] = array_diff_key($added, $old($added));
        }

        return $settings;
    }

    // Only Nextcloud's and WordPress's charts had their subcharts' volumes there
    private function hasBlobs(AppPlan|AppInstance $subject): bool
    {
        foreach ((array) Application::profileFor($subject)->chart() as $chart) {
            if (is_string($chart) && (is_a($chart, NextcloudChart::class, true) || is_a($chart, WordpressChart::class, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function write(string $table, int $id, array $before, array $after): void
    {
        // Nothing that listens for a saved model runs, and updated_at stays as it was
        if ($after !== $before) {
            DB::table($table)->where('id', $id)->update(['settings' => json_encode($after)]);
        }
    }
};
