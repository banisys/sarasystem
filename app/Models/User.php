<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Identifiers;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Contracts\Permission;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

/**
 * Users are global (not tenant-scoped). Their place in each tenant comes from
 * the roles they hold there; see docs/decisions/0002-tenancy-model.md.
 */
#[Fillable(['name', 'email', 'mobile', 'national_code', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use HasRoles {
        getPermissionsViaRoles as private spatiePermissionsViaRoles;
    }

    /** @var array<int, list<int>> tenant id => ids of the role permissions denied there (ADR 0203) */
    private array $deniedPermissionIdsByTenant = [];

    /** @var array<int, list<int>|null> tenant id => ids of the direct grants that count there, null when all do (ADR 0238) */
    private array $directGrantLimitByTenant = [];

    /** @var array{primary: ?int, ids: list<int>|null}|null the head office's id and what the user has there, once read (ADR 0238) */
    private ?array $headOffice = null;

    /**
     * The users this user is a parent or guardian of (ADR 0027).
     *
     * @return BelongsToMany<User, $this>
     */
    public function wards(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardianships', 'guardian_id', 'ward_id')->withPivot(['relationship', 'receives_sms'])->withTimestamps();
    }

    /**
     * This user's parents or guardians (ADR 0027).
     *
     * @return BelongsToMany<User, $this>
     */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'guardianships', 'ward_id', 'guardian_id')->withPivot(['relationship', 'receives_sms'])->withTimestamps();
    }

    /**
     * Spatie checks the roles cached with the permission; this also leaves
     * out the role permissions taken away from the account (ADR 0203).
     */
    protected function hasPermissionViaRole(Permission $permission): bool
    {
        return $this->getPermissionsViaRoles()->contains(fn (Model $granted): bool => $granted->getKey() === $permission->getKey());
    }

    /**
     * The account's direct grants that count in the current tenant. In a
     * tenant where the user holds no role, only a head-office member's
     * grants count, and only those the user also has in the head office
     * (ADR 0238).
     */
    public function getDirectPermissions(): SupportCollection
    {
        $limit = $this->directGrantLimit();
        $permissions = $this->permissions;

        return $limit === null ? $permissions : $permissions->filter(fn (Model $permission): bool => in_array($permission->getKey(), $limit, true))->values();
    }

    public function hasDirectPermission($permission): bool
    {
        $permission = $this->filterPermission($permission);

        return $this->getDirectPermissions()->contains($permission->getKeyName(), $permission->getKey());
    }

    public function getAllPermissions(): SupportCollection
    {
        return $this->getDirectPermissions()->merge($this->getPermissionsViaRoles())->sort()->values();
    }

    /**
     * Ids of the direct grants that may count in the tenant (the current one
     * by default): null when all do, because the user holds a role there.
     * Elsewhere, what a head-office member has in the head office; for anyone
     * else, nothing (ADR 0238).
     *
     * @return list<int>|null
     */
    public function directGrantLimit(?int $tenantId = null): ?array
    {
        $tenantId ??= getPermissionsTeamId();

        if ($tenantId === null) {
            return null;
        }

        if (! array_key_exists((int) $tenantId, $this->directGrantLimitByTenant)) {
            $this->directGrantLimitByTenant[(int) $tenantId] = $this->roleIdsInTenant((int) $tenantId) !== []
                ? null
                : ($this->headOfficePermissionIds() ?? []);
        }

        return $this->directGrantLimitByTenant[(int) $tenantId];
    }

    /**
     * Whether the user holds a role in the primary tenant (the head office).
     * A head-office member has what they have there in every tenant
     * (ADR 0238).
     */
    public function isHeadOfficeMember(): bool
    {
        return $this->headOfficePermissionIds() !== null;
    }

    /**
     * Ids of the permissions the user has in the head office: those of their
     * roles there, without the ones taken away, and their direct grants
     * there. Null when the user holds no role in the head office.
     *
     * @return list<int>|null
     */
    public function headOfficePermissionIds(): ?array
    {
        return ($this->headOffice ??= $this->readHeadOffice())['ids'];
    }

    /**
     * @return array{primary: ?int, ids: list<int>|null}
     */
    private function readHeadOffice(): array
    {
        $primaryId = Tenant::primary()?->getKey();
        $roleIds = $primaryId === null ? [] : $this->roleIdsInTenant($primaryId);

        if ($roleIds === []) {
            return ['primary' => $primaryId, 'ids' => null];
        }

        $permissionKey = config('permission.column_names.permission_pivot_key') ?? 'permission_id';
        $fromRoles = DB::table(config('permission.table_names.role_has_permissions'))->whereIn('role_id', $roleIds)->pluck($permissionKey);
        $denied = DB::table('user_permission_denials')->where('user_id', $this->getKey())->where('tenant_id', $primaryId)->pluck('permission_id');
        $direct = DB::table(config('permission.table_names.model_has_permissions'))
            ->where(config('permission.column_names.model_morph_key'), $this->getKey())
            ->where('model_type', $this->getMorphClass())
            ->where(config('permission.column_names.team_foreign_key'), $primaryId)
            ->pluck($permissionKey);

        return ['primary' => $primaryId, 'ids' => $fromRoles->diff($denied)->merge($direct)->map(fn (mixed $id): int => (int) $id)->unique()->values()->all()];
    }

    /**
     * Ids of the head-office permissions the user also has in the current
     * tenant, because they are a head-office member (ADR 0238). None in the
     * head office itself, where they are the user's own.
     *
     * @return list<int>
     */
    public function inheritedHeadOfficePermissionIds(): array
    {
        $tenantId = getPermissionsTeamId();
        $ids = $this->headOfficePermissionIds();

        if ($tenantId === null || $ids === null || (int) $tenantId === $this->headOffice['primary']) {
            return [];
        }

        return $ids;
    }

    /**
     * Forgets what was read about the account's grants, after changing them.
     */
    public function forgetDirectGrantLimits(): void
    {
        $this->directGrantLimitByTenant = [];
        $this->headOffice = null;
    }

    /**
     * The permissions the user's roles (and, for a head-office member, the
     * head office) give in the current tenant, without those taken away
     * from this account there (ADR 0203).
     */
    public function getPermissionsViaRoles(): SupportCollection
    {
        $denied = $this->deniedPermissionIds();

        return $this->permissionsGrantedByRoles()
            ->reject(fn (Model $permission): bool => in_array($permission->getKey(), $denied, true))
            ->values();
    }

    /**
     * Everything the user's roles give in the current tenant, denials
     * included, with what a head-office member has in the head office
     * (ADR 0238).
     */
    public function permissionsGrantedByRoles(): SupportCollection
    {
        $fromRoles = $this->spatiePermissionsViaRoles();
        $inherited = $this->inheritedHeadOfficePermissionIds();

        if ($inherited === []) {
            return $fromRoles;
        }

        return $fromRoles
            ->concat(app(PermissionRegistrar::class)->getPermissions()->whereIn('id', $inherited))
            ->unique(fn (Model $permission): mixed => $permission->getKey())
            ->sort()->values();
    }

    /**
     * Ids of the role permissions taken away from this account in the current tenant.
     *
     * @return list<int>
     */
    public function deniedPermissionIds(): array
    {
        $tenantId = getPermissionsTeamId();

        if ($tenantId === null) {
            return [];
        }

        return $this->deniedPermissionIdsByTenant[(int) $tenantId] ??= DB::table('user_permission_denials')
            ->where('user_id', $this->getKey())
            ->where('tenant_id', $tenantId)
            ->pluck('permission_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Replaces the role permissions taken away from this account in the current tenant.
     *
     * @param  iterable<int>  $permissionIds
     */
    public function syncDeniedPermissions(iterable $permissionIds): void
    {
        $tenantId = getPermissionsTeamId();
        $now = now();

        DB::table('user_permission_denials')->where('user_id', $this->getKey())->where('tenant_id', $tenantId)->delete();
        DB::table('user_permission_denials')->insert(collect($permissionIds)->unique()->map(fn (int $id): array => [
            'user_id' => $this->getKey(), 'permission_id' => $id, 'tenant_id' => $tenantId, 'created_at' => $now, 'updated_at' => $now,
        ])->values()->all());

        $this->deniedPermissionIdsByTenant = [];
        $this->forgetDirectGrantLimits();
    }

    /**
     * Tenants in which the user holds any role (staff, student, parent, ...).
     *
     * @return BelongsToMany<Tenant, $this>
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, config('permission.table_names.model_has_roles'), config('permission.column_names.model_morph_key'), 'tenant_id')
            ->wherePivot('model_type', $this->getMorphClass())
            ->distinct();
    }

    /**
     * Tenants in which the user is staff: holds a role there that allows the
     * admin panel (ADR 0237). Learner and guardian roles don't, so students
     * and parents never reach the admin panel.
     *
     * @return BelongsToMany<Tenant, $this>
     */
    public function staffTenants(): BelongsToMany
    {
        return $this->tenants()->wherePivotIn(
            'role_id',
            Role::query()->allowingAdminPanel()->pluck('id'),
        );
    }

    /**
     * Tenants in which the user holds the super_admin role. Holding it in any
     * tenant makes the user super admin of the whole installation (ADR 0007).
     *
     * @return BelongsToMany<Tenant, $this>
     */
    public function superAdminTenants(): BelongsToMany
    {
        return $this->tenants()->wherePivotIn(
            'role_id',
            Role::query()->whereNull('tenant_id')->where('name', Role::SUPER_ADMIN)->pluck('id'),
        );
    }

    /**
     * Installation-wide super admin: passes every permission check
     * (Gate::before), sees every tenant and manages tenants and role
     * definitions. Read from the loaded superAdminTenants relation, so it
     * costs one query per user instance.
     */
    public function isSuperAdmin(): bool
    {
        return $this->superAdminTenants->isNotEmpty();
    }

    /**
     * Give the user the super_admin role, held in the given tenant.
     */
    public function makeSuperAdmin(Tenant $tenant): void
    {
        $tenant->execute(fn () => $this->unsetRelation('roles')->assignRole(Role::SUPER_ADMIN));

        $this->unsetRelation('roles')->unsetRelation('superAdminTenants');
    }

    /**
     * Users matching a login identifier: email, mobile or national code
     * (ADR 0004). More than one match means a shared mobile.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWhereLoginIdentifier(Builder $query, string $identifier): void
    {
        $identifier = trim(Identifiers::toLatinDigits($identifier));

        if (str_contains($identifier, '@')) {
            $query->where('email', Str::lower($identifier));

            return;
        }

        $mobile = Identifiers::normalizeMobile($identifier);

        $query->where(fn (Builder $query) => $query
            ->where('national_code', $identifier)
            ->when($mobile !== null, fn (Builder $query) => $query->orWhere('mobile', $mobile)));
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => filled($value) ? Str::lower(trim($value)) : null);
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function mobile(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => filled($value) ? (Identifiers::normalizeMobile($value) ?? $value) : null);
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function nationalCode(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => filled($value) ? Identifiers::toLatinDigits(trim($value)) : null);
    }

    /**
     * Users holding any role in the tenant.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInTenant(Builder $query, Tenant $tenant): void
    {
        $query->whereExists(fn (QueryBuilder $roles) => $roles
            ->selectRaw('1')
            ->from(config('permission.table_names.model_has_roles'))
            ->whereColumn(config('permission.column_names.model_morph_key'), $query->qualifyColumn('id'))
            ->where('model_type', $this->getMorphClass())
            ->where('tenant_id', $tenant->getKey()));
    }

    /**
     * @param  Builder<self>  $query
     * @param  Tenant|string  $tenant  A tenant or a qualified tenant ID column in the outer query.
     */
    public function scopeWorkflowFollowersIn(Builder $query, Tenant|string $tenant): void
    {
        $inTenant = fn (Builder $tenants) => $tenant instanceof Tenant
            ? $tenants->whereKey($tenant->getKey())
            : $tenants->whereColumn('tenants.id', $tenant);

        $query->whereHas('tenants', $inTenant)->where(fn (Builder $staff) => $staff
            ->whereHas('staffTenants', $inTenant)
            ->orWhereHas('superAdminTenants'));
    }

    /**
     * Ids of the roles the user holds in the tenant.
     *
     * @return list<int>
     */
    public function roleIdsIn(Tenant $tenant): array
    {
        return $this->roleIdsInTenant($tenant->getKey());
    }

    /**
     * @return list<int>
     */
    private function roleIdsInTenant(int $tenantId): array
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->where(config('permission.column_names.model_morph_key'), $this->getKey())
            ->where('model_type', $this->getMorphClass())
            ->where('tenant_id', $tenantId)
            ->pluck('role_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * The user's tenants (by name), each with the roles held there.
     *
     * @return SupportCollection<int, array{tenant: Tenant, roles: Collection<int, Role>}>
     */
    public function memberships(): SupportCollection
    {
        $rows = DB::table(config('permission.table_names.model_has_roles'))
            ->where(config('permission.column_names.model_morph_key'), $this->getKey())
            ->where('model_type', $this->getMorphClass())
            ->get(['tenant_id', 'role_id']);

        $roles = Role::query()->whereKey($rows->pluck('role_id')->unique())->get()->keyBy('id');

        return Tenant::query()->whereKey($rows->pluck('tenant_id')->unique())->orderBy('name')->get()
            ->map(fn (Tenant $tenant): array => [
                'tenant' => $tenant,
                'roles' => $roles->only($rows->where('tenant_id', $tenant->getKey())->pluck('role_id')->all())->values(),
            ]);
    }

    /**
     * Adds `tenants_count`: the number of tenants in which the user holds
     * any role.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithTenantsCount(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }

        $query->selectSub(fn (QueryBuilder $roles) => $roles
            ->selectRaw('count(distinct tenant_id)')
            ->from(config('permission.table_names.model_has_roles'))
            ->whereColumn(config('permission.column_names.model_morph_key'), $query->qualifyColumn('id'))
            ->where('model_type', $this->getMorphClass()), 'tenants_count');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isSuperAdmin() || $this->adminPanelTenants()->exists();
    }

    /**
     * @return Collection<int, Tenant>
     */
    public function getTenants(Panel $panel): Collection
    {
        if ($this->isSuperAdmin()) {
            return Tenant::query()->active()->orderBy('name')->get();
        }

        return $this->adminPanelTenants()->orderBy('name')->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if (! $tenant instanceof Tenant || ! $tenant->is_active) {
            return false;
        }

        return $this->isSuperAdmin() || $this->adminPanelTenants()->whereKey($tenant->getKey())->exists();
    }

    /** @return Builder<Tenant> */
    private function adminPanelTenants(): Builder
    {
        $permissionKey = config('permission.column_names.permission_pivot_key') ?? 'permission_id';
        $teamKey = config('permission.column_names.team_foreign_key');
        $headOfficePermissionIds = $this->headOfficePermissionIds() ?? [];
        // A grant admits where the user holds a role, or else only a
        // head-office member, with a permission they have there (ADR 0238).
        $directGrantTenants = DB::table(config('permission.table_names.model_has_permissions'), 'grants')
            ->join(config('permission.table_names.permissions').' as permission', 'permission.id', '=', "grants.{$permissionKey}")
            ->where('grants.'.config('permission.column_names.model_morph_key'), $this->getKey())
            ->where('grants.model_type', $this->getMorphClass())
            ->where('permission.guard_name', 'web')
            ->where(fn (QueryBuilder $grants): QueryBuilder => $grants
                ->whereIn("grants.{$teamKey}", $this->tenants()->select('tenants.id')->getQuery())
                ->orWhereIn("grants.{$permissionKey}", $headOfficePermissionIds))
            ->select("grants.{$teamKey}");

        $admitted = Tenant::query()->active()->where(fn (Builder $query): Builder => $query
            ->whereIn('tenants.id', $this->staffTenants()->select('tenants.id')->getQuery())
            ->orWhereIn('tenants.id', $directGrantTenants));

        // Whoever enters the head office's panel enters every tenant's (ADR 0238).
        $primaryId = $this->headOffice['primary'];

        return $primaryId !== null && (clone $admitted)->whereKey($primaryId)->exists()
            ? Tenant::query()->active()
            : $admitted;
    }

    /**
     * Whether the user may work in the tenant outside the admin panel
     * (user panel / public site), in any role.
     */
    public function belongsToTenant(Tenant $tenant): bool
    {
        if (! $tenant->is_active) {
            return false;
        }

        return $this->isSuperAdmin() || $this->tenants()->whereKey($tenant->getKey())->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
