# 0190 — Import site widgets by page URL

- **Date:** 2026-12-04
- **Status:** accepted

## Context

Editors want to reuse a page’s widgets by pasting its URL in the destination page builder.

## Options considered

- Replace the destination’s widgets with the source layout. This would require a destructive change to the destination.
- Append independent copies of the source widgets. Editors can keep their existing content and reorder or edit imported widgets afterward.

## Decision

- «درون‌ریزی ویجت‌ها» appends the saved widgets in source order and preserves their settings and visibility. Import adds the widgets to the form; «ذخیره تغییرات» stores them with the builder’s version check ([ADR 0241](0241-page-builder-explicit-save.md)).
- Accept a public page URL or a page edit or builder URL from this installation. Resolve the record locally. The editor needs access to the source tenant’s admin panel and `View:Page` or `Update:Page` there, and `Update:Page` in the destination. Those permissions also govern imports from unpublished sources.
- Copy Hero Banner images into the destination page’s private directory and rewrite their paths so they can be served independently. Failed imports discard any files copied during that attempt.

## Consequences

- Editors keep control over when a draft destination is published. Imports to published destinations appear immediately.
- The same source can be imported again to append another set of copies. Later edits to one page leave the other page’s widgets independent.
