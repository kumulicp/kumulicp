<?php

namespace App\Updates;

use App\AppInstance;
use App\Services\AppInstance\AppStorageService;
use App\Services\SubscriptionService;
use App\Support\Volumes\Volumes;
use Closure;
use Illuminate\Support\Facades\Facade;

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

        $behind = $this->withSubscriptionOf($app_instance, function () use ($app_instance) {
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
     * What the storage of an app is made of (its users, its plan) is worked out from a subscription of the app's
     * own organization, put in the place of the current one while it is done: a scan goes through many
     * organizations, and the subscription that is set once, for the first organization that asks for it, must
     * be neither theirs nor made here, as an organization's plan may be changed after.
     */
    private function withSubscriptionOf(AppInstance $app_instance, Closure $work): mixed
    {
        $container = app();
        $current = $container->resolved('subscription') ? $container->make('subscription') : null;

        $container->instance('subscription', new SubscriptionService($app_instance->organization));
        Facade::clearResolvedInstance('subscription');

        try {
            return $work();
        } finally {
            if ($current) {
                $container->instance('subscription', $current);
            } else {
                $container->forgetInstance('subscription');
            }
            Facade::clearResolvedInstance('subscription');
        }
    }
}
