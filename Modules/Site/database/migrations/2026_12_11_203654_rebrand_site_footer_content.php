<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $oldName = 'سرا[ ‌]*سیستم|مدرسه‌یتو';

        foreach (['site_footer_settings', 'site_tenant_footer_settings'] as $table) {
            DB::update(<<<SQL
                UPDATE {$table}
                SET configuration = regexp_replace(configuration::text, ?, 'مدرسهٔ تو', 'g')::jsonb
                WHERE configuration::text ~ ?
                SQL, [$oldName, $oldName]);
        }
    }

    /** Existing branded text cannot be distinguished from text changed during the migration. */
    public function down(): void
    {
        // Keep the updated content when rolling back application code.
    }
};
