<?php

namespace App\Actions\Apps\VolumeResize;

use App\Actions\ActionResult;
use App\Actions\Apps\ApplicationUpdate;
use App\Actions\Apps\ApplicationVolumeResize;
use App\Actions\Apps\WebMove\WaitsForUpdate;
use App\Actions\Steps\Step;
use App\Support\Facades\Action as ActionFacade;
use App\Task;

/**
 * Stops the app, so that the volume is not in use: the app's chart is told to scale its release to zero, and
 * the release updated. Undone by telling the chart to stop doing that and updating the release, which is what
 * puts the app back whichever step fails.
 */
class StopApp extends Step
{
    use WaitsForUpdate;

    protected function updateKey(): string
    {
        return 'stop_update_task_id';
    }

    protected function failedMessage(): string
    {
        return __('messages.volume_resize.stop_failed');
    }

    public function run(Task $task): ActionResult
    {
        $task->app_instance->updateSetting(ApplicationVolumeResize::STOP_SETTING, true);

        return $this->startUpdate($task, ['release']);
    }

    public function check(Task $task): ActionResult
    {
        return $this->updateResult($task);
    }

    public function rollback(Task $task): ?string
    {
        $app_instance = $task->app_instance;
        $app_instance->updateSetting(ApplicationVolumeResize::STOP_SETTING, false);
        $app_instance->status = 'active';
        $app_instance->save();

        ActionFacade::clear('application_update', $app_instance);
        ActionFacade::execute(new ApplicationUpdate($app_instance, ['release']), $task, true);

        return null;
    }

    public function timeoutMinutes(): ?int
    {
        return ApplicationVolumeResize::STOP_TIMEOUT_MINUTES;
    }

    public function timeoutMessage(Task $task): string
    {
        return $this->failure($task);
    }
}
