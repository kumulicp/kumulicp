<?php

namespace App\Updates;

use App\AppInstance;
use App\Services\AppInstance\AppStorageService;
use App\Support\Facades\Organization as OrganizationFacade;
use App\Support\Facades\Subscription;
use App\Support\Volumes\Volumes;
use Closure;

/**
 * Notes when a volume that follows the quota has fallen behind the subscription: new users with access to the
 * app, or a plan or an additional storage that gives more, raise what the app is allowed, and the claim stays as
 * it was until a release makes it bigger. The release is then out of date (UpdateDrift::invalidate()), which an
 * admin sees on the app, and an app whose policy updates on its own is brought up to date.
 *
 * The size of such a volume is not part of the release's fingerprint, as the release writes it back itself as it
 * grows, so what is out of date is said here, from what the volume was last given.
 */
class VolumeSizes
{
    public function __construct(private readonly UpdateDrift $drift) {}

    /**
     * @return array<string, int> the volumes that are behind, with the size the next release gives them
     */
    public function check(AppInstance $app_instance): array
    {
        // An app that is not active has no release to be behind, and is being worked on
        if ($app_instance->status !== 'active' || ! $app_instance->usesOwnResources() || $app_instance->livesInParentVolume()) {
            return [];
        }

        $behind = $this->asOrganization($app_instance, function () use ($app_instance) {
            // What a release is sized by is the stored quota, which nothing else keeps up to date
            (new AppStorageService($app_instance))->refreshQuota();

            return Volumes::for($app_instance->fresh())->behind();
        });

        if ($behind !== []) {
            $this->drift->invalidate($app_instance, ['release']);
        }

        return $behind;
    }

    /**
     * What the storage of an app is made of (its users, its plan's prices) is worked out for the organization
     * that is set, so it is set for the app's, and what was there is put back: a scan goes through many.
     */
    private function asOrganization(AppInstance $app_instance, Closure $work): mixed
    {
        $previous = OrganizationFacade::account();
        $had = array_keys(Subscription::get());

        try {
            OrganizationFacade::setOrganization($app_instance->organization);

            return $work();
        } finally {
            if ($previous) {
                OrganizationFacade::setOrganization($previous);
            }

            // Not left in the subscription as it was worked out here: an organization's plan may be changed after
            foreach (array_diff(array_keys(Subscription::get()), $had) as $key) {
                Subscription::forget($key);
            }
        }
    }
}
