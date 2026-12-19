# 0241 — The page builder saves only on «ذخیره تغییرات»

- **Date:** 2026-12-19
- **Status:** accepted

## Context
The page builder «صفحه‌ساز» saved the page after every widget action, layout change and import ([ADR 0184](0184-tabbed-widget-settings.md), [ADR 0190](0190-import-site-widgets.md), [ADR 0240](0240-site-page-columns.md)). On a published page every step went live at once, half-finished work included. Editors asked to make several changes and store them together with one button.

## Options considered
- **Keep saving each action** — one step per change, but no way to prepare several changes before they go live, and no way to drop a mistake.
- **Stage changes in the form and save with one button** — changes can be reviewed and abandoned; editors must remember to save, so leaving with unsaved changes needs a warning.

## Decision
Staged changes. Widget dialogs («تأیید»), insert, reorder, move, delete, the visibility toggle, the sidebar switches and «درون‌ریزی ویجت‌ها» change only the form. «ذخیره تغییرات» at the bottom of the page (or Ctrl/⌘+S) stores them in one save, with the existing version check. The page turns on Filament's unsaved-changes alert, so leaving with unsaved changes asks first ([PageBuilder](../../Modules/Site/app/Filament/Resources/SitePages/Pages/PageBuilder.php)).

## Consequences
- A stale builder no longer fails on the action that conflicts, but on «ذخیره تغییرات».
- Import still copies hero banner images for the destination when it runs. If the editor leaves without saving, those copies stay unused on the private disk.
- Saving validates every widget in the form, so a widget whose stored data misses a required field blocks the save until it is fixed in its dialog.
- Supersedes the "persists immediately" parts of ADR 0184, 0190 and 0240.
