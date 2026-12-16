# 0227 — Choose the online platform when scheduling

- **Date:** 2026-12-16
- **Status:** accepted

## Context

A class can run teaching and non-instructional sessions on different platforms. The editor already selects the delivery mode when scheduling either one.

## Options considered

- Use the schedule form to update the class’s dated platform settings. Any change would also affect unrelated sessions on the same calendar.
- Assign an online room when saving each teaching schedule or non-instructional session. Different links and servers can coexist on the same calendar.

## Decision

Show «بستر کلاس آنلاین» beside the delivery settings in the teaching schedule and non-instructional session forms when the mode is «آنلاین». The editor can enter a meeting link or select a configured server. Adobe Connect still offers a shared class room or a meeting per session.

Schedules copy their room reference to generated sessions. Edits apply to untouched future sessions, following the schedule’s existing retention rules. Shared schedules apply the same platform settings to each class’s own room. Class-owned rooms with identical settings can be reused. A setting change links the affected sessions to another room, so earlier sessions retain their own meeting.

The individual teaching session editor offers the same selector, including when switching to «آنلاین». A platform change updates that session’s room reference and marks the session modified, so rebuilding its schedule preserves the assignment. Clearing the selection restores the dated class fallback where available.

## Consequences

The calendar forms replace the class-level room picker. Existing timelines stay available by date for online sessions without an explicit assignment, including exam sessions that rely on them. Rolling back removes the new assignments and their local room records. The remote platform retains any meetings it created.
