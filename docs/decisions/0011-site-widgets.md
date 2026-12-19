# 0011 — Site widgets (page builder, step 2)

- **Date:** 2026-10-23
- **Status:** accepted

## Context
A site page's content (ADR 0010) is built from widgets placed in order. The first widget shows free HTML. More types will follow.

## Options considered
- **Storage:** a `site_page_widgets` table (one row per widget) vs a **`content` jsonb column** on `site_pages` holding `[{type, data}, ...]`. The column matches Filament's Builder field directly, keeps a page and its widgets saved together, and needs no joins to show a page. Querying inside widgets is rarely needed.
- **HTML safety:** show HTML as typed (any staff member with `Update:Page` could then run scripts on visitors and on staff browsing the same domain), restrict the widget to super admins, or **sanitize**. Sanitizing keeps the widget usable by branch editors.
- **Sanitizer:** `symfony/html-sanitizer` (already installed, a dependency of `filament/support`) vs HTMLPurifier (new package).

## Decision
- `site_pages.content` (jsonb, default `[]`), edited with a Filament **Builder** («افزودن ویجت»; reorder, delete) in the **page builder** «صفحه‌ساز», a separate page of each record: `/cpadmin/{tenant}/pages/{id}/builder` ([PageBuilder](../../Modules/Site/app/Filament/Resources/SitePages/Pages/PageBuilder.php)). It is reached only from the «صفحه‌ساز» row action in the page list; the page's settings form has neither the widgets nor a link to them (the user's choice).
- **Builder behaviour:** The «ویجت‌های صفحه» section lists the widget headers, each with a title, type, visibility and actions. «افزودن ویجت» opens a type picker at the end of the list or between items ([ADR 0181](0181-hero-banner-widget.md)). Each widget opens for editing in a tabbed dialog. Dialogs and list actions change the form only; «ذخیره تغییرات» stores all changes together ([ADR 0241](0241-page-builder-explicit-save.md), which replaced the immediate saves of [ADR 0184](0184-tabbed-widget-settings.md)). The empty `site::filament.widget-preview` enables Filament's modal editing while keeping the list compact.
- **Columns:** a page has a main column (`content`) and a right and a left sidebar that can be switched on or off, each with its own widget list ([ADR 0242](0242-site-page-sidebars.md), replacing the equal columns of [ADR 0240](0240-site-page-columns.md)).
- **Importing widgets:** «درون‌ریزی ویجت‌ها» takes the URL of another page on the same installation and appends copies of its widgets in order, including hidden ones ([ADR 0190](0190-import-site-widgets.md)).
- **Common fields of every widget** (`Widget::block()`): `title` (required), `show_title` (show it as a heading above the widget on the site, default off) and `is_visible` (default on). Hidden widgets are left out by `Widgets::render()`. Items saved before these fields existed count as visible, and the page builder fills them in on load (`Widgets::withDefaults()`: title = widget type, visible), because a Toggle reads a missing value as off.
- Widget types are classes extending [Widget](../../Modules/Site/app/Widgets/Widget.php). Each provides `type()`, `label()`, `schema()` for the admin form, `component()` for the Vue component in `Modules/Site/resources/js/Widgets`, and `props()` for data passed to that component. A stored type must keep its name. [Widgets::all()](../../Modules/Site/app/Widgets/Widgets.php) lists the available types, and `Widgets::render()` supplies the component, optional title, edge spacing, and props for each visible widget in order.
- All current and future widgets inherit one shared horizontal spacing setting and independent top and bottom settings from `Widget::block()`. The public page applies these percentages around the widget and its optional title. See [ADR 0183](0183-percentage-widget-spacing.md).
- **HTML widget** ([HtmlWidget](../../Modules/Site/app/Widgets/HtmlWidget.php), `Html.vue` with `v-html`): CodeEditor (HTML). Sanitized with symfony/html-sanitizer **on save and on every view**: safe elements plus `class`/`style`/`id`/`dir`; `<iframe>` with an https `src` only (maps, video embeds); links http(s)/mailto/tel; no scripts, event handlers or `javascript:` URLs.

- **Feature cards** ([FeatureCardsWidget](../../Modules/Site/app/Widgets/FeatureCardsWidget.php), [FeatureCards.vue](../../Modules/Site/resources/js/Widgets/FeatureCards.vue)): a centered heading above reorderable cards with plain text, an icon, a color and an optional link. The picker starts with three card slots matching the layout below the LMS hero. Cards stack on phones and form two or three columns as space permits.

- **FAQ** supports an editable heading and ordered question and answer pairs in a single-column accordion ([ADR 0185](0185-faq-widget.md)).
- **Text and image, link list, call to action and contact**, with shared image handling in `Widget` ([ADR 0243](0243-content-widgets.md)).

## Consequences
- Custom Builder item actions must re-render the builder like Filament's own ones (`callAfterStateUpdated()` + `partiallyRender()`): in the browser Filament sends back only the parts marked for re-rendering, while Livewire tests always render the whole page, so a missing call only shows in the browser.
- Adding a widget = one PHP class + one Vue component + a line in `Widgets::all()`.
- `symfony/html-sanitizer` is a direct requirement in `composer.json` (it was first only a Filament dependency).
- `style` attributes are allowed: editors can change the look of their HTML, not run code.
- Iframes may point at any https site; restrict to known hosts if needed.
