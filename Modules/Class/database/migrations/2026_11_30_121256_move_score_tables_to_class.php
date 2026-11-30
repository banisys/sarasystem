<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('school_score_periods', 'class_score_periods');
        Schema::rename('school_scores', 'class_scores');

        Schema::table('class_scores', function (Blueprint $table) {
            $table->boolean('is_classroom_scoped')->default(false);
            $table->dropUnique('school_scores_period_id_user_id_subject_id_unique');
        });

        // Academic scores follow the learner in their branch. A class score
        // belongs to one classroom even when another class teaches the same subject.
        DB::statement('CREATE UNIQUE INDEX class_scores_academic_unique ON class_scores (tenant_id, period_id, user_id, subject_id) WHERE NOT is_classroom_scoped');
        DB::statement('CREATE UNIQUE INDEX class_scores_classroom_unique ON class_scores (tenant_id, period_id, user_id, subject_id, classroom_id) WHERE is_classroom_scoped');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX class_scores_academic_unique');
        DB::statement('DROP INDEX class_scores_classroom_unique');

        Schema::table('class_scores', function (Blueprint $table) {
            $table->unique(['period_id', 'user_id', 'subject_id'], 'school_scores_period_id_user_id_subject_id_unique');
            $table->dropColumn('is_classroom_scoped');
        });

        Schema::rename('class_scores', 'school_scores');
        Schema::rename('class_score_periods', 'school_score_periods');
    }
};
