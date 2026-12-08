<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('workflow_cases', function (Blueprint $table) {
            $table->timestamp('step_due_at')->nullable();
            $table->timestamp('step_followed_up_at')->nullable();
            $table->foreignId('follow_up_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->foreignId('follow_up_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['status', 'step_followed_up_at', 'step_due_at'], 'workflow_cases_pending_deadline_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('workflow_cases', function (Blueprint $table) {
            $table->dropIndex('workflow_cases_pending_deadline_index');
            $table->dropConstrainedForeignId('follow_up_role_id');
            $table->dropConstrainedForeignId('follow_up_user_id');
            $table->dropColumn(['step_due_at', 'step_followed_up_at']);
        });
    }
};
