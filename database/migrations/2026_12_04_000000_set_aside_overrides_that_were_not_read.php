<?php

use Illuminate\Database\Migrations\Migration;

// An override was read for a configuration that is not persistent, and was held and not read for one that is. It is
// read for every configuration now, so the ones that were never read would have started to apply to the apps that
// hold them: this migration set them aside, under `legacy.ignored_overrides`, in the release that changed the rule.
//
// It has done that everywhere it was going to, and the code it used is gone with the cleanup (docs/instance-settings-plan.md,
// Slice 6). The file stays so that the migrations table still agrees with the files. An environment that has not yet
// run it must run the release of the rule change first, and not this one.
return new class extends Migration
{
    public function up(): void
    {
        // Done by the release of the rule change
    }

    public function down(): void
    {
        // What was set aside is removed by remove_overrides_that_were_set_aside
    }
};
