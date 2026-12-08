<?php

namespace App\Updates;

use App\AppInstance;
use App\Services\AppInstance\AppStorageService;
use App\Support\Volumes\Volumes;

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
        if (! $app_instance->usesOwnResources() || $app_instance->livesInParentVolume()) {
            return [];
        }

        // What a release is sized by is the stored quota, which nothing else keeps up to date
        (new AppStorageService($app_instance))->refreshQuota();

        $behind = Volumes::for($app_instance->fresh())->behind();

        if ($behind !== []) {
            $this->drift->invalidate($app_instance, ['release']);
        }

        return $behind;
    }
}
