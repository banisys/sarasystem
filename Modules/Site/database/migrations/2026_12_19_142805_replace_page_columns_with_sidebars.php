<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A page is a main column (`content`) with an optional right and left
     * sidebar (docs/decisions/0242-site-page-sidebars.md). A two-column page
     * keeps its second column as the left sidebar; a three-column page also
     * gets its third column as the right sidebar.
     */
    public function up(): void
    {
        Schema::table('site_pages', function (Blueprint $table) {
            $table->renameColumn('second_column_content', 'left_sidebar_content');
            $table->renameColumn('third_column_content', 'right_sidebar_content');
            $table->boolean('has_right_sidebar')->default(false);
            $table->boolean('has_left_sidebar')->default(false);
        });

        DB::table('site_pages')->where('column_count', '>=', 2)->update(['has_left_sidebar' => true]);
        DB::table('site_pages')->where('column_count', '>=', 3)->update(['has_right_sidebar' => true]);

        Schema::table('site_pages', function (Blueprint $table) {
            $table->dropColumn('column_count');
        });
    }

    public function down(): void
    {
        Schema::table('site_pages', function (Blueprint $table) {
            $table->unsignedTinyInteger('column_count')->default(1);
        });

        DB::table('site_pages')->where('has_left_sidebar', true)->update(['column_count' => 2]);
        DB::table('site_pages')->where('has_right_sidebar', true)->update(['column_count' => 3]);

        Schema::table('site_pages', function (Blueprint $table) {
            $table->dropColumn(['has_right_sidebar', 'has_left_sidebar']);
            $table->renameColumn('left_sidebar_content', 'second_column_content');
            $table->renameColumn('right_sidebar_content', 'third_column_content');
        });
    }
};
