<?php

namespace Tests\Concerns;

use App\Authorization\DefaultRoles;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Spatie\Permission\Models\Permission;

trait InteractsWithTenants
{
    /**
     * Give the user a (global) role inside one tenant.
     */
    protected function grantRole(User $user, Tenant $tenant, string $role): void
    {
        $previousTeam = getPermissionsTeamId();

        setPermissionsTeamId(null);
        Role::findOrCreate($role, 'web');

        setPermissionsTeamId($tenant->getKey());
        $user->unsetRelation('roles')->assignRole($role);

        setPermissionsTeamId($previousTeam);
        $user->unsetRelation('roles');
    }

    /**
     * Give a (global) role the given permissions in every existing tenant
     * (role permissions are per tenant, ADR 0202), creating both if needed.
     *
     * @param  list<string>  $permissions  e.g. ['ViewAny:User', 'Create:User']
     */
    protected function roleWithPermissions(string $role, array $permissions): Role
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId(null);

        $model = Role::findOrCreate($role, 'web');
        $permissionModels = array_map(fn (string $name) => Permission::findOrCreate($name, 'web'), $permissions);

        foreach (Tenant::query()->pluck('id') as $tenantId) {
            setPermissionsTeamId($tenantId);
            $model->unsetRelation('permissions')->givePermissionTo($permissionModels);
        }

        setPermissionsTeamId($previousTeam);
        $model->unsetRelation('permissions');

        return $model;
    }

    /**
     * Act inside the admin panel of the tenant, as Filament and the tenant
     * middleware would set it up for a request.
     */
    protected function actingInPanel(User $user, Tenant $tenant): void
    {
        $this->actingAs($user);
        Filament::setCurrentPanel('admin');
        Filament::setTenant($tenant);
        $tenant->makeCurrent();
        $user->unsetRelation('roles')->unsetRelation('permissions');
    }

    /**
     * Make the user admin-panel staff in the tenant: give them the default
     * «کارمند» role, which lets its holders into the admin panel (ADR 0237).
     */
    protected function makeStaff(User $user, Tenant $tenant): void
    {
        $this->panelRole();
        $this->grantRole($user, $tenant, DefaultRoles::STAFF);
    }

    /**
     * The global «کارمند» role, made if needed, with admin panel entry on.
     */
    protected function panelRole(): Role
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId(null);

        $role = Role::findOrCreate(DefaultRoles::STAFF, 'web');
        $role->forceFill(['label' => $role->label ?? 'کارمند', 'grants_admin_panel' => true])->save();

        setPermissionsTeamId($previousTeam);

        return $role;
    }
}
