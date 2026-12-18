<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A role has one set of permissions in every tenant again (ADR 0238, which
 * replaces ADR 0202). Each role keeps the permissions it has in the primary
 * tenant; a role with none there keeps those of all its tenants together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_has_permissions_global', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_global_pkey');
        });

        $primaryTenantId = DB::table('tenants')->where('is_primary', true)->value('id');

        DB::statement(<<<'SQL'
            INSERT INTO role_has_permissions_global (permission_id, role_id)
            SELECT DISTINCT grants.permission_id, grants.role_id
            FROM role_has_permissions grants
            WHERE grants.tenant_id IS NOT DISTINCT FROM ?
               OR NOT EXISTS (
                   SELECT 1 FROM role_has_permissions primary_grants
                   WHERE primary_grants.role_id = grants.role_id
                     AND primary_grants.tenant_id IS NOT DISTINCT FROM ?
               )
        SQL, [$primaryTenantId, $primaryTenantId]);

        Schema::drop('role_has_permissions');
        Schema::rename('role_has_permissions_global', 'role_has_permissions');
    }

    public function down(): void
    {
        Schema::create('role_has_permissions_by_tenant', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id', 'tenant_id'], 'role_has_permissions_tenant_pkey');
            $table->index(['role_id', 'tenant_id']);
        });

        DB::statement(<<<'SQL'
            INSERT INTO role_has_permissions_by_tenant (permission_id, role_id, tenant_id)
            SELECT grants.permission_id, grants.role_id, tenants.id
            FROM role_has_permissions grants
            CROSS JOIN tenants
        SQL);

        Schema::drop('role_has_permissions');
        Schema::rename('role_has_permissions_by_tenant', 'role_has_permissions');
    }
};
