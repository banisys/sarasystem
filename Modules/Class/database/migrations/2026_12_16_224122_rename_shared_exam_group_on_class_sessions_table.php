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
            $table->renameColumn('shared_exam_group_id', 'shared_group_id');
            $table->renameIndex('class_sessions_shared_exam_classroom_unique', 'class_sessions_shared_group_classroom_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->renameColumn('shared_group_id', 'shared_exam_group_id');
            $table->renameIndex('class_sessions_shared_group_classroom_unique', 'class_sessions_shared_exam_classroom_unique');
        });
    }
};
