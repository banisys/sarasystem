# 0238 — One permission set per role; access elsewhere only for head-office members

- **Date:** 2026-12-18
- **Status:** accepted

## Context
Since [ADR 0202](0202-role-permissions-per-tenant.md), a role kept a separate permission set for each tenant, and the role form had one tab per tenant. The organization found this confusing. A role such as «مدیر شعبه» should mean the same thing everywhere. Its holder should get its permissions only in the tenant where they hold it. A person who also needs access in another tenant gets it individually on «دسترسی‌های مستقیم». Only head-office (primary tenant) members may receive access in tenants where they hold no role. That access may not exceed what they have in the head office. For example, a head-office member who cannot delete classes there cannot delete them anywhere else.

## Options considered
- **Keep per-tenant role sets** and ask super admins to keep them equal. This keeps the confusing tabs.
- **One set per role, with direct grants for exceptions** (chosen). The tabs go away, and a grant outside one's own tenants is limited by the head office.
- **Head-office members get their role permissions in every tenant automatically.** This needs no per-person setup, but a head-office member's access to a branch could no longer be granted or withheld per person.

## Decision
- `role_has_permissions` has no `tenant_id` again. A role's permissions apply in every tenant where the role is held (`model_has_roles.tenant_id`). The migration kept each role's permissions in the primary tenant. For a role with none there, it kept the union of all tenants.
- The role form has no tenant tabs and no «کپی دسترسی‌ها از شعبه‌ی دیگر». «دسترسی‌ها» saves one set ([SavesRolePermissions](../../app/Filament/Resources/Roles/Pages/Concerns/SavesRolePermissions.php)). Permissions outside the form's catalog stay.
- A user is a **member** of a tenant when they hold any role there. Direct grants and denials in a member tenant work as before ([ADR 0196](0196-direct-user-permissions.md), [ADR 0203](0203-taking-role-permissions-from-an-account.md)).
- In a tenant where the user holds no role, [User::getDirectPermissions()](../../app/Models/User.php) counts a direct grant only when the user is a head-office member and the permission is among their head-office permissions. These are their roles' permissions there, without denials, plus their direct grants there (`User::directGrantLimit()`, `User::headOfficePermissionIds()`). The check runs on every permission check, so access elsewhere follows later changes in the head office. Admin panel admission ([ADR 0198](0198-admin-entry-with-direct-permissions.md)) and the staff pyramid use the same limit.
- On «دسترسی‌های مستقیم», the branch tabs are the user's own tenants. Head-office members also get every active tenant. In a tab where the user holds no role, only the permissions they have in the head office can be ticked, and «انتخاب همه» ticks only those. Saving processes the head office first and drops anything outside the limit.

## Consequences
- A new tenant needs no role setup. `DefaultRoles::grantIn()` is gone, and `roles:install-defaults` grants the defaults once.
- Per-tenant differences in a role need a different role or per-person direct grants and denials.
- Existing direct grants in non-member tenants stay stored. Those that no longer qualify have no effect, and the editor removes them the next time that tab is saved.
- An installation without a primary tenant gives nobody access outside their own tenants.
