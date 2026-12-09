# 0210 — Dedicated pages for employee contracts and documents

- **Date:** 2026-12-08
- **Status:** accepted

## Context

The employee list has separate actions for contracts and documents. Each action needs its own page URL.

## Options considered

- **Select a relation using the employee information page’s query string.** Reuses the page but couples related records to the information URL and the order of registered managers.
- **Use a named relationship in a dedicated employee subpage.** Gives each relation a stable path and keeps the existing relation manager and its permissions.

## Decision

Use `/employees/{record}/contracts` and `/employees/{record}/documents`. Resolve the relationship through the employee resource’s registered managers. The page checks access to both the employee and the requested relation.

The documents and contracts pages use the shared admin heading template, with the employee name in parentheses, matching the class calendar. Their tables render in the first page response, matching standalone lists such as school enrollments.

## Consequences

The information page at `/employees/{record}` still serves links from the staff pyramid. It displays employee information regardless of a legacy `relation` query parameter. A disabled module leaves its related page unavailable.
