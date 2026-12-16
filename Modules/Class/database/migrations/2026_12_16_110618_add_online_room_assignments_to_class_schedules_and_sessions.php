<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_online_rooms', function (Blueprint $table): void {
            $table->boolean('is_timeline')->default(true);
        });

        foreach (['class_schedules', 'class_sessions'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('online_room_id')->nullable()->constrained('class_online_rooms')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['class_schedules', 'class_sessions'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('online_room_id');
            });
        }

        DB::table('class_online_rooms')->where('is_timeline', false)->delete();

        Schema::table('class_online_rooms', function (Blueprint $table): void {
            $table->dropColumn('is_timeline');
        });
    }
};
