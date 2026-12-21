<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tlds', function (Blueprint $table) {
            // For registrars with no price API: what an administrator charges, per year
            $table->json('manual_prices')->nullable();
        });

        Schema::table('org_domains', function (Blueprint $table) {
            // A request the registrar has not finished yet
            $table->json('registrar_operation')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tlds', function (Blueprint $table) {
            $table->dropColumn('manual_prices');
        });

        Schema::table('org_domains', function (Blueprint $table) {
            $table->dropColumn('registrar_operation');
        });
    }
};
