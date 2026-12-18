<?php

namespace App\Authorization;

use App\Models\Role;
use App\Models\Tenant;
use Closure;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The roles every installation starts with, whatever the organization is:
 * a school chain, a language institute or a company (ADR 0039). Their keys
 * are fixed so the code can rely on them; their labels and permissions are
 * the organization's to change.
 *
 * Modules add the permissions of their screens with grant() in their
 * service provider, and other defaults (e.g. class roles) with installing().
 * A permission granted to a role is also given to the roles above it
 * (PARENTS), so a manager can always assign the roles below them (ADR 0003).
 */
class DefaultRoles
{
    public const string ORG_ADMIN = 'org_admin';

    public const string TENANT_MANAGER = 'tenant_manager';

    public const string EDUCATION_OFFICER = 'education_officer';

    public const string REGISTRAR = 'registrar';

    public const string FINANCE_OFFICER = 'finance_officer';

    public const string INSTRUCTOR = 'instructor';

    public const string LEARNER = 'learner';

    public const string STAFF = 'staff';

    /**
     * Role => the role right above it.
     *
     * @var array<string, string>
     */
    private const array PARENTS = [
        self::TENANT_MANAGER => self::ORG_ADMIN,
        self::EDUCATION_OFFICER => self::TENANT_MANAGER,
        self::REGISTRAR => self::TENANT_MANAGER,
        self::FINANCE_OFFICER => self::TENANT_MANAGER,
    ];

    /**
     * Roles whose holders enter the admin panel when the role is made. The
     * organization can switch it on or off in the role form (ADR 0237).
     *
     * @var list<string>
     */
    private const array ADMIN_PANEL_ROLES = [
        self::ORG_ADMIN,
        self::TENANT_MANAGER,
        self::EDUCATION_OFFICER,
        self::REGISTRAR,
        self::FINANCE_OFFICER,
        self::STAFF,
    ];

    /**
     * @var array<string, list<string>> role => permission names
     */
    private array $permissions = [];

    /**
     * @var list<Closure(): void>
     */
    private array $installers = [];

