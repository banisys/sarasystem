# 0235 — Class roles grant activities per kind of session

- **Date:** 2026-12-17
- **Status:** accepted (narrows [ADR 0070](0070-class-staff-without-limits.md), replaces two class role flags of [ADR 0022](0022-classes.md))

## Context
A class role had two flags, «حضور و غیاب می‌گیرد» and «مطالب جلسه را ثبت می‌کند». Since ADR 0070 they mattered only for attendee roles, yet the «نقش‌های کلاس» list still showed them for staff, so «پشتیبان» looked as if it couldn't take attendance when it could. Activities added later (exams, gallery, reminders, shared lessons, hosting the online room) were open to every staff role in code, and nothing depended on the kind of session, although a class has teaching, non-instructional and exam sessions. The user asked for the class roles page to reflect the kinds of sessions and what roles may do in them.

## Options considered
- **More flags on the role**: one column per activity. No difference between kinds of sessions, and a migration for every new activity.
- **Permissions of the system roles**: these are per branch, not per class. An employee who supervises one class and teaches another can't be expressed (ADR 0022).
- **A list of activities per kind of session on the class role**: one JSON column and one form field. The enum says which activities a kind of session has.

## Decision
- `class_roles.session_activities` holds session kind => activities ([SessionActivity](../../Modules/Class/app/Enums/SessionActivity.php)). It replaces `takes_attendance` and `records_content`.

| Activity | Teaching | Non-instructional | Exam | Attendee roles |
|---|---|---|---|---|
| حضور و غیاب | ● | ● | ● | ● |
| مطالب و تکلیف (with files and shared lessons) | ● | ● | | ● (without shared lessons) |
| تصحیح تکلیف | ● | ● | | ● |
| آزمون‌ها (needs the `Exam` module) | ● | ● | ● | |
| چیدمان صندلی | | | ● | |
| گالری | ● | ● | ● | |
| یادآوری‌ها | ● | ● | ● | |
| میزبانی آنلاین | ● | ● | ● | |

- **The session's own teachers, invigilators and substitutes do everything in it**, whatever their class role grants. Whoever may edit the class keeps the access they had.
- **When** is unchanged from ADR 0070: staff at any time, attendee roles from a few minutes before the session until some days after. Cancelled sessions stay closed.
- Staff without «میزبانی آنلاین» enter the online room as participants, in the participants' time window.
- The question library opens for staff whose role grants «آزمون‌ها» in any kind of session, as well as for teachers.
- The form shows the activities as a matrix with a «همهٔ فعالیت‌ها» row. New staff roles start with everything except seating, and attendee roles with nothing. Switching «شرکت‌کننده است» resets the matrix. Staff can review each role’s activities in its edit dialog.
- Free sessions ([ADR 0216](0216-free-sessions.md)) belong to no class and aren't in the matrix.
- **Existing roles keep their access:** the migration gives staff roles every activity except seating, which only the exam's invigilators had, and attendee roles what their flags gave.

## Consequences
- An organization can have e.g. a «ناظر» who only takes attendance, or an exam supervisor with no part in teaching sessions. A change applies at once to every class and to past sessions.
- Exam sessions no longer accept content or homework grading through a class role. Neither session page offered them, but the row actions of the sessions list did.
- Being staff (a role that isn't an attendee role) still decides who sees the class roster, learner reports and shared lessons, and who can be chosen to teach.
- A new session activity needs a case in `SessionActivity`, a check through `SessionAccess::allows()`, and a migration if existing roles should have it.
