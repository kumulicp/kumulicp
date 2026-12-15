<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_plan_drafts', function (Blueprint $table) {
            $table->id();
            // One draft a plan: the next version's settings, kept apart until they go live
            $table->foreignId('app_plan_id')->unique()->constrained('app_plans')->cascadeOnDelete();
            // Every draft is for a version, which is not enabled yet
            $table->foreignId('target_version_id')->constrained('app_versions')->cascadeOnDelete();
            // The plan as it was when the draft was cut, and the revision that was current, to tell what changed live since
            $table->json('base');
            $table->foreignId('base_revision_id')->nullable()->constrained('app_plan_revisions')->nullOnDelete();
            // The draft itself, shaped as a revision's snapshot
            $table->json('snapshot');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_plan_drafts');
    }
};
