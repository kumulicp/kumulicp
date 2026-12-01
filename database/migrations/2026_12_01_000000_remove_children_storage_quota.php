<?php

use App\AppInstance;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// An app that keeps its data in its parent's volume (a shared app's child, an addon) has no storage quota of its
// own: what it is given is counted in its parent's. What was kept for such an app is removed. Nothing is changed
// for the parent: its quota takes the children in at its next upgrade, as it does any change to its storage,
// and the volume is expanded then.
return new class extends Migration
{
    private const KEYS = ['storage_quota', 'expand_storage', 'chart_storage'];

    public function up(): void
    {
        AppInstance::query()->whereNotNull('parent_id')->each(function (AppInstance $app_instance) {
            try {
                if (! $app_instance->livesInParentVolume() || ! Arr::hasAny($app_instance->settings ?? [], self::KEYS)) {
                    return;
                }
            } catch (Throwable $exception) {
                Log::warning("Could not tell whether app instance {$app_instance->id} lives in its parent's volume: {$exception->getMessage()}");

                return;
            }

            // Nothing that listens for a saved instance runs, and updated_at stays as it was
            DB::table('app_instances')->where('id', $app_instance->id)->update(['settings' => json_encode(Arr::except($app_instance->settings, self::KEYS))]);
        });
    }

    public function down(): void
    {
        // The quota of an app that lives in its parent's volume is not read
    }
};
