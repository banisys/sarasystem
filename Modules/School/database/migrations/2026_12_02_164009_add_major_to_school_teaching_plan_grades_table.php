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
        Schema::table('school_teaching_plan_grades', function (Blueprint $table) {
            $table->foreignId('major_id')->nullable()->index()->constrained('school_majors')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('school_teaching_plan_grades', function (Blueprint $table) {
            $table->dropConstrainedForeignId('major_id');
        });
    }
};
