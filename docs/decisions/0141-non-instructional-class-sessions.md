# 0141 — Non-instructional class sessions

- **Date:** 2026-11-25
- **Status:** accepted

## Context

The class calendar offered two categories for an additional session and let staff attach a subject. Staff need one way to add a session outside the teaching and exam schedules.

## Options considered

- Keep the previous categories internally and present one form.
- Store one category and remove subject links from those sessions.

## Decision

The «افزودن» menu offers «جلسه‌ی غیر درسی». [SessionPlanner](../../Modules/Class/app/Services/SessionPlanner.php) assigns the category on creation, and PostgreSQL requires an empty subject on every non-instructional session. Its edit form omits the subject field as well. Teaching and exam sessions still use subjects.

The add dialog offers an optional «عنوان جلسه» field. When entered, the title appears on the calendar. The dialog keeps the date and time together, places the delivery method next to the location when space allows, and keeps «ثبت جلسه» visible when the form scrolls. Staff can search the class's available teachers in the picker.

## Consequences

The migration consolidates both former categories and clears their subject links. It preserves session IDs and associated records such as attendance. The original category and subject cannot be recovered by rolling the migration back.

Use «جلسهٔ مشترک» to add one non-instructional session to several class calendars in the same branch ([ADR 0232](0232-shared-non-instructional-sessions.md)).
