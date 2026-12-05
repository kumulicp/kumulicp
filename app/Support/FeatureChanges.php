<?php

namespace App\Support;

use App\Actions\Organizations\SubscriptionUpdate;
use App\Jobs\Applications\UpdateLDAPGroups;
use App\Services\AppInstanceService;
use App\Services\SubscriptionService;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Action;

/**
 * What a change to the features of an app sets going, once it is written (docs/instance-settings-plan.md, "Features,
 * and overriding the plan's"): the customer's choice on their page and an admin's override on theirs are the same change
 * to the app, and are followed up the same way. Each feature's own action, what the subscription is now (a feature has
 * a price), the groups of the app's users in the directory, and what its users are allowed to do, when a role needs
 * a feature that is now off.
 */
final class FeatureChanges
{
    public static function apply(AppInstanceService $application): void
    {
        $application->updateCustomizations();
        // The app's organization's, and not the signed in account's: an admin makes this change too
        Action::execute(new SubscriptionUpdate($application->organization, (new SubscriptionService($application->organization))->all()), background: true); // TODO Check that customization change affects invoice

        UpdateLDAPGroups::dispatch($application->get());

        // Update all users access types if feature affects permissions
        if ($application->features()->hasRolesDependentOnUpdatedFeatures()) {
            AccountManager::users()->updateAllUsersAccessType();
        }
    }
}
