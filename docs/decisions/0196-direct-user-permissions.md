# 0196 — Direct user permissions in a branch

- **Date:** 2026-12-05
- **Status:** accepted

## Context

A branch sometimes needs to grant an existing member an individual permission. Roles still provide the common permission sets.

## Options considered

- Create and assign a dedicated role for each exception.
- Store individual grants in Spatie's existing branch-scoped direct-permission assignments.

## Decision

The «دسترسی‌های مستقیم» row action opens a dedicated page under the branch's users resource. Super admins can select registered web permissions for the member using Shield's permission groups. Checkboxes represent the account's direct grants in the selected branch ([ADR 0197](0197-cross-branch-direct-permissions.md)). Effective permissions include both these grants and the permissions inherited through roles.

The editor preserves grants outside its displayed catalog. Removing a user's branch membership clears that branch's role assignments and direct grants. To protect privileged accounts whose identity is shared across branches, the permission-subset check in [ADR 0003](0003-role-assignment-rules.md) includes every direct grant the account holds.

## Consequences

An individual grant affects one account in one branch. Direct web grants can admit a user to that branch’s admin panel ([ADR 0198](0198-admin-entry-with-direct-permissions.md)). Granting another user the same exception requires a separate assignment.

## Update 2026-12-07
The editor also shows the permissions the account has through its roles in the selected branch. These permissions are checked and gray. Since [ADR 0203](0203-taking-role-permissions-from-an-account.md), unchecking one takes it away from this account in the branch. Direct grants are red (`.direct-permissions` in the admin theme), and a legend explains both colors. Role permissions are never saved as direct grants. If a permission is both a role permission and a direct grant, the direct grant remains editable.

