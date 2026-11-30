# 0172 — Resize windowed admin dialogs from their edges

- **Date:** 2026-11-30
- **Status:** accepted

## Context
Staff need more control over a windowed dialog's size while working in the admin panel. The right and bottom edges must work in RTL, with the dialog centered in the viewport during and after resizing.

## Options considered
- **Native CSS resize** provides a browser-defined corner handle, whose placement and interaction vary with writing direction and browser.
- **Pointer handling on the existing modal window** provides separate horizontal and vertical edges and lets the admin theme hold the center steady as the size changes.

## Decision
The [Filament view override](../../resources/views/vendor/filament/components/modal/index.blade.php) attaches an Alpine controller to regular admin dialogs. The right edge changes width and the bottom edge changes height. The corner changes both. Each drag moves the opposite edge by the same distance in reverse because the theme centers the window and the controller applies twice the pointer movement to its size. The theme limits the resized window to the viewport. Dialog content scrolls within the window when needed, including dialogs with sticky headers or footers.

## Consequences
- Size belongs to the current opening. The fullscreen toggle can restore that size until the dialog closes, and the existing fullscreen preference continues to apply across dialogs.
- Confirmation dialogs, slide-overs and dialogs configured to cover the screen use their existing layouts.
