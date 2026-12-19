# 0240 — One, two or three columns on a site page

- **Date:** 2026-12-19
- **Status:** superseded by [0242](0242-site-page-sidebars.md)

## Context
Every site page was one column of widgets ([ADR 0011](0011-site-widgets.md)). Editors want to build pages with two or three columns side by side. One column stays the default.

## Options considered
- **Layout per page** (1/2/3 columns, each with its own widget list) vs **a "columns" widget** that nests widgets inside a row. The nested widget is more flexible (a full-width banner above two columns), but it makes the builder a tree and every widget form recursive. The user asked for page-level columns.
- **Storage:** a `column` field on every widget in one list vs **one widget list per column**. One list per column maps directly to one Filament Builder per column and keeps each column's order on its own. `content` stays the first column, so existing pages, imports and tests keep working.
- **Narrowing a layout:** drop the extra columns' widgets, refuse while they have widgets, or **move them to the end of the last remaining column**. Moving loses nothing and needs no extra step.

## Decision
- `site_pages.column_count` (1–3, default 1) and the jsonb columns `second_column_content` and `third_column_content` (default `[]`). `content` is the first column. `Page::COLUMN_ATTRIBUTES`, `columnWidgets()` and `allWidgets()` give a page's columns ([Page](../../Modules/Site/app/Models/Page.php)).
- The page builder has a «چیدمان صفحه» section with «یک ستونه / دو ستونه / سه ستونه». Choosing one changes the form; «ذخیره تغییرات» stores it ([ADR 0241](0241-page-builder-explicit-save.md)). Under «ویجت‌های صفحه» each column is a framed «ستون اول / دوم / سوم» with its own widget list; with one column there is no frame. Narrowing moves the widgets of removed columns to the end of the last remaining column in the form at once; hidden columns stay empty, and `Page::fitColumns()` applies the same rule on load and save ([PageBuilder](../../Modules/Site/app/Filament/Resources/SitePages/Pages/PageBuilder.php)).
- «درون‌ریزی ویجت‌ها» appends each source column to the same destination column, or to the destination's last column when it has fewer.
- `Widgets::render()` returns the columns; the public page (`Site::Page`, prop `columns`) puts them side by side from the `md` breakpoint with a gap and stacks them on phones.
- Every widget is a CSS `@container`. Widgets with an inner grid (feature cards, hero banner) lay out by container width rather than screen width, so they also fit in a narrow column. The single-column look is unchanged.

## Consequences
- A widget's spacing percentages are relative to its column, which in a multi-column page is narrower than the page.
- New widgets with an inner multi-column layout should use container query variants (`@md:`, `@3xl:`) and not screen breakpoints.
- A full-width row above or below the columns is not possible; that would need a nested "columns" widget.
- The stale-builder check covers the layout and all three columns.
