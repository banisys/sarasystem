# 0185 — Reusable FAQ widget

- **Date:** 2026-12-04
- **Status:** accepted

## Context

Site editors need the single-column accordion from the legacy homepage's parent FAQ for pages with different topics.

## Options considered

- Paste an accordion into the HTML widget. Editors would have to maintain its markup and interaction.
- Register a dedicated widget with ordered question and answer pairs in the existing page content.

## Decision

- The «پرسش‌های متداول» widget has an editable heading and a reorderable list of questions and plain-text answers. It inherits the shared visibility, spacing and save behavior.
- The public renderer uses grouped native disclosure controls. Answers start closed, and opening another question closes the previous one in that widget.

## Consequences

- The same widget can serve multiple topics on one page. Each instance has its own questions and disclosure state.
