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
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->uuid('shared_exam_group_id')->nullable();
            $table->unique(['tenant_id', 'shared_exam_group_id', 'classroom_id'], 'class_sessions_shared_exam_classroom_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropUnique('class_sessions_shared_exam_classroom_unique');
            $table->dropColumn('shared_exam_group_id');
        });
    }
};
