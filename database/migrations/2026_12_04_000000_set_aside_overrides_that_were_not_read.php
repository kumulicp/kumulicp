<?php

use App\AppInstance;
use App\Support\InstanceSettings\IgnoredOverrides;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// An override was read for a configuration that is not persistent, and was held and not read for one that is. Now it
// is read for every configuration, and the ones that were never read would start to apply to the apps that hold them.
// They are set aside under `legacy.ignored_overrides` (see IgnoredOverrides), so that every app is rendered as it was.
// What was set aside is put back by down(), and removed by a later migration.
return new class extends Migration
{
    public function up(): void
    {
        $this->each(fn (AppInstance $app_instance) => IgnoredOverrides::setAside($app_instance));
    }

    public function down(): void
    {
        $this->each(fn (AppInstance $app_instance) => IgnoredOverrides::putBack($app_instance));
    }

    /**
     * @param  callable(AppInstance): ?array<string, mixed>  $change  the settings it is to have, or null for no change
     */
    private function each(callable $change): void
    {
        AppInstance::query()->whereNotNull('settings')->chunkById(100, function ($instances) use ($change) {
            foreach ($instances as $app_instance) {
                try {
                    $settings = $change($app_instance);
                } catch (Throwable $exception) {
                    // An app whose profile cannot be read is left as it is, and the others go on
                    Log::warning("Could not set aside the overrides of app instance {$app_instance->id}: {$exception->getMessage()}");

                    continue;
                }

                if ($settings !== null) {
                    // Not through the model: nothing else is saved, and nothing runs for it
                    DB::table('app_instances')->where('id', $app_instance->id)->update(['settings' => json_encode($settings)]);
                }
            }
        });
    }
};
