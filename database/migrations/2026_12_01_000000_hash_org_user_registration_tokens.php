<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The links in the verification emails carry the token. Only a hash of it is kept from now on, so a copy
// of the table cannot be used to finish someone's registration. The ones already stored are hashed in
// place, which leaves the links already sent working: what is stored is what a link now hashes to.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('org_user_registrations')->orderBy('id')->each(function ($registration) {
            DB::table('org_user_registrations')
                ->where('id', $registration->id)
                ->update(['token' => hash('sha256', $registration->token)]);
        });
    }

    // A hash cannot be turned back into the token. Nothing needs it undone: a registration is open for an
    // hour, and the code that looks it up expects the hash.
    public function down(): void {}
};
