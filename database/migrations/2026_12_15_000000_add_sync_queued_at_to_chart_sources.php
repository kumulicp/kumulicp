<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_sources', function (Blueprint $table) {
            // Set when an admin asks for a sync, cleared when the sync has run
            $table->timestamp('sync_queued_at')->nullable()->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('chart_sources', function (Blueprint $table) {
            $table->dropColumn('sync_queued_at');
        });
    }
};
