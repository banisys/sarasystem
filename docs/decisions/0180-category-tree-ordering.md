# 0180 — Ordering categories in the admin tree

- **Date:** 2026-12-03
- **Status:** accepted

## Context

The course and question category editors share a tree view. Staff need the same search alignment and ordering controls as the site menu editor. The course catalog already stores category positions. Question categories have been sorted alphabetically.

## Options considered

- Keep the parent picker and numeric sort values as the only controls. This preserves current ordering but requires opening a dialog for every move.
- Add drag-and-drop to the shared tree and use the edit dialog to set a category's position among its siblings. This gives both category editors the same interactions as the site menu.

## Decision

- The search field aligns with the cards. Editors can drag a category within its sibling list or into another branch. Filtered results keep matching categories in context and allow editing the position with the full sibling list. Clear search to drag.
- «ترتیب نمایش» in the edit dialog starts at 1 for the first sibling. Values beyond the list place the category last. New categories append to their sibling list. The parent picker also remains available.
- Both controls use the stored category position. Add the position column to Exam with a default of zero. Existing Exam categories keep their alphabetical order until reordered, and existing Course positions continue to sort as before.
- Use the existing tree lock for ordering and parent writes. Course locks its installation-wide tree, and Exam locks the current tenant's tree. A drag requires permission to update the category, a valid destination and a complete list of destination siblings.

## Consequences

Course and Exam can use their editors independently. A category's descendants move with it, so existing course and question assignments stay attached to their category. Rolling back the Exam position column discards custom Exam ordering.
