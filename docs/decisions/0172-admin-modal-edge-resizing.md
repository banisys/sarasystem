# 0172 — Resize windowed admin dialogs from their edges

- **Date:** 2026-11-30
- **Status:** accepted

## Context
Staff need to resize windowed dialogs from every edge in RTL. The dialog opens above the viewport midpoint and keeps its center while there is room to resize symmetrically.

## Options considered
- **Native CSS resize** provides a browser-defined corner handle, whose placement and interaction vary with writing direction and browser.
- **Pointer handling on the existing modal window** provides separate horizontal and vertical edges and lets the admin theme hold the center steady as the size changes.

## Decision
The [Filament view override](../../resources/views/vendor/filament/components/modal/index.blade.php) attaches an Alpine controller to regular admin dialogs. The left and right edges change width, the top and bottom change height, and the corners change both. The window grows symmetrically until it reaches the top margin. From that point the bottom handle continues to follow the pointer down, up to the viewport's bottom margin. The theme uses responsive bottom padding to position the shared resizing center above the viewport midpoint, with a smaller offset on shorter screens. Dialog content scrolls within the window when needed, including dialogs with sticky headers or footers.

At a 900-pixel viewport height, the windowed center is 73 pixels above the viewport midpoint.

## Consequences
- Size belongs to the current opening and survives a reload in the same tab ([ADR 0175](0175-admin-modal-url-state.md)). The fullscreen toggle can restore that size until the dialog closes, and the existing fullscreen preference continues to apply across dialogs.
- Confirmation dialogs, slide-overs and dialogs configured to cover the screen use their existing layouts.
