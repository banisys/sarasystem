# 0209 — Employee detail links in the employee list

- **Date:** 2026-12-08
- **Status:** accepted

## Context

Staff should be able to open an employee’s information, contracts or documents directly from their row.

## Options considered

- **Open each section in a separate view of the employee page.** Reuses its content, actions and permissions.
- **Open related records in a list modal.** Keeps the list in place and requires a separate host for the relation manager and actions.

## Decision

Open «اطلاعات» in a read-only modal using the employee resource’s information layout. Build the other links from the resource’s registered relation managers, using each manager’s title and visibility check. These links open [dedicated pages](0210-employee-related-pages.md).

## Consequences

The list and detail page use the same registration for optional modules. A relation contributed by an enabled module appears as a row action when the user can view the employee and that relation.
