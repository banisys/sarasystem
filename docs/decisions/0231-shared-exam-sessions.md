# 0231 — Shared exam sessions

- **Date:** 2026-12-16
- **Status:** accepted

## Context

Class editors need to schedule the same exam sitting on several class calendars within one branch.

## Options considered

- Create unrelated copies in each class. The conflict checks would treat a shared room or invigilator as a clash.
- Attach several classes to one session. Each attendance list, seating plan, and online exam would need a new way to identify its class.
- Group the existing per-class exam sessions, following the shared teaching schedule's use of a group identifier.

## Decision

«جلسه آزمون مشترک» in the class calendar's add form includes the current class and requires at least one other class. Staff need view and update access to every selected class in the current branch. The planner creates all sessions in a single transaction. Sessions from different classes in the same group may use the same location and invigilators when their start and end times match. All other conflicts still apply.

## Consequences

Each class manages its own session, attendance, seating plan, and linked online exam. A change to one session applies to its class, and overlapping times that no longer match are checked for clashes. Leaving the location blank uses each class's usual location.

[ADR 0232](0232-shared-non-instructional-sessions.md) extends the same session grouping to non-instructional sessions.
