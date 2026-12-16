# 0211 — Actions in dedicated relation page headers

- **Date:** 2026-12-08
- **Status:** accepted

## Context

The dedicated employee contracts page needs «قرارداد جدید» next to its title. The same relation manager also serves the learner’s contracts tab.

## Options considered

- **Move the existing table button with CSS.** Keeps the action in the table component and ties the layout to the distance between the table and title.
- **Let the relation manager supply a page action.** Uses the standard Filament page header and keeps the contract form and permissions in the Contract module.

## Decision

A relation manager may implement `ProvidesRelationPageActions` to supply actions for a dedicated relation page. The host sets `usesPageHeaderActions` on the embedded manager so it can omit the corresponding table action. Contract uses this for draft creation, Document for uploads, Student for adding guardians, and Class for adding class members. Each refreshes the embedded table after saving.

## Consequences

The Employee and Student modules use the core interface on their dedicated contracts and documents pages ([ADR 0213](0213-learner-row-actions.md)).
