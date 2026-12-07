# 0203 — Taking role permissions away from one account

- **Date:** 2026-12-07
- **Status:** accepted

## Context
On «دسترسی‌های مستقیم», a super admin can now see the permissions an account has through its roles ([ADR 0196](0196-direct-user-permissions.md)). Sometimes one person should not have one of those permissions in one branch, while everyone else keeps the role unchanged.

## Options considered
- **A denial list per account and branch:** subtract denied permissions from the role permissions when checking access. Roles remain shared and unchanged.
- **Replace the role with direct grants:** remove the role from the account and grant the remaining permissions directly. The account would stop receiving later changes to the role, and its role badge would disappear.
- **A dedicated role for the exception:** this duplicates roles and does the same work as the denial list in a more awkward way.

## Decision
We chose a denial list. The `user_permission_denials` table stores (user, permission, tenant) rows. [User::getPermissionsViaRoles()](../../app/Models/User.php) removes the account's denied permissions in the current tenant, so `can()`, `getAllPermissions()` and the role assignment rules all follow it. `permissionsGrantedByRoles()` still returns the full set from the roles.

On the page, role permissions are checked boxes in gray. If you uncheck one, it appears crossed out in red, and saving stores a denial in that branch. Checking it again removes the denial. A checked permission that the roles do not give is saved as a direct grant, which is shown in red. Removing the account's membership in a branch clears its denials there, and deleting a branch removes them by cascade. The staff pyramid also subtracts denials.

## Consequences
- A denial affects one account in one branch. It does not change the role, and other holders keep the permission.
- A denial only removes a permission that comes from a role. It does not block a direct grant of the same permission.
- If a role later gains a permission that was denied before, the account still does not get it in that branch until the denial is removed.
