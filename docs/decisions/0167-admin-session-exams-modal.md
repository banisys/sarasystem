# 0167 — Session exams in an admin modal

- **Date:** 2026-11-28
- **Status:** accepted

## Context

Staff need to use the session exam tools without leaving the teaching session’s admin page.

## Options considered

- Embed the existing authorized exam context in a modal and keep its navigation inside the frame.
- Rebuild exam list, creation, and grading screens in Filament, with a second frontend to maintain.

## Decision

Embed the same-origin Exam context in a Filament modal. Its list and review pages use a compact layout when framed, apply the admin palette and theme, and retain the overlay target for forms and menus. The existing context routes own all access, branch selection, and form submissions.

## Consequences

The modal is available through the existing optional Exam integration. The user-panel context still works as a standalone page. Opening the context from the modal follows the same branch-selection rules as opening it directly.
