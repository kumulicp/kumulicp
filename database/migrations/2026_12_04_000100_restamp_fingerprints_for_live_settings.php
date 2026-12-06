<?php

use Illuminate\Database\Migrations\Migration;

// The release and the settings of an app were stamped with a fingerprint of everything the instance held, whether
// anything read it or not. The release of the rule change made them count what is read, and stamped what was current
// with the new fingerprint, so that no app looked changed for it.
//
// It has done that, and the code that worked out the old fingerprint is gone with the cleanup
// (docs/instance-settings-plan.md, Slice 6). The file stays so that the migrations table still agrees with the files.
// An environment that has not yet run it must run the release of the rule change first, and not this one.
return new class extends Migration
{
    public function up(): void
    {
        // Done by the release of the rule change
    }

    public function down(): void
    {
        // What was stamped says the same as before about everything that did not change
    }
};
