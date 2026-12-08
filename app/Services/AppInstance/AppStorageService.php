<?php

namespace App\Services\AppInstance;

use App\AppInstance;
use App\Services\AdditionalStorageService;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Subscription;

class AppStorageService
{
    private $additional_storage = [];

    private $organization;

    public function __construct(private AppInstance $app_instance)
    {
        $this->organization = $this->app_instance->organization;
    }

    /**
     * The quota the app's volume is sized by. An app that lives in its parent's volume has none: it is counted
     * in its parent's.
     */
    public function totalAppStorage()
    {
        if ($this->app_instance->livesInParentVolume()) {
            return 0;
        }

        $storage_quota = $this->app_instance->setting('storage_quota');

        if (! $storage_quota) {
            $storage_quota = $this->updateQuota();
        }

        return $storage_quota;
    }

    /**
     * What the app is guaranteed, which its volume always has: the base storage of its own plan. Everything
     * above it (what was added, its users', its children's) is the volume's to grow into as it is used, up to
     * calculateTotalAppStorage() (docs/volume-sizing-plan.md). An app that lives in its parent's volume has none.
     */
    public function guaranteedStorage(): int
    {
        if ($this->app_instance->livesInParentVolume()) {
            return 0;
        }

        return (int) Subscription::app_instance($this->app_instance)->setting('base.storage');
    }

    /**
     * What the app's volume has to hold: its own subscription's storage, and that of the apps that keep their data
     * in it (a shared app's children, and the addons installed into it), and theirs in turn.
     */
    public function calculateTotalAppStorage(): int
    {
        return $this->ownStorage() + $this->childrenStorage();
    }

    /**
     * The storage of the children that live in this app's volume: not one that is deactivated, and not an app
     * that only has this one as its domain's parent. Each child's own storage is its base, additional and user
     * storage, as for any app.
     *
     * @param  array<int, int>  $seen  the apps already counted on the way here
     */
    public function childrenStorage(array $seen = []): int
    {
        $seen[] = $this->app_instance->id;
        $total = 0;

        foreach ($this->app_instance->children()->notDeactivated()->get() as $child) {
            if (in_array($child->id, $seen, true) || ! $child->livesInParentVolume()) {
                continue;
            }

            $service = new self($child);
            $total += $service->ownStorage() + $service->childrenStorage($seen);
        }

        return $total;
    }

    /**
     * The storage of this app's own subscription: its base, what was added to it, and its users'.
     */
    public function ownStorage(): int
    {
        $total = 0;
        $total += Subscription::app_instance($this->app_instance)->setting('base.storage');
        foreach ($this->additionalStorage() as $additional_storage) {
            if ($additional_storage) {
                $total += $additional_storage->quota();
            }
        }
        $total += $this->userStorage();

        return (int) $total;
    }

    /**
     * Keeps the stored quota what the subscription gives now: new users and a changed plan change it, and it is
     * what a release sizes a volume that follows the quota by. Written only when it differs.
     *
     * @return bool whether it changed
     */
    public function refreshQuota(): bool
    {
        if ($this->app_instance->livesInParentVolume()) {
            return false;
        }

        $stored = (int) $this->app_instance->setting('storage_quota');

        return $this->updateQuota() !== $stored;
    }

    public function updateQuota()
    {
        if ($this->app_instance->livesInParentVolume()) {
            return 0;
        }

        $calculate_total = $this->calculateTotalAppStorage();

        $this->app_instance->updateSetting('storage_quota', $calculate_total);
        $storage_quota = $calculate_total;

        return $storage_quota;
    }

    public function additionalStorage()
    {
        $organization = $this->organization;

        // Get additional group storage
        $additional_group_storage = $organization->additional_storage()->where('entity', 'group')->where('app_instance_id', $this->app_instance->id)->get();
        foreach ($additional_group_storage as $storage) {
            $this->additional_storage[] = new AdditionalStorageService($this->app_instance->organization, 'group', $storage->name, $this->app_instance);
        }

        // Get additional user storage
        $additional_user_storage = $organization->additional_storage()->where('entity', 'user')->where('app_instance_id', $this->app_instance->id)->get();
        foreach ($additional_user_storage as $storage) {
            $this->additional_storage[] = new AdditionalStorageService($this->app_instance->organization, 'user', $storage->name, $this->app_instance);
        }

        return $this->additional_storage;
    }

    public function userStorage()
    {
        $subscription = Subscription::app_instance($this->app_instance);
        $storage_per_standard_user = $subscription->userStorage('standard');
        $storage_per_basic_user = $subscription->userStorage('basic');
        $standard_users = AccountManager::users()->appStandardUsers($this->app_instance);
        $basic_users = AccountManager::users()->appBasicUsers($this->app_instance);

        return (count($standard_users) * $storage_per_standard_user) + (count($basic_users) * $storage_per_basic_user);
    }
}
