# 0176 — Remember windowed admin modal dimensions

- **Date:** 2026-12-02
- **Status:** accepted

## Context

Staff want a windowed dialog to keep the width and height they set by dragging its edges. The dimensions previously belonged to a single opening and could be recovered only with its saved URL state.

## Options considered

- **Keep dimensions in session storage** — retains the current opening on reload and loses the preference when the tab's session ends.
- **Keep dimensions in local storage** — retains the size for future openings of the same modal in this browser.

## Decision

The [resize controller](../../resources/views/filament/admin/modal-size-preference.blade.php) saves the width and height when a drag ends. It reads them from local storage when the dialog opens. The [preference key](../../resources/views/filament/admin/modal-url-state.blade.php) includes the account, page path, and modal identity. An action modal uses the same dimensions for every row of that action on the page.

The browser can recover dimensions previously saved with the current opening. Fullscreen remains a display mode and uses the saved dimensions when the dialog returns to windowed mode.

## Consequences

- Reopening the dialog on the same page in the same browser loads the account's last size.
- The viewport still limits the visible dimensions on smaller screens.
- Opening and restoring the active dialog continues to use the URL and tab session described in [ADR 0175](0175-admin-modal-url-state.md).
