# 0198 — Admin entry with a direct branch permission

- **Date:** 2026-12-05
- **Status:** accepted

## Context

The admin panel checked for the staff role before checking resource permissions. An account given a direct permission in a branch without a role there could therefore be denied entry before the permission was evaluated.

## Options considered

- Require a staff role in the destination branch.
- Recognize direct web permissions as a form of admin panel admission in their own branch.

## Decision

[User](../../app/Models/User.php) uses one active-branch query for admin admission, tenant switching, and direct tenant URLs. A staff role or a direct web permission in an active branch makes that branch available. Super admins keep installation-wide access. Resource and action policies still check the specific permissions.

## Consequences

The last direct grant can be revoked to remove this route into the branch for an account without a staff role there. Direct permissions still create no membership, staff role, or user-panel access. The staff pyramid counts effective permissions for employees who can enter via either form of admission.

## Update 2026-12-18
Whoever can enter the head office's panel can enter every active branch's panel. A direct grant in a branch where the account holds no role admits it only when the permission is one of its head-office permissions ([ADR 0238](0238-organization-wide-role-permissions.md)).
