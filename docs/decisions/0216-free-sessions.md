# 0216 — Free sessions

- **Date:** 2026-12-09
- **Status:** accepted

## Context
Staff need meetings that belong to no class, such as a consultation or a staff meeting, with chosen users. They want to create them under «مدیریت کاربران», give each one a title, hosts, guests and participants, and have it appear in each person's «تقویم جلسات». Its page shows only details, gallery and attendance. The form follows «جلسه‌ی غیر درسی».

## Options considered
- **A — A separate model and table** — clean separation / a second calendar source, session page, gallery and attendance to build and keep in sync.
- **B — A `ClassSession` without a class (kind `free`)** — reuses the calendar, session page, gallery and attendance / many class-only paths must tolerate a session without a class.

## Decision
**B.**
- `class_sessions.classroom_id` and `class_attendances.classroom_id` are nullable. A check constraint ties `kind = 'free'` to `classroom_id IS NULL` and no subject. Free sessions have their own `meeting_url`.
- `class_session_participants` (session, user, `role`: host / guest / participant, [SessionParticipantRole](../../Modules/Class/app/Enums/SessionParticipantRole.php)) holds the session's people. Hosts and participants must have a role in the session's branch, and at least one host is required ([FreeSessions](../../Modules/Class/app/Services/FreeSessions.php)). Guest eligibility and access are defined in [ADR 0217](0217-cross-branch-free-session-guests.md).
- Admin: [FreeSessionResource](../../Modules/Class/app/Filament/Resources/FreeSessions/FreeSessionResource.php) «جلسات آزاد» in the «مدیریت کاربران» group, over the [FreeSession](../../Modules/Class/app/Models/FreeSession.php) model (the same table, scoped to `kind = free`), with its own `*:FreeSession` permissions. The education officer default role gets them. Rows can be created, edited, cancelled, restored and deleted. «کلاس‌ها → جلسه‌ها» leaves free sessions out.
- User panel: hosts, guests and participants see the session in «تقویم جلسات». Its page has the «جزئیات», «گالری» and, for hosts, «حضور و غیاب» tabs. Hosts count as class staff in [SessionAccess](../../Modules/Class/app/Services/SessionAccess.php). Guests and participants are on the attendance list. Content, homework, reminders, shared lessons and exams do not apply.
- The online link goes directly to the session's `meeting_url` for its people. The class online rooms do not apply.
- Attendance of free sessions is left out of learners' class attendance counts and report cards.

## Consequences
- Code that reads `$session->classroom` must handle `null`. The guarded paths are listed above. New class-only features must check `isFree()`.
- The module stays one unit: Class owns free sessions, so disabling Class removes them as well.
