<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A continuous assessment score beside the final one
     * (docs/decisions/0236-continuous-scores.md).
     */
    public function up(): void
    {
        Schema::table('class_score_periods', function (Blueprint $table) {
            $table->boolean('has_continuous_score')->default(false);
            $table->decimal('continuous_weight', 5, 2)->default(1);
            $table->decimal('final_weight', 5, 2)->default(1);
        });

        Schema::table('class_scores', function (Blueprint $table) {
            $table->decimal('continuous_score', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('class_scores', fn (Blueprint $table) => $table->dropColumn('continuous_score'));
        Schema::table('class_score_periods', fn (Blueprint $table) => $table->dropColumn(['has_continuous_score', 'continuous_weight', 'final_weight']));
    }
};
