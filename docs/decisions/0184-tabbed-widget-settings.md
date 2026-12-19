# 0184 — Tabbed widget settings and immediate saves

- **Date:** 2026-12-04
- **Status:** accepted; immediate saves superseded by [0241](0241-page-builder-explicit-save.md)

## Context

Site editors configure widgets in dialogs. A widget can have text, media, visibility, and spacing settings, and editors expect the dialog's save button to apply those changes.

## Options considered

- Keep all fields in one scrolling form and stage changes until the page is saved. This gives editors a batch of changes to review, with a second save step.
- Group fields in tabs and persist each completed widget action. This gives each dialog a single save step and lets list actions take effect when completed.

## Decision

- The shared widget form groups fields into «محتوا», «نمایش» and «فاصله‌ها». A widget can supply extra tabs for groups that have their own purpose. Hero Banner uses «اسلایدر» for its images, placement and playback.
- Saving a widget in the dialog persists the page's widgets immediately. Insertion, reordering and visibility changes persist as soon as the action completes. Deleting a widget requires confirmation.
- [PageBuilder](../../Modules/Site/app/Filament/Resources/SitePages/Pages/PageBuilder.php) uses the normal Filament validation and record update path. It checks the widget content version while holding a row lock. If another editor has changed the content, the stale editor must reload the builder before saving.

## Consequences

- The public page reflects each saved widget change when the page is published. Draft pages still require publishing from the page settings.
- Widget fields keep their existing storage keys when moved between tabs.
