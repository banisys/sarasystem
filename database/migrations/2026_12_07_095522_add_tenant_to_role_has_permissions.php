<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Role permissions are kept per tenant (ADR 0202). A global role's current
 * permissions are copied to every tenant, a tenant-specific role's to its own
 * tenant, and every role becomes global.
 */
return new class extends Migration
{
    public function up(): void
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
            JOIN roles ON roles.id = grants.role_id
            JOIN tenants ON roles.tenant_id IS NULL OR roles.tenant_id = tenants.id
        SQL);

        Schema::drop('role_has_permissions');
        Schema::rename('role_has_permissions_by_tenant', 'role_has_permissions');

        DB::table('roles')->whereNotNull('tenant_id')->update(['tenant_id' => null]);
    }

    public function down(): void
    {
        Schema::create('role_has_permissions_global', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_global_pkey');
        });

        DB::statement('INSERT INTO role_has_permissions_global (permission_id, role_id) SELECT DISTINCT permission_id, role_id FROM role_has_permissions');

        Schema::drop('role_has_permissions');
        Schema::rename('role_has_permissions_global', 'role_has_permissions');
    }
};
