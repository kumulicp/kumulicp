<?php

use App\AppInstance;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

// The overrides that were set aside when the rule changed (an override of a persistent configuration, which was
// never read) were kept under `legacy.ignored_overrides` for as long as the fingerprints that were stamped before
// had to be told from new ones. That time is over: they are removed, and `legacy` with them when nothing else is
// in it. They were never applied, and are not given back by down().
return new class extends Migration
{
    public function up(): void
    {
        AppInstance::query()->whereNotNull('settings')->chunkById(100, function ($instances) {
            foreach ($instances as $app_instance) {
                $settings = (array) $app_instance->settings;

                if (! Arr::has($settings, 'legacy.ignored_overrides')) {
                    continue;
                }

                Arr::forget($settings, 'legacy.ignored_overrides');

                if (Arr::get($settings, 'legacy') === []) {
                    unset($settings['legacy']);
                }

                // Not through the model: nothing else is saved, and nothing runs for it
                DB::table('app_instances')->where('id', $app_instance->id)->update(['settings' => json_encode($settings)]);
            }
        });
    }

    public function down(): void
    {
        // What was set aside was never read, and is not put back
    }
};
