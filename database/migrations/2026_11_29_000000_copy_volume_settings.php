<?php

use App\Support\ChartArchiveLayout;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

// The charts read their volumes from volumes.<name> and no longer from the places each kept them, so the settings
// are copied there as the code is deployed, before anything renders a release: a release in between would give
// an app a new, empty volume. It is `volumes:migrate` (docs/volumes-and-settings-plan.md, "The migration"): it
// copies and never deletes, never writes over a value that is there, and stamps each release that was up to date
// with the fingerprint that has the volumes. Running it again, or after it was run by hand, changes nothing.
//
// It does not take the archive of what the apps were given: that has to be rendered by the code from before, and
// this is the new code, which would render every app with no claim. So it asks for the archive instead
// (`php artisan backup:charts`, on the release before), and, when it has run, checks the apps against it.
return new class extends Migration
{
    public function up(): void
    {
        $archive = ChartArchiveLayout::archives()[0] ?? null;

        if (! $archive && ChartArchiveLayout::instances()->exists() && ! config('filesystems.volumes_skip_archive_check')) {
            throw new RuntimeException('There is no chart values archive. Run `php artisan backup:charts` on the release before this one, so there is a record of what each app was given, and then run the migrations again (or set VOLUMES_SKIP_ARCHIVE_CHECK=true to go without one). Nothing has been changed.');
        }

        $status = Artisan::call('volumes:migrate');

        // An app that can't be read can't render either, and does not stop the others being copied
        $status === 0
            ? Log::info('volumes:migrate ran with the migrations', ['output' => trim(Artisan::output())])
            : Log::error('volumes:migrate could not migrate every app; run it again once they are fixed', ['output' => trim(Artisan::output())]);

        if (! $archive) {
            return;
        }

        // What differs from the archive, for the log. Some differences are meant (the runbook lists them), so this
        // is not a gate: `volumes:verify <archive> --ignore=...` is the sign-off
        $verified = Artisan::call('volumes:verify', ['archive' => $archive]);

        Log::log($verified === 0 ? 'info' : 'warning', $verified === 0
            ? "The apps render as they did in {$archive}"
            : "volumes:verify found differences from {$archive}: run it by hand, with the runbook's --ignore patterns", ['output' => trim(Artisan::output())]);
    }

    public function down(): void
    {
        // It only copied: the old keys are where they were, for the code before it
    }
};
