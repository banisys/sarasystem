# 0232 — Shared non-instructional sessions

- **Date:** 2026-12-16
- **Status:** accepted

## Context

Staff need to schedule a non-instructional session across several class calendars in the same branch.

## Options considered

- Keep separate creation forms for each class and require staff to enter the same session several times.
- Extend the shared exam session mechanism to non-instructional sessions and retain each class's session record.

## Decision

The «جلسه‌ی غیر درسی» add form offers «جلسهٔ مشترک». The current class is included, and staff select at least one more class they may view and edit in the same branch. Teaching staff selected on the form must be eligible in every participating class. The planner saves all class sessions in one transaction and allows an exact time match for shared staff or locations within the group.

The session group column introduced for exams in [ADR 0231](0231-shared-exam-sessions.md) now serves both manual session kinds. The migration renames the column and preserves existing groups.

## Consequences

Each class manages its own attendance, files, and edits. For online sessions the form applies the selected settings to each class's own room assignment. An entered link is the same for every class in the group.
