<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `server_email_id` was an id from a mail server API that is gone. Forwarders live in the panel's
     * database now and nothing writes or reads it.
     */
    public function up(): void
    {
        if (Schema::hasColumn('email_forwarders', 'server_email_id')) {
            Schema::table('email_forwarders', function (Blueprint $table) {
                $table->dropColumn('server_email_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('email_forwarders', 'server_email_id')) {
            Schema::table('email_forwarders', function (Blueprint $table) {
                $table->integer('server_email_id')->nullable();
            });
        }
    }
};
