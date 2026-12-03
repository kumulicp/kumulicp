<?php

use App\AppInstance;
use App\Updates\Aspects\ReleaseAspect;
use App\Updates\Aspects\SettingsAspect;
use App\UpdateState;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

// The release and the settings of an app are stamped with a fingerprint of what the instance holds. It counted every
// value it held, whether anything read it or not, and the release's name, which the charts keep among the overrides. Now
// it counts what is read, and not the name (see AspectInputs::instanceConfigurations()), so every app that keeps one of
// those would look changed, though it renders exactly as before. Every release and settings that was current under
// the old fingerprint is stamped with the new one. What was already out of date is left as it was.
//
// It follows set_aside_overrides_that_were_not_read, whose overrides the old fingerprint is worked out with again.
return new class extends Migration
{
    public function up(): void
    {
        $aspects = [new ReleaseAspect, new SettingsAspect];

        AppInstance::query()->chunkById(100, function ($instances) use ($aspects) {
            foreach ($instances as $app_instance) {
                foreach ($aspects as $aspect) {
                    $this->restamp($app_instance, $aspect);
                }
            }
        });
    }

    private function restamp(AppInstance $app_instance, ReleaseAspect|SettingsAspect $aspect): void
    {
        $state = UpdateState::where('app_instance_id', $app_instance->id)->where('aspect', $aspect->key())->first();

        if (! $state) {
            return;
        }

        try {
            if ($state->fingerprint !== $aspect->fingerprint($app_instance, live_settings: false)) {
                return;
            }

            $now = $aspect->fingerprint($app_instance);
        } catch (Throwable $exception) {
            // Worked out again by the next scan, which flags it if it did change
            Log::warning("Could not restamp the {$aspect->key()} of app instance {$app_instance->id}: {$exception->getMessage()}");

            return;
        }

        if ($now !== $state->fingerprint) {
            UpdateState::whereKey($state->id)->update(['fingerprint' => $now, 'current_fingerprint' => $now]);
        }
    }

    public function down(): void
    {
        // What was stamped says the same as before about everything that did not change
    }
};
