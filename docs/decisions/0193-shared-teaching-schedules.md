# 0193 — Shared teaching schedules

- **Date:** 2026-12-04
- **Status:** accepted

## Context
Class editors need to schedule teaching at the same time for several classes from «تقویم کلاسی». Each class needs its own calendar entries, roster, attendance and teaching progress.

## Options considered
- Copy the schedule settings once into each selected class. Later timetable changes would need to be repeated in every class.
- Attach several classrooms to one session record. Attendance, content, access and online rooms would need new rules for multi-class sessions.
- Group the existing per-class schedules. Editors can manage the recurring program together while the established per-class session workflow continues.

## Decision
«برنامه درسی مشترک» adds a searchable multi-select to the teaching schedule form. The current class is included automatically. The server requires at least one other class and view and update access to every class in the same branch. Available subjects and teachers are shared by all selected classes.

Each class has a schedule row with the same `shared_group_id`, and the usual generation and history rules apply to its own sessions ([ADR 0023](0023-class-schedules-and-sessions.md)). Creation and edits run in a single transaction. Sessions from different classes in the same group may share a teacher or location when their start and end times match exactly. Other overlaps are checked normally, including manually moved sessions with different times. Validation in any class rolls back the full operation.

## Consequences
The class list is chosen on creation. Editing or deleting the recurring schedule from any participating class affects the group. Editors still manage individual sessions per class. Past sessions and manual changes follow the existing retention rules, including remembered skipped dates. Each class keeps its own online room configuration.
