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
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('logo_2_path')->nullable();
            $table->string('logo_3_path')->nullable();
            $table->string('logo_4_path')->nullable();
            $table->string('logo_5_path')->nullable();
            $table->string('logo_6_path')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['logo_2_path', 'logo_3_path', 'logo_4_path', 'logo_5_path', 'logo_6_path']);
        });
    }
};
