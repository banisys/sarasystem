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

The grant is effective when permissions are evaluated in the selected branch. A direct grant creates no membership or staff role. The grant can admit the account to that branch’s admin panel ([ADR 0198](0198-admin-entry-with-direct-permissions.md)). Changing the selected branch opens its saved selections, so changes should be saved before switching.
