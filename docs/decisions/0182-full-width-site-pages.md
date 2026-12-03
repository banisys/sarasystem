# 0182 — Full-width site pages and widget spacing

- **Date:** 2026-12-04
- **Status:** accepted

## Context

Editors need to place full-width and inset widgets together on a page. A shared page gutter applies the same spacing to every widget.

## Options considered

- Define left and right spacing in each widget type's form and renderer. Each widget would have to implement and maintain the settings.
- Define spacing in the base widget form and apply it where the page renders each widget. This gives editors the same controls for every widget type and applies the spacing to the optional widget title as well.

## Decision

- All published pages made in the Site builder use the full content width of the public layout, including tenant home pages. The content container has zero margin and padding.
- [Widget::block()](../../Modules/Site/app/Widgets/Widget.php) adds the spacing setting to all registered widget types. New widgets inherit it automatically. [Site::Page](../../Modules/Site/resources/js/Pages/Page.vue) applies the padding around the widget and its optional title. Individual widget components handle spacing within their own content.

## Consequences

- [ADR 0183](0183-percentage-widget-spacing.md) defines the current percentage setting and how older pixel values are converted.
