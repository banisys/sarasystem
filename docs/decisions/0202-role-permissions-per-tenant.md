# 0202 — Role permissions per tenant

- **Date:** 2026-12-07
- **Status:** superseded by [0238](0238-organization-wide-role-permissions.md)

## Context
Before this change, a role was either global or limited to one tenant, and its permissions were the same in every tenant where it was assigned. The head office needed to give the same role a different set of permissions in each tenant, for example extra permissions for «ستاد» only. The role form also had a «شعبه» field that limited a role to one tenant.

## Options considered
- **Shared base and tenant additions:** an «همه‌ی شعبه‌ها» set applies everywhere, and each tenant can add permissions. Default roles and new tenants would keep working without setup.
- **A separate set for each tenant:** each tenant has its own set and nothing is shared. Every tenant is configured on its own.
- **One role per tenant:** use tenant-specific roles with the same name. Assignment and labels would be duplicated in each tenant.

## Decision
We chose a separate set for each tenant. `role_has_permissions` has a required `tenant_id`. [Role::permissions()](../../app/Models/Role.php) reads and writes the current Spatie team, so `givePermissionTo()` and `syncPermissions()` work in the current tenant. Spatie's cached permission-to-role lookup ignores the tenant, so [User::hasPermissionViaRole()](../../app/Models/User.php) checks the permissions of the user's roles in the current tenant.

All roles are global. The «شعبه» field was removed, and the migration made the remaining tenant-specific role (`counselor`) global. Its permissions moved to its former tenant, and a global role's permissions were copied to every tenant.

The [role form](../../app/Filament/Resources/Roles/RoleResource.php) has one tab for each active tenant, with the primary tenant first. The tab for the current panel tenant opens first. The open tab is kept in the URL as `?branch={tenant id}`, so it reopens after a page reload. Opening a tab loads that tenant's permissions into the Shield checkboxes below it. [EditsPermissionsByTenant](../../app/Filament/Resources/Roles/Pages/Concerns/EditsPermissionsByTenant.php) stores the selections from opened tabs, and saving writes only those tenants. Permissions outside the form's catalog remain unchanged. «کپی دسترسی‌ها از شعبه‌ی دیگر» replaces the selections in the open tab with the permissions of another branch, including unsaved selections from that branch's tab. The copy is saved with the form.

## Consequences
- A new tenant starts with no role permissions. A super admin sets them in each role's tab or copies them from another branch. `roles:install-defaults --add-missing-permissions` gives every tenant the default roles' missing defaults, and `DefaultRoles::grantIn($tenant)` does this for one tenant. The tutorial uses `grantIn()` for the branches it creates.
- Reading `$role->permissions` without a current tenant returns nothing. Writing them without a current tenant fails. Code outside a request must switch the tenant first (`$tenant->execute()` or `setPermissionsTeamId()`).
- Screens that show a role's permissions show those in the current tenant. These include the roles list's permission count, the access map's per-role view, and the role pyramid.
- A tenant's role permissions are deleted with the tenant (foreign key cascade).
