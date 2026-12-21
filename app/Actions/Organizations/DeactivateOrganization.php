<?php

namespace App\Actions\Organizations;

use App\Actions\Action;
use App\Actions\Apps\ApplicationDeactivate;
use App\Notifications\OrganizationDeactivated;
use App\Organization;
use App\Services\SubscriptionService;
use App\Support\Facades\Action as ActionFacade;
use App\Task;

class DeactivateOrganization extends Action
{
    public $slug = 'deactivate_organization';

    public $background = true;

    public function __construct(Organization $organization)
    {
        $this->organization = $organization;

        $this->description = __('actions.deactivating_organization', ['organization' => $organization->name]);
    }

    public static function run(Task $task)
    {
        $task->organization->status = 'deactivated';
        $task->organization->save();

        // End its subscription now. Without this it is only cancelled if an app
        // of it happens to be deactivated afterwards, and so not at all for an
        // organization without apps
        ActionFacade::execute(
            new SubscriptionUpdate($task->organization, new SubscriptionService($task->organization), forceBilling: true),
            background: true,
        );

        $app_tasks = [];
        foreach ($task->organization->app_instances as $app) {
            $app_tasks[] = ActionFacade::execute(new ApplicationDeactivate($app), $task);
        }

        return (new self($task->organization))->waitFor(...array_filter($app_tasks));
    }

    public static function retry(Task $task)
    {
        $organization = $task->organization;

        return new self($organization);
    }

    public static function complete(Task $task)
    {
        $task->organization->notifyAdmins(new OrganizationDeactivated);
        $task->notified();
        $task->complete();
    }
}
