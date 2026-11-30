<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->moveTypes('School', 'Class');
    }

    public function down(): void
    {
        $this->moveTypes('Class', 'School');
    }

    private function moveTypes(string $from, string $to): void
    {
        foreach (['tutorial_records', 'tutorial_sample_records'] as $table) {
            foreach (['Score', 'ScorePeriod'] as $model) {
                DB::table($table)->where('model_type', "Modules\\{$from}\\Models\\{$model}")
                    ->update(['model_type' => "Modules\\{$to}\\Models\\{$model}"]);
            }
        }
    }
};
