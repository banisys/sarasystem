# 0230 — Add one exam session at a time

- **Date:** 2026-12-16
- **Status:** accepted

## Context

The class calendar's «افزودن برنامهٔ آزمون» dialog used repeatable forms to submit several exam sessions together. The user asked for a single form.

## Options considered

- Keep repeatable forms for staff entering an entire exam timetable in one submission.
- Use one form per exam session, with a separate submission for each session.

## Decision

Use the shared exam-session form directly in the add dialog. «ثبت جلسهٔ آزمون» submits one session through the existing planner.

## Consequences

Staff open «جلسه آزمون» again to add another session. Subject, invigilator and conflict checks still run for each submission. Existing callers of the planner can continue to submit batches.

One sitting can be added to several class calendars at once under [ADR 0231](0231-shared-exam-sessions.md).
