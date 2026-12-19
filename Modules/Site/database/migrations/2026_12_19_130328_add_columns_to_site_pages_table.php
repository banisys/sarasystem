<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A page's layout: one, two or three columns. `content` stays the first
     * column's widgets; the other columns keep theirs in the same shape
     * (docs/decisions/0240-site-page-columns.md).
     */
    public function up(): void
    {
        Schema::table('site_pages', function (Blueprint $table) {
            $table->unsignedTinyInteger('column_count')->default(1);
            $table->jsonb('second_column_content')->default('[]');
            $table->jsonb('third_column_content')->default('[]');
        });
    }

    public function down(): void
    {
        Schema::table('site_pages', function (Blueprint $table) {
            $table->dropColumn(['column_count', 'second_column_content', 'third_column_content']);
        });
    }
};
