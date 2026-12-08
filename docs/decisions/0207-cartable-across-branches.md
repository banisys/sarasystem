# 0207 — A cartable across accessible branches

- **Date:** 2026-12-08
- **Status:** accepted

## Context

Staff who work in several branches need one list of their workflow assignments and overdue follow-ups. A workflow step runs in the branch designated for it, which can differ from the case owner.

## Options considered

- Keep separate lists per branch. This requires staff to switch branches to discover other assignments.
- Combine eligible assignments in one list and open each case in the branch of its current step. This gives staff a single inbox while keeping the context needed by workflow actions and module integrations.

## Decision

«کارتابل من» and its menu count cover every active branch the account can access in the admin panel. Role assignment and overdue follow-up eligibility are evaluated in the current step’s branch. The list shows «مستقل از شعبه» in the tenant switcher and identifies the step’s branch on each row.

The case link points to the step’s branch. Opening a case still checks the current assignment or follow-up recipient and the branch in the URL. Workflow actions and database notifications use the same branch context as before.

## Consequences

Switching the selected branch shows the same inbox. The case and its owner can be in different branches, and a role held in one branch gives no cartable access through the same role in another branch.
