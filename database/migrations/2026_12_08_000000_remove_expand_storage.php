<?php

use App\AppInstance;
use App\Updates\UpdateDrift;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// A volume is no longer expanded by stopping its app: the claim is grown while the app runs (docs/volume-sizing-plan.md).
// The flag that did it is removed. An app that was still stopped by it is out of date for its release, which
// starts it again.
return new class extends Migration
{
    public function up(): void
    {
        AppInstance::query()->each(function (AppInstance $app_instance) {
            $settings = $app_instance->settings ?? [];

            if (! Arr::has($settings, 'expand_storage')) {
                return;
            }

            $stopped = Arr::get($settings, 'expand_storage') === true;
            Arr::forget($settings, 'expand_storage');

            // Nothing that listens for a saved instance runs, and updated_at stays as it was
            DB::table('app_instances')->where('id', $app_instance->id)->update(['settings' => json_encode($settings)]);

            if ($stopped) {
                try {
                    app(UpdateDrift::class)->invalidate($app_instance, ['release']);
                } catch (Throwable $exception) {
                    Log::warning("Could not note that app instance {$app_instance->id} has to be released again: {$exception->getMessage()}");
                }
            }
        });
    }

    public function down(): void
    {
        // What stopped an app to expand its volume is gone for good
    }
};
