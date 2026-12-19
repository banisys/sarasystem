# 0181 — Hero Banner widget and widget picker

- **Date:** 2026-12-03
- **Status:** accepted

## Context

Site editors need to choose a widget before configuring it, place it in the page's content, and build a banner like the LMS homepage's text and image slider.

## Options considered

- Keep the Builder dropdown or open a dedicated picker dialog. The dialog gives widget types room for labels and icons, and the Builder can still manage configuration, insertion and reordering.
- Store banner images on the public disk or serve them through the page. Serving the images through the page lets the site check publication, widget visibility and page ownership of the file.

## Decision

- [WidgetBuilder](../../Modules/Site/app/Filament/Forms/WidgetBuilder.php) opens «افزودن ویجت» with a grid of available widget types. Selecting one opens its configuration. The same picker works at the end of the list and at its insert-between controls. Adding a widget or dragging it to another position saves the change immediately. See [ADR 0184](0184-tabbed-widget-settings.md).
- [Hero Banner](../../Modules/Site/app/Widgets/HeroBannerWidget.php) stores its text, left/right placement, optional call-to-action links and ordered slides in the existing widget JSON. Each slide has an uploaded image, optional alternative text and optional link. The [public component](../../Modules/Site/resources/js/Widgets/HeroBanner.vue) stacks text above the image on mobile. When the banner is first, the page title stays in the heading outline and browser title, and the banner is the first visible content.
- Uploads live on private storage under `site/hero-banners/{page}`. The [image route](../../Modules/Site/app/Http/Controllers/PageImageController.php), now shared by all widgets with images ([ADR 0243](0243-content-widgets.md)), serves a file only when a visible widget on the published owning page refers to it and the tenant is active. The editor uses Filament's signed previews.

## Consequences

- Uploading a file or removing a slide can leave an unreferenced file in private storage. The public route checks the current widget data before serving it.
- Large banners should use compressed images. The editor accepts common raster image formats up to 12 MiB per slide.
