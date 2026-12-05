# 0195 — Edit user roles from the users list

- **Date:** 2026-12-05
- **Status:** accepted

## Context
An existing account's identity fields apply across the installation. Its role assignments belong to individual branches.

## Options considered
- Edit role assignments alongside identity fields.
- Open role assignments from the users list in a separate dialog.

## Decision
Add «نقش‌ها» to the actions for a current-branch user. The dialog reuses the assignment field and permission rules from [ADR 0003](0003-role-assignment-rules.md). It displays the branch in its heading and saves assignments for that branch.

## Consequences
The identity editor still displays the read-only membership summary. The creation form still assigns initial roles. To manage roles in another branch, open its users list.
