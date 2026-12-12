<?php

namespace App\Actions\Apps\VolumeResize;

use App\Actions\ActionResult;
use App\Actions\Apps\ApplicationVolumeResize;
use App\Actions\Apps\WebMove\WaitsForUpdate;
use App\Actions\Steps\Step;
use App\Task;

/**
 * Starts the app again: its chart is told to stop scaling the release to zero, and the release updated, which
 * is done when the app is running. The app is active again once it is.
 */
class StartApp extends Step
{
    use WaitsForUpdate;

    protected function updateKey(): string
    {
        return 'start_update_task_id';
    }

    protected function failedMessage(): string
    {
        return __('messages.volume_resize.start_failed');
    }

    public function run(Task $task): ActionResult
    {
        $task->app_instance->updateSetting(ApplicationVolumeResize::STOP_SETTING, false);

        return $this->startUpdate($task, ['release']);
    }

    public function check(Task $task): ActionResult
    {
        $result = $this->updateResult($task);

        if ($result->outcome === ActionResult::DONE) {
            $app_instance = $task->app_instance;
            $app_instance->status = 'active';
            $app_instance->save();
        }

        return $result;
    }

    public function timeoutMinutes(): ?int
    {
        return ApplicationVolumeResize::START_TIMEOUT_MINUTES;
    }

    public function timeoutMessage(Task $task): string
    {
        return $this->failure($task);
    }
}
