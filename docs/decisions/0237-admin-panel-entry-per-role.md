# 0237 — Admin panel entry as a switch on each role

- **Date:** 2026-12-18
- **Status:** accepted

## Context

To enter a tenant's admin panel, a user needed Shield's `panel_user` role «کارمند (ورود به پنل)» in that tenant, in addition to the roles that carry their permissions. Every staff member therefore held two roles. The roles list had a role that wasn't a job, and the hiring forms had a separate «دسترسی به پنل مدیریت» toggle that only added `panel_user`. The organization wanted to remove that role and decide panel entry in the role form.

## Options considered

- **Keep `panel_user`.** It needs no migration, but staff still need two roles.
- **A permission (for example `Access:AdminPanel`) ticked in the role's permission tabs.** It would be per tenant like other permissions ([ADR 0202](0202-role-permissions-per-tenant.md)). However, it would be hidden among model permissions, and the subset rule ([ADR 0003](0003-role-assignment-rules.md)) would block assigning panel-granting roles to people without it.
- **A switch on the role (`roles.grants_admin_panel`).** It is one clear field in «مشخصات نقش» and makes staff need one role. It applies in every tenant where the role is held.

## Decision

- `roles.grants_admin_panel` (boolean) — «ورود به پنل مدیریت» in the role form. A user enters the admin panel of an active tenant when they hold a role there with the switch on (`User::staffTenants()`, `Role::allowingAdminPanel()`). A direct web permission still admits too ([ADR 0198](0198-admin-entry-with-direct-permissions.md)). The global `super_admin` role always enters every tenant. Its switch is shown on and disabled.
- Default roles made by `DefaultRoles::install()`: on for `org_admin`, `tenant_manager`, `education_officer`, `registrar`, `finance_officer` and `staff` «کارمند». Off for `instructor`, `learner` and the guardian role, because teachers, learners and parents use the user panel. Existing roles keep the organization's setting.
- `panel_user` is removed, and Shield's `panel_user` option is disabled in `config/filament-shield.php`. The migration turns the switch on for those default roles. In each tenant where a `panel_user` holder had no other role allowing entry, it gives them «کارمند» there, so nobody lost access. Super admins are skipped. Workflow cases assigned to `panel_user` move to «کارمند».
- The hiring forms (quick entry and the job application's final approval) lose their «دسترسی به پنل مدیریت» toggle. Entry comes from the chosen roles.
- Learner registration (quick entry, import, preregistration) never offers a role that allows panel entry.

## Consequences

- Staff need one role. To give a teacher panel entry, give them a second role with the switch on (e.g. «کارمند»), or turn it on for «مدرس».
- The switch is per role, not per tenant: a role that opens the panel does so in every tenant where it is held.
- Turning the switch on for a role gives entry to all its current holders at once.
- The staff pyramid names groups only after roles with permissions in the tenant, so «کارمند» (no permissions) doesn't appear in group names.
