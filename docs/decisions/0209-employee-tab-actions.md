# 0209 — Employee tab links in the employee list

- **Date:** 2026-12-08
- **Status:** accepted

## Context

Staff should be able to open an employee’s information, contracts or documents directly from their row.

## Options considered

- **Link to the existing detail tabs.** Reuses each tab’s content, actions and permissions.
- **Open the tab content in a list modal.** Keeps the list in place and requires a separate host for the tab’s relation manager and actions.

## Decision

Use the row’s existing view action for «اطلاعات». Build the other links from the resource’s registered relation managers, using the destination tab’s title, key and visibility check.

## Consequences

The list and detail page use the same registration for optional modules. A tab contributed by an enabled module also appears as a row action when the user can view the employee and the tab.
