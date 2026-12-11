<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $oldName = 'سرا[ ‌]*سیستم|مدرسه‌یتو';

        DB::update(<<<'SQL'
            UPDATE tenants
            SET display_name = regexp_replace(display_name, ?, 'مدرسهٔ تو', 'g'),
                address = regexp_replace(address, ?, 'مدرسهٔ تو', 'g')
            WHERE display_name ~ ? OR address ~ ?
            SQL, [$oldName, $oldName, $oldName, $oldName]);

        if (app()->isLocal()) {
            DB::table('users')->where('email', 'admin@sarasystem.test')
                ->update(['email' => 'admin@madreseyeto.test']);
        }
    }

    /** Existing branded text cannot be distinguished from text changed during the migration. */
    public function down(): void
    {
        // Keep the updated content when rolling back application code.
    }
};
