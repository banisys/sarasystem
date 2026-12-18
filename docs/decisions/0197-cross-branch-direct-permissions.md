# 0197 — Choose the branch for direct user permissions

- **Date:** 2026-12-05
- **Status:** accepted

## Context

An account can receive an individual permission in another branch before it holds a role there.

## Options considered

- Require a role assignment in the destination branch and open the editor there.
- Keep the account open in its existing users resource and choose a destination branch for the direct grant.

## Decision

Super admins can select any active branch in the [direct permission editor](../../app/Filament/Resources/Users/Pages/EditUserPermissions.php). The URL separates the branch used for account lookup from the selected branch used for permission reads and writes. The selection defaults to the branch used for account lookup. The editor uses the existing Spatie permission assignments from [ADR 0196](0196-direct-user-permissions.md).

## Consequences

The grant is effective when permissions are evaluated in the selected branch. A direct grant creates no membership or staff role. The grant can admit the account to that branch’s admin panel ([ADR 0198](0198-admin-entry-with-direct-permissions.md)). Changing the selected branch opens its saved selections (superseded by the tabs below: unsaved changes now stay across tabs).

## Update 2026-12-07
The «تغییر شعبهٔ دسترسی» button was replaced by one tab for each active branch, with the primary branch first, as in the role form ([ADR 0202](0202-role-permissions-per-tenant.md)). The open tab is kept in `?permission_branch={slug}`. The page keeps the selections from the tabs opened, so you no longer need to save before you switch tabs. A single save writes the direct grants for every opened branch.

## Update 2026-12-18
Tabs are limited to the account's own branches, plus every active branch for a head-office member. A head-office member has their head-office permissions in every branch automatically. Where they hold no role, the tab can only take those away or give them back ([ADR 0238](0238-organization-wide-role-permissions.md)).
