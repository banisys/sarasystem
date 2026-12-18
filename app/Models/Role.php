<?php

namespace App\Models;

use App\Authorization\DefaultRoles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role as BaseRole;

/**
 * A role definition. tenant_id NULL means a global role (e.g. "teacher")
 * that can be assigned in any tenant; a set tenant_id limits the role to
 * that tenant. Assignments are always per tenant (model_has_roles.tenant_id),
 * and so are the role's permissions (role_has_permissions.tenant_id, ADR 0202).
 */
class Role extends BaseRole
{
    /**
     * Global role whose holders are installation-wide super admins, in
     * whichever tenant they hold it (ADR 0007).
     */
    public const string SUPER_ADMIN = 'super_admin';

    /**
     * Roles the code relies on by name: super admin and the default roles (ADR 0039). They can't be deleted, and their name, guard
     * and tenant can't change (also enforced by booted()).
     */
    public function isSystemRole(): bool
    {
        return static::isSystemRoleName($this->getOriginal('name'), $this->getOriginal('tenant_id'));
    }

    protected static function booted(): void
    {
        static::deleting(fn (Role $role): bool => ! $role->isSystemRole());

        static::updating(fn (Role $role): bool => ! ($role->isSystemRole() && $role->isDirty(['name', 'guard_name', 'tenant_id'])));
    }

    private static function isSystemRoleName(?string $name, mixed $tenantId): bool
    {
        return $tenantId === null && ($name === self::SUPER_ADMIN || app(DefaultRoles::class)->isDefaultRoleName($name));
    }

    /**
     * Whether holding the role in a tenant lets its holder into that tenant's
     * admin panel. The global super admin role always does (ADR 0237).
     */
    public function allowsAdminPanel(): bool
    {
        return $this->grants_admin_panel || $this->isSuperAdminRole();
    }

    public function isSuperAdminRole(): bool
    {
        return $this->name === self::SUPER_ADMIN && $this->tenant_id === null;
    }

    /**
     * Roles whose holders enter the admin panel of the tenant they hold them in.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAllowingAdminPanel(Builder $query): void
    {
        $query->where($query->qualifyColumn('grants_admin_panel'), true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['grants_admin_panel' => 'boolean'];
    }

    /**
     * The role's permissions in the current permissions team (tenant). Reads
     * and writes (givePermissionTo, syncPermissions, …) both use that tenant;
     * without a current tenant the role has none.
     */
    public function permissions(): BelongsToMany
    {
        $teamKey = config('permission.column_names.team_foreign_key');
        $team = getPermissionsTeamId();

        return $team === null
            ? parent::permissions()->wherePivotNull($teamKey)
            : parent::permissions()->withPivotValue($teamKey, $team);
    }

    /**
     * The role's permission names in each tenant.
     *
     * @return array<int, list<string>> tenant id => permission names
     */
    public function permissionNamesByTenant(): array
    {
        $teamKey = config('permission.column_names.team_foreign_key');

        return parent::permissions()
            ->get(['name', config('permission.table_names.role_has_permissions').'.'.$teamKey.' as permission_tenant_id'])
            ->groupBy('permission_tenant_id')
            ->map(fn ($permissions): array => $permissions->pluck('name')->sort()->values()->all())
            ->all();
    }

    /**
     * The label shown in the UI: the Persian `label`, or the technical name
     * made readable when no label is set.
     *
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn (): string => $this->label ?: Str::headline($this->name));
    }

    /**
     * The tenant a tenant-specific role belongs to. Named "team" because
     * Shield's RoleResource reads `team.name`.
     *
     * @return BelongsTo<Tenant, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * Roles that can be assigned in the tenant: global ones and its own.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAssignableIn(Builder $query, Tenant $tenant): void
    {
        $column = $query->qualifyColumn('tenant_id');

        $query->where(fn (Builder $query) => $query
            ->whereNull($column)
            ->orWhere($column, $tenant->getKey()));
    }
}
