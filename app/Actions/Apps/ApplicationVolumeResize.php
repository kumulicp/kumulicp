<?php

namespace App\Actions\Apps;

use App\Actions\Apps\VolumeResize\GrowClaim;
use App\Actions\Apps\VolumeResize\StartApp;
use App\Actions\Apps\VolumeResize\StopApp;
use App\Actions\Steps\StepAction;
use App\AppInstance;
use App\Task;
use Illuminate\Support\Arr;

/**
 * Makes a volume bigger with its app stopped, for a storage class that cannot be expanded while the volume
 * is in use (docs/volume-sizing-plan.md, "Resize offline"). It is what an admin asks for when CheckVolumeUsage's
 * growth was refused: the app is stopped (its release scaled to zero), the claim is asked for the size, the
 * cluster is waited on to have made it so, and the app is started again.
 *
 *  1. stop the app
 *  2. ask for the claim to be the size, and wait for the cluster to have done it
 *  3. start the app
 *
 * Whatever fails, the app is started again: a claim that was grown stays that way, as it can't be made smaller.
 */
class ApplicationVolumeResize extends StepAction
{
    public $slug = 'application_volume_resize';

    public static bool $long_running = true;

    // The instance setting that has the app's chart scale its release to zero
    public const STOP_SETTING = 'stopped_for_resize';

    // The app is stopped by an update that scales its release to zero
    public const STOP_TIMEOUT_MINUTES = 20;

    // A volume that is resized detached can take a while to be
    public const GROW_TIMEOUT_MINUTES = 30;

    // How long the update that starts the app has
    public const START_TIMEOUT_MINUTES = 20;

    // Pure: nothing is touched until the task really exists (see onCreate())
    public function __construct(AppInstance $app_instance, string $volume, int $size)
    {
        $this->organization = $app_instance->organization;
        $this->app_instance = $app_instance;
        $this->addCustomValue(['volume' => $volume, 'size' => $size]);
        $this->description = __('actions.resizing_volume', ['app' => $app_instance->label, 'volume' => $volume, 'size' => $size]);
    }

    public function onCreate(Task $task)
    {
        static::begin($task);
    }

    protected static function begin(Task $task): void
    {
        $task->app_instance->status = 'updating';
        $task->app_instance->save();
    }

    public static function reset(Task $task): void
    {
        // Starts over; the previous attempt put the app back, so only what it was asked stays
        $task->custom_values = Arr::only($task->customValues(), ['volume', 'size']);

        static::begin($task);
    }

    public static function steps(): array
    {
        return [StopApp::class, GrowClaim::class, StartApp::class];
    }

    /**
     * Says what was left as it was: the claim may have been made bigger before it failed.
     */
    public static function failureMessage(Task $task, string $reason, array $notes, array $errors): string
    {
        $message = __('messages.volume_resize.rolled_back', ['reason' => $reason]);

        return trim(implode(' ', [$message, ...$notes, ...$errors]));
    }
}
