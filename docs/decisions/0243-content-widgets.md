# 0243 — Text and image, link list, call to action and contact widgets

- **Date:** 2026-12-19
- **Status:** accepted

## Context
Page editors had HTML, Hero Banner, feature cards and FAQ ([ADR 0011](0011-site-widgets.md)). Common pages such as «درباره ما» or «تماس با ما» needed hand-written HTML. The sidebars of [ADR 0242](0242-site-page-sidebars.md) need small widgets that fit a narrow column.

## Options considered
- **Images:** keep image handling inside the Hero Banner, or **move it to `Widget`** so any widget can upload, serve and copy images. Moving it lets the image route and import work for every widget without knowing each type.
- **Contact details:** typed into the widget only, or **typed, with the branch's address and phone as the fallback**. The fallback keeps a contact page current when the branch details change.

## Decision
- Four widgets, each a class in [Widgets](../../Modules/Site/app/Widgets) and a Vue component in `resources/js/Widgets`:
  - **«متن و تصویر»** (`text-image`, `TextImage.vue`): optional heading, required plain text, an optional button (label and link required together). An «تصویر» tab holds an optional uploaded image, alt text and the image side. Text and image sit side by side from container width `@2xl` and stack below it.
  - **«فهرست لینک‌ها»** (`link-list`, `LinkList.vue`): optional heading and at least one link with label, link and icon. It is a vertical list made for sidebars.
  - **«دعوت به اقدام»** (`call-to-action`, `CallToAction.vue`): heading, description, background color (site color, teal, amber, slate) and one or two buttons in a rounded band. The buttons sit beside the text in a wide column.
  - **«راه‌های تماس»** (`contact`, `Contact.vue`): heading, address, phone, email, office hours and an https map embed URL. An empty address or phone shows the branch's (`tenants.address`, `tenants.phone`). The phone becomes a `tel:` link with Latin digits. An invalid email or a non-https map URL is dropped.
- `Widget` now owns widget images: `imageUpload()` (private `local` disk, page directory, tamper check), `imageUrl()`, `imageDirectory()`/`imageName()`, and the per-widget hooks `imagePaths()` and `mapImagePaths()`. The directory stays `site/hero-banners/{page}`, because stored paths depend on it. [PageImageController](../../Modules/Site/app/Http/Controllers/PageImageController.php) (`site.page-image`, `/_site-media/{page}/images/{file}`) serves an image only when a visible widget in a shown column refers to it. «درون‌ریزی ویجت‌ها» copies the images of every widget type through `mapImagePaths()`.
- `PanelIcon` gained `phone`, `envelope` and `link`. Widgets that offer icons share `Widget::ICON_OPTIONS`.

## Consequences
- A new widget with images implements `imagePaths()` and `mapImagePaths()`; the route and import need no change.
- The hero banner image URL changed from `/hero/` to `/images/`. Pages build the URL on each view, so nothing stored changes.
- The map is a third-party iframe chosen by the editor. Only https URLs are shown, and the site sends no Content-Security-Policy frame restrictions.
