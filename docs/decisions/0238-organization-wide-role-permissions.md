# 0238 — One permission set per role; head-office members have their head-office access everywhere

- **Date:** 2026-12-18
- **Status:** accepted

## Context
Since [ADR 0202](0202-role-permissions-per-tenant.md), a role kept a separate permission set for each tenant, and the role form had one tab per tenant. The organization found this confusing. A role such as «مدیر شعبه» should mean the same thing everywhere. Its holder should get its permissions only in the tenant where they hold it. Head-office (primary tenant) staff oversee every branch. They should automatically have in every tenant what they have in the head office, and nothing more. For example, a head-office member who cannot delete classes there cannot delete them anywhere.

## Options considered
- **Keep per-tenant role sets** and ask super admins to keep them equal. This keeps the confusing tabs.
- **One set per role; head-office members get access elsewhere only through per-person direct grants, capped by the head office.** Each branch would need setup for each head-office person. This was briefly implemented the same day. The organization then asked for the access to be automatic.
- **One set per role; head-office members automatically have their head-office permissions in every tenant** (chosen). Exceptions are made per person and branch by taking permissions away.

## Decision
- `role_has_permissions` has no `tenant_id` again. A role's permissions apply in every tenant where the role is held (`model_has_roles.tenant_id`). The migration kept each role's permissions in the primary tenant. For a role with none there, it kept the union of all tenants.
- The role form has no tenant tabs and no «کپی دسترسی‌ها از شعبه‌ی دیگر». «دسترسی‌ها» saves one set ([SavesRolePermissions](../../app/Filament/Resources/Roles/Pages/Concerns/SavesRolePermissions.php)). Permissions outside the form's catalog stay.
- A user is a **member** of a tenant when they hold any role there. A **head-office member** holds a role in the primary tenant.
- **Head-office permissions** are the user's permissions in the head office. They are the head-office roles' permissions without denials there, plus direct grants there (`User::headOfficePermissionIds()`). In every other tenant, [User::permissionsGrantedByRoles()](../../app/Models/User.php) adds them to the user's role permissions there (`User::inheritedHeadOfficePermissionIds()`). They behave like role permissions. A denial in a branch ([ADR 0203](0203-taking-role-permissions-from-an-account.md)) takes one away from that person in that branch. They are read on every check, so later changes in the head office apply everywhere at once.
- Whoever can enter the head office's admin panel can enter every active tenant's panel (`User::adminPanelTenants()`).
- In a tenant where the user holds no role, a direct grant counts only when it is among the user's head-office permissions (`User::directGrantLimit()`). Nobody else can widen their access there.
- On «دسترسی‌های مستقیم», the branch tabs are the user's own tenants. Head-office members also get every active tenant. Inherited permissions are ticked in gray like role permissions. In a tab where the user holds no role, only those can be ticked. Unticking one there stores a denial. «انتخاب همه» ticks only what can be ticked. Saving processes the head office first.
- The staff pyramid counts a head-office member's inherited permissions. Their group carries the head-office role names with «(ستاد)».

## Consequences
- A new tenant needs no role setup. `DefaultRoles::grantIn()` is gone, and `roles:install-defaults` grants the defaults once.
- Per-tenant differences in a role need a different role or per-person denials and direct grants.
- Giving someone any role in the head office gives them its permissions in every branch. Head-office roles must be kept as narrow as the person's organization-wide job.
- Head-office members do not appear in a branch's users list unless they hold a role there. They are managed from the head office.
- An installation without a primary tenant gives nobody access outside their own tenants.
