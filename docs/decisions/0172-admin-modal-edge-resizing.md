# 0172 — Resize windowed admin dialogs from their edges

- **Date:** 2026-11-30
- **Status:** accepted

## Context
Staff need to resize windowed dialogs from every edge in RTL. The dialog opens slightly above the viewport midpoint and keeps that position during and after resizing.

## Options considered
- **Native CSS resize** provides a browser-defined corner handle, whose placement and interaction vary with writing direction and browser.
- **Pointer handling on the existing modal window** provides separate horizontal and vertical edges and lets the admin theme hold the center steady as the size changes.

## Decision
The [Filament view override](../../resources/views/vendor/filament/components/modal/index.blade.php) attaches an Alpine controller to regular admin dialogs. The left and right edges change width, the top and bottom change height, and the corners change both. Each drag moves the opposite edge by the same distance in reverse. The theme uses responsive bottom padding to position the shared resizing center a little above the viewport midpoint and keep the window within view. Dialog content scrolls within the window when needed, including dialogs with sticky headers or footers.

## Consequences
- Size belongs to the current opening. The fullscreen toggle can restore that size until the dialog closes, and the existing fullscreen preference continues to apply across dialogs.
- Confirmation dialogs, slide-overs and dialogs configured to cover the screen use their existing layouts.
