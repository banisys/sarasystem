# 0205 — Workflow step deadlines and follow-up

- **Date:** 2026-12-08
- **Status:** accepted

## Context

A workflow designer needs to give a step a time limit and notify a person or role to follow up if the case is still waiting after that time.

## Options considered

- Transferring the case would let the recipient process it at the cost of changing who is authorized to do the work.
- Adding a follow-up entry in the cartable lets the recipient see the overdue case and who it waits for. The assignee keeps the authority to act on the workflow.

## Decision

- «مهلت و پیگیری» is optional per step. The designer sets a positive duration in minutes, hours or days and one recipient in the step's branch. A named recipient must be a branch member with staff or super-admin access. For a role, each eligible holder in that branch receives the notification.
- The case snapshots the settings with its steps. Each entry to a step, including a return, starts a new period of elapsed time. Claiming or releasing the case leaves that period intact.
- The scheduler checks once a minute with `workflows:notify-overdue`. It locks and rechecks the case, then records successful delivery together with the database notifications. Each visit to a step gets at most one round of notifications. If there are no eligible recipients, a later check can deliver once they become eligible.
- After delivery, the open case appears in the recipient's «کارتابل من» for read-only follow-up, even if the case was claimed. The entry opens the case in the step's branch ([ADR 0207](0207-cartable-across-branches.md)). Access follows current branch eligibility and role membership. The follow-up entry disappears when the case leaves the step or closes.

## Consequences

Editing a workflow's deadline affects new cases. Existing cases retain the settings from when they started. With the scheduler running, an open case is normally picked up within a minute of its deadline. Notification links open the current follow-up entry while the relevant case is still visible in the recipient's cartable.
