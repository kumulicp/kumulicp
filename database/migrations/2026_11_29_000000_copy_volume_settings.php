<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

// The charts read their volumes from volumes.<name> and no longer from the places each kept them, so the settings
// are copied there as the code is deployed, before anything renders a release: a release in between would give
// an app a new, empty volume. It is `volumes:migrate` (docs/volumes-and-settings-plan.md, "The migration"): it
// copies and never deletes, never writes over a value that is there, and stamps each release that was up to date
// with the fingerprint that has the volumes. Running it again, or after it was run by hand, changes nothing.
return new class extends Migration
{
    public function up(): void
    {
        Artisan::call('volumes:migrate');

        Log::info('volumes:migrate ran with the migrations', ['output' => trim(Artisan::output())]);
    }

    public function down(): void
    {
        // It only copied: the old keys are where they were, for the code before it
    }
};
