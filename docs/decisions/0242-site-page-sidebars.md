# 0242 — A main column with optional right and left sidebars

- **Date:** 2026-12-19
- **Status:** accepted

## Context
[ADR 0240](0240-site-page-columns.md) gave a page one, two or three equal columns. Editors want a page layout instead: a main content column with a narrower sidebar on either side. Every column should stay editable in the builder, and a sidebar should be switched on or off without losing its widgets. On the site a switched-off sidebar must leave no empty space.

## Options considered
- **Keep a column count** and label its columns — the column count can't say which side a single sidebar is on, and narrowing moved widgets around.
- **Three fixed columns with a switch on each sidebar** — the layout says what each column is for, and switching a sidebar off keeps its widgets.

## Decision
- `site_pages.content` is the main column. `right_sidebar_content` and `left_sidebar_content` hold the sidebars' widgets, and `has_right_sidebar` / `has_left_sidebar` (default off) say whether the site shows them. The migration replaced `column_count`: a two-column page has its second column as the left sidebar, and a three-column page also has its third column as the right sidebar. `Page::COLUMN_ATTRIBUTES` lists the columns in page order, and `Page::SIDEBAR_TOGGLES` maps each sidebar to its switch ([Page](../../Modules/Site/app/Models/Page.php)).
- The builder is full width and always shows the three columns: «سایدبار راست», «محتوای اصلی» and «سایدبار چپ». From `lg`, the main column spans two of four grid columns and each sidebar spans one. Each sidebar has a switch in its header. A switched-off sidebar is dimmed, still editable, and labelled as hidden on the site ([PageBuilder](../../Modules/Site/app/Filament/Resources/SitePages/Pages/PageBuilder.php)).
- `Widgets::render()` returns `{main, rightSidebar, leftSidebar}`, with `null` for a switched-off sidebar. From `lg`, the public page (`Site::Page`) places them in a flex row. Each sidebar takes a quarter of the width and the main column fills the rest, so one sidebar gives 25/75 and none gives the full width. Below `lg` they stack, with the main column first.
- «درون‌ریزی ویجت‌ها» copies what the source page shows: its main column and its switched-on sidebars. Each column goes into the same destination column, and a destination sidebar that receives widgets is switched on.
- Widgets stay CSS containers (ADR 0240), so they lay out by their column's width.

## Consequences
- Switching a sidebar off hides its widgets on the site but keeps them. The hero banner image route serves only images of shown columns.
- A page with only a main column shows the full width, as before. Only a page without sidebars hides its title for a leading hero banner.
- Supersedes ADR 0240's layout options («یک/دو/سه ستونه») and its column-narrowing rule.
