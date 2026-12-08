# 0208 — All workflow cases across permitted branches

- **Date:** 2026-12-08
- **Status:** accepted

## Context

Managers who monitor several branches need one read-only list of workflow cases. «کارتابل من» already combines personal assignments across accessible branches ([ADR 0207](0207-cartable-across-branches.md)). Case monitoring uses separate permissions and follows case ownership.

## Options considered

- Keep one list per branch. Managers would switch branches to find cases they can monitor.
- Combine cases across branches where the manager has list permission. Each case can open in its owner branch, where the existing detail permission applies.

## Decision

«همه‌ی پرونده‌ها» combines cases from active branches the user can enter in the admin panel and where they have `ViewAny:WorkflowCase`. The branch switcher shows «مستقل از شعبه». The list shows the branch that owns the case.

Viewing a case or its flowchart requires `View:WorkflowCase` in the owner branch in addition to list access. The links use that branch’s URL. A case’s current step can run in a different branch.

## Consequences

The selected branch does not filter the report. Access to list or view a case follows the permissions of its owner branch.
