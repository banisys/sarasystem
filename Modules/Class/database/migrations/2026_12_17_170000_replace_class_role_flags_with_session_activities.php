<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles keep what their members could do (ADR 0235): staff roles everything
 * the code gave all staff (ADR 0070), attendee roles what their flags said.
 */
return new class extends Migration
{
    private const STAFF = [
        'regular' => ['attendance', 'content', 'homework', 'exams', 'gallery', 'reminders', 'online'],
        'non_instructional' => ['attendance', 'content', 'homework', 'exams', 'gallery', 'reminders', 'online'],
        'exam' => ['attendance', 'exams', 'gallery', 'reminders', 'online'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('class_roles', function (Blueprint $table) {
            // Session kind => activities its members do there.
            $table->jsonb('session_activities')->default('{}');
        });

        foreach (DB::table('class_roles')->get() as $role) {
            $attendance = $role->takes_attendance ? ['attendance'] : [];
            $teaching = [...$attendance, ...($role->records_content ? ['content', 'homework'] : [])];

            DB::table('class_roles')->where('id', $role->id)->update(['session_activities' => json_encode(
                $role->is_attendee
                    ? ['regular' => $teaching, 'non_instructional' => $teaching, 'exam' => $attendance]
                    : self::STAFF,
            )]);
        }

        Schema::table('class_roles', function (Blueprint $table) {
            $table->dropColumn(['takes_attendance', 'records_content']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('class_roles', function (Blueprint $table) {
            $table->boolean('takes_attendance')->default(false);
            $table->boolean('records_content')->default(false);
        });

        DB::table('class_roles')->update([
            'takes_attendance' => DB::raw("coalesce((session_activities -> 'regular') @> '\"attendance\"', false)"),
            'records_content' => DB::raw("coalesce((session_activities -> 'regular') @> '\"content\"', false)"),
        ]);

        Schema::table('class_roles', function (Blueprint $table) {
            $table->dropColumn('session_activities');
        });
    }
};
