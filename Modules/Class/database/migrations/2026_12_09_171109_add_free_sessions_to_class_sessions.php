<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Free sessions (docs/decisions/0216-free-sessions.md): sessions without a
 * class. Its hosts, guests and participants are picked from the branch's
 * users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->foreignId('classroom_id')->nullable()->change();
            $table->string('meeting_url', 2048)->nullable();
        });

        Schema::table('class_attendances', function (Blueprint $table) {
            $table->foreignId('classroom_id')->nullable()->change();
        });

        DB::statement('ALTER TABLE class_sessions DROP CONSTRAINT class_sessions_kind_and_subject_check');
        DB::statement("ALTER TABLE class_sessions ADD CONSTRAINT class_sessions_kind_and_subject_check
            CHECK (kind IN ('regular', 'non_instructional', 'exam', 'free')
                AND (kind NOT IN ('non_instructional', 'free') OR subject_id IS NULL)
                AND ((kind = 'free') = (classroom_id IS NULL)))");

        Schema::create('class_session_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->unique(['session_id', 'user_id']);
            $table->index('user_id');
        });
    }

    /**
     * Free sessions and their attendance are deleted.
     */
    public function down(): void
    {
        Schema::dropIfExists('class_session_participants');

        DB::table('class_sessions')->where('kind', 'free')->delete();
        DB::table('class_attendances')->whereNull('classroom_id')->delete();

        DB::statement('ALTER TABLE class_sessions DROP CONSTRAINT class_sessions_kind_and_subject_check');
        DB::statement("ALTER TABLE class_sessions ADD CONSTRAINT class_sessions_kind_and_subject_check
            CHECK (kind IN ('regular', 'non_instructional', 'exam')
                AND (kind <> 'non_instructional' OR subject_id IS NULL))");

        Schema::table('class_attendances', function (Blueprint $table) {
            $table->foreignId('classroom_id')->nullable(false)->change();
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropColumn('meeting_url');
            $table->foreignId('classroom_id')->nullable(false)->change();
        });
    }
};