    /**
     * Role keys with their default labels, in the order they are listed.
     *
     * @return array<string, string>
     */
    public function definitions(): array
    {
        return [
            self::ORG_ADMIN => 'مدیر ستاد',
            self::TENANT_MANAGER => 'مدیر '.config('madreseyeto.tenant_label'),
            self::EDUCATION_OFFICER => 'کارشناس آموزش',
            self::REGISTRAR => 'کارشناس ثبت‌نام',
            self::FINANCE_OFFICER => 'کارشناس مالی',
            self::INSTRUCTOR => 'مدرس',
            self::LEARNER => config('madreseyeto.learner_label'),
            config('madreseyeto.guardian_role') => config('madreseyeto.guardian_role_label'),
            self::STAFF => 'کارمند',
        ];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->definitions());
    }

    /**
     * Gives default roles permissions, e.g. `[DefaultRoles::REGISTRAR => DefaultRoles::manage('Student')]`.
     *
     * @param  array<string, list<string>>  $permissions  role => permission names
     */
    public function grant(array $permissions): void
    {
        foreach ($permissions as $role => $names) {
            $this->permissions[$role] = array_values(array_unique([...$this->permissions[$role] ?? [], ...$names]));
        }
    }

    /**
     * Runs after the roles are installed, e.g. to make a module's own defaults.
     *
     * @param  Closure(): void  $installer
     */
    public function installing(Closure $installer): void
    {
        $this->installers[] = $installer;
    }

    /**
     * The role's default permissions, with those of the roles below it.
     *
     * @return list<string>
     */
    public function permissionsFor(string $role): array
    {
        $names = $this->permissions[$role] ?? [];

        foreach (self::PARENTS as $child => $parent) {
            if ($parent === $role) {
                $names = [...$names, ...$this->permissionsFor($child)];
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * Makes the missing default roles with their default permissions. Roles
     * that exist are left as they are, so the organization's changes stay;
     * with $addMissingPermissions they get the default permissions they
     * don't have (e.g. after a new module), and none is taken away.
     *
     * @return list<string> the roles made
     */
    public function install(bool $addMissingPermissions = false): array
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId(null);

        $made = [];
        $rolesToGrant = [];

        foreach ($this->definitions() as $name => $label) {
            $role = Role::query()->whereNull('tenant_id')->where('name', $name)->where('guard_name', 'web')->first();

            if ($role === null) {
                $role = Role::create(['name' => $name, 'guard_name' => 'web', 'label' => $label, 'grants_admin_panel' => in_array($name, self::ADMIN_PANEL_ROLES, true)]);
                $made[] = $name;
            } elseif (! $addMissingPermissions) {
                continue;
            }

            $rolesToGrant[$name] = $role;
        }

        $permissionNames = array_map($this->permissionsFor(...), array_keys($rolesToGrant));
        $permissions = $this->findOrCreatePermissions(array_values(array_unique(array_merge([], ...$permissionNames))));

        // Role permissions are per tenant (ADR 0202): the defaults go to every tenant.
        foreach (Tenant::query()->pluck('id') as $tenantId) {
            $this->grantRoles($rolesToGrant, $permissions, $tenantId);
        }

        setPermissionsTeamId($previousTeam);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($this->installers as $installer) {
            $installer();
        }

        return $made;
    }

    /**
     * Gives the default roles that exist their default permissions in the
     * tenant, e.g. for a tenant made after install(). A new tenant otherwise
     * starts without role permissions (ADR 0202). None is taken away.
     */
    public function grantIn(Tenant $tenant): void
    {
        $previousTeam = getPermissionsTeamId();
        $roles = Role::query()->whereNull('tenant_id')->where('guard_name', 'web')->whereIn('name', $this->names())->get()->keyBy('name')->all();
        $permissionNames = array_map($this->permissionsFor(...), array_keys($roles));
        $permissions = $this->findOrCreatePermissions(array_values(array_unique(array_merge([], ...$permissionNames))));

        try {
            $this->grantRoles($roles, $permissions, $tenant->getKey());
        } finally {
            setPermissionsTeamId($previousTeam);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /**
     * @param  array<string, Role>  $roles  by name
     * @param  array<string, Permission>  $permissions  by name
     */
    private function grantRoles(array $roles, array $permissions, int $tenantId): void
    {
        setPermissionsTeamId($tenantId);

        foreach ($roles as $name => $role) {
            $role->unsetRelation('permissions')->givePermissionTo(array_map(fn (string $permission): Permission => $permissions[$permission], $this->permissionsFor($name)));
        }
    }

    /**
     * Makes the missing permissions in one statement. Permission::findOrCreate()
     * forgets the permission cache with each one it makes and reads it all back
     * for the next, which took hundreds of queries per install (ADR 0059).
     *
     * @param  list<string>  $names
     * @return array<string, Permission> by name
     */
    private function findOrCreatePermissions(array $names): array
    {
        $now = now();

        Permission::query()->insertOrIgnore(array_map(
            fn (string $name): array => ['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
            $names,
        ));

        return Permission::query()->where('guard_name', 'web')->whereIn('name', $names)->get()->keyBy('name')->all();
    }

    /**
     * Whether the name is a default role's (global roles only).
     */
    public function isDefaultRoleName(?string $name): bool
    {
        return $name !== null && in_array($name, $this->names(), true);
    }

    /**
     * The usual permissions to manage a model: list, view, create, edit,
     * delete, and reorder for lists sorted by hand.
     *
     * @return list<string>
     */
    public static function manage(string $model, bool $reorder = false): array
    {
        $actions = ['ViewAny', 'View', 'Create', 'Update', 'Delete', ...($reorder ? ['Reorder'] : [])];

        return array_map(fn (string $action): string => "{$action}:{$model}", $actions);
    }

    /**
     * Permissions to list and view a model.
     *
     * @return list<string>
     */
    public static function view(string $model): array
    {
        return ["ViewAny:{$model}", "View:{$model}"];
    }
}
