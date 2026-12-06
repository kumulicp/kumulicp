<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// An organization can ask to approve the people who register themselves. Once someone has verified their
// address and typed in their details, the registration waits for an administrator ('awaiting_approval')
// with what was typed kept in `details`. A registration whose link has been sent and not yet used is
// 'pending', as every one so far.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_user_registrations', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->after('token');
            $table->json('details')->nullable()->after('status');
            $table->timestamp('submitted_at')->nullable()->after('details');

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('org_user_registrations', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn(['status', 'details', 'submitted_at']);
        });
    }
};
