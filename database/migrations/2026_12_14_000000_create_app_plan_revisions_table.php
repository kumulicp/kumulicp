<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_plan_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('app_plan_id')->constrained('app_plans')->cascadeOnDelete();
            // 1, 2, 3... for the plan, in the order the plan was changed
            $table->unsignedInteger('number');
            // The plan as it was left: settings (less prices and secrets), features and servers
            $table->json('snapshot');
            // The settings that differ from the revision before, as dotted paths, for the list
            $table->json('changed')->nullable();
            // created, baseline, edit, bulk_edit, revert, publish or system
            $table->string('source', 20)->default('edit');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['app_plan_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_plan_revisions');
    }
};
