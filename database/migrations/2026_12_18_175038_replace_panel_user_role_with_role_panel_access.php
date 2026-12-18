<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Default roles whose holders enter the admin panel (ADR 0237).
     *
     * @var list<string>
     */
    private const array PANEL_ROLES = ['org_admin', 'tenant_manager', 'education_officer', 'registrar', 'finance_officer', 'staff'];

    /**
     * Admin panel entry moves from Shield's panel_user role to a switch on
     * each role (ADR 0237). A panel_user holder with no other role allowing
     * entry in that tenant gets the default «کارمند» role there, so nobody
     * loses access. Workflow assignments to panel_user move to «کارمند».
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->boolean('grants_admin_panel')->default(false)->after('label');
        });

        $roles = config('permission.table_names.roles');
        $modelHasRoles = config('permission.table_names.model_has_roles');
        $morphKey = config('permission.column_names.model_morph_key');

        DB::table($roles)->whereNull('tenant_id')->where('guard_name', 'web')->whereIn('name', self::PANEL_ROLES)->update(['grants_admin_panel' => true]);

        $panelUserId = DB::table($roles)->whereNull('tenant_id')->where('guard_name', 'web')->where('name', 'panel_user')->value('id');

        if ($panelUserId !== null) {
            $staffId = DB::table($roles)->whereNull('tenant_id')->where('guard_name', 'web')->where('name', 'staff')->value('id')
                ?? DB::table($roles)->insertGetId(['name' => 'staff', 'label' => 'کارمند', 'guard_name' => 'web', 'grants_admin_panel' => true, 'created_at' => now(), 'updated_at' => now()]);

            $grantingRoleIds = DB::table($roles)->where('grants_admin_panel', true)->pluck('id');
            $superAdminRoleId = DB::table($roles)->whereNull('tenant_id')->where('name', 'super_admin')->value('id');

            $uncovered = DB::table($modelHasRoles, 'panel')
                ->where('panel.role_id', $panelUserId)
                ->whereNotExists(fn ($query) => $query->from($modelHasRoles, 'other')
                    ->whereColumn("other.{$morphKey}", "panel.{$morphKey}")
                    ->whereColumn('other.model_type', 'panel.model_type')
                    ->whereColumn('other.tenant_id', 'panel.tenant_id')
                    ->whereIn('other.role_id', $grantingRoleIds))
                // Super admins enter every tenant anyway (ADR 0007).
                ->whereNotExists(fn ($query) => $query->from($modelHasRoles, 'super')
                    ->whereColumn("super.{$morphKey}", "panel.{$morphKey}")
                    ->whereColumn('super.model_type', 'panel.model_type')
                    ->where('super.role_id', $superAdminRoleId))
                ->get(["panel.{$morphKey}", 'panel.model_type', 'panel.tenant_id']);

            DB::table($modelHasRoles)->insertOrIgnore($uncovered->map(fn (object $row): array => [
                'role_id' => $staffId,
                'model_type' => $row->model_type,
                $morphKey => $row->{$morphKey},
                'tenant_id' => $row->tenant_id,
            ])->all());

            DB::table('workflow_cases')->where('assignee_role_id', $panelUserId)->update(['assignee_role_id' => $staffId]);
            DB::table('workflow_cases')->where('follow_up_role_id', $panelUserId)->update(['follow_up_role_id' => $staffId]);

            DB::table($roles)->where('id', $panelUserId)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Brings back panel_user for every tenant where a role allowed entry.
     */
    public function down(): void
    {
        $roles = config('permission.table_names.roles');
        $modelHasRoles = config('permission.table_names.model_has_roles');
        $morphKey = config('permission.column_names.model_morph_key');

        $panelUserId = DB::table($roles)->whereNull('tenant_id')->where('guard_name', 'web')->where('name', 'panel_user')->value('id')
            ?? DB::table($roles)->insertGetId(['name' => 'panel_user', 'label' => 'کارمند (ورود به پنل)', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

        $holders = DB::table($modelHasRoles)
            ->whereIn('role_id', DB::table($roles)->where('grants_admin_panel', true)->select('id'))
            ->distinct()
            ->get([$morphKey, 'model_type', 'tenant_id']);

        DB::table($modelHasRoles)->insertOrIgnore($holders->map(fn (object $row): array => [
            'role_id' => $panelUserId,
            'model_type' => $row->model_type,
            $morphKey => $row->{$morphKey},
            'tenant_id' => $row->tenant_id,
        ])->all());

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('grants_admin_panel');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
