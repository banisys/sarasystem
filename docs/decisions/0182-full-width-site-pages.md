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
- Every widget has separate «فاصله از راست» and «فاصله از چپ» settings in pixels. They refer to the physical edges of the page, including in RTL. The builder stores the values as `padding_right` and `padding_left` in the existing widget data. Zero is the default for new and existing widgets.
- [Widget::block()](../../Modules/Site/app/Widgets/Widget.php) adds the controls to all registered widget types. New widgets inherit them automatically. [Site::Page](../../Modules/Site/resources/js/Pages/Page.vue) applies the padding once around the widget and its optional title. Individual widget components handle spacing within their own content.

## Consequences

- Each side is capped at 25% of the available width when rendered, so a large desktop value leaves room for the widget on narrow screens.
- Existing pages can use the settings as soon as the builder is opened. No data migration is needed.
