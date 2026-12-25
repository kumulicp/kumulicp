<?php

namespace App\Actions\Apps\VolumeResize;

use App\Actions\ActionResult;
use App\Actions\Apps\ApplicationVolumeResize;
use App\Actions\Steps\Step;
use App\AppInstance;
use App\Integrations\ServerManagers\Kubernetes\API\ClaimGrowth;
use App\Integrations\ServerManagers\Kubernetes\API\VolumeClaims;
use App\Support\SettingsSnapshot;
use App\Support\Volumes\Volumes;
use App\Task;

/**
 * Asks for the claim to be the size, and is done when the cluster has made it so. A storage class that expands
 * a volume detached does it once nothing has the volume: the claim says so (its capacity, or that only the
 * filesystem is left, which the app does when it starts). What a release is given is kept first, so that the
 * release that starts the app does not ask for the claim to be smaller, which a claim can't be.
 */
class GrowClaim extends Step
{
    public function run(Task $task): ActionResult
    {
        $app_instance = $task->app_instance;
        $volume = (string) $task->getValue('volume');
        $size = (int) $task->getValue('size');

        if (! ($found = self::claim($app_instance, $volume))) {
            return ActionResult::fail(__('messages.volume_resize.claim_unknown', ['volume' => $volume]));
        }

        [$claim, $namespace] = $found;

        // The size is kept where a volume that follows the quota has it, so that a release does not undo it
        $before = SettingsSnapshot::apply($app_instance, ["volumes.{$volume}.size" => $size]);

        if (! (new ClaimGrowth($app_instance->organization, $app_instance->web_server))->resize($app_instance, $volume, $claim, $size, $namespace)) {
            SettingsSnapshot::restore($app_instance, $before);

            return ActionResult::fail(__('messages.volume_resize.refused', ['claim' => $claim, 'size' => $size]));
        }

        return ActionResult::wait();
    }

    public function check(Task $task): ActionResult
    {
        $app_instance = $task->app_instance;
        $volume = (string) $task->getValue('volume');
        $size = (int) $task->getValue('size');

        if (! ($found = self::claim($app_instance, $volume))) {
            return ActionResult::fail(__('messages.volume_resize.claim_unknown', ['volume' => $volume]));
        }

        [$claim, $namespace] = $found;
        $current = (new ClaimGrowth($app_instance->organization, $app_instance->web_server))->find($claim, $namespace);

        if ($current === null) {
            return ActionResult::fail(__('messages.volume_resize.claim_unknown', ['volume' => $volume]));
        }

        if (ClaimGrowth::capacity($current) >= $size || ClaimGrowth::awaitsFilesystem($current)) {
            return ActionResult::done();
        }

        return ActionResult::wait();
    }

    public function timeoutMinutes(): ?int
    {
        return ApplicationVolumeResize::GROW_TIMEOUT_MINUTES;
    }

    public function timeoutMessage(Task $task): string
    {
        return __('messages.volume_resize.not_grown', ['volume' => $task->getValue('volume'), 'size' => $task->getValue('size')]);
    }

    /**
     * The volume's claim, and where it is; null when it can not be told.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function claim(AppInstance $app_instance, string $volume): ?array
    {
        $chart = VolumeClaims::chartFor($app_instance);
        $volumes = Volumes::for($app_instance);

        if (! $chart || ! $volumes->has($volume) || ! $app_instance->web_server) {
            return null;
        }

        $api = (new ClaimGrowth($app_instance->organization, $app_instance->web_server))->api();
        $claim = (new VolumeClaims($api))->resolve($volumes, $chart->namespace(), (string) $chart->chartName())[$volume] ?? null;

        return $claim ? [$claim, $chart->namespace()] : null;
    }
}
