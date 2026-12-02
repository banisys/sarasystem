# 0175 — Restore admin dialogs from the current URL

- **Date:** 2026-12-02
- **Status:** accepted

## Context

Reloading an admin page closed its active dialog. Staff need to return to the same action and record with the display mode they were using.

## Options considered

- **Put the complete action request in the URL** — makes the link portable and exposes action arguments and record context in URLs.
- **Put a reference and display mode in the URL** — supports reload in the same tab and keeps the action context in browser session storage.

## Decision

The [shared Filament modal view](../../resources/views/vendor/filament/components/modal/index.blade.php) tracks which dialog is open. The [admin URL handler](../../resources/views/filament/admin/modal-url-state.blade.php) replaces the current history entry with an `admin-modal` parameter while the dialog is open and removes it when the last dialog closes. Other query parameters and the page fragment are preserved.

The parameter carries an opaque reference and the windowed or fullscreen mode. The action stack and record context are stored in the tab's session storage under the signed-in account and page path. Filament mounts each restored action with its URL context flag and runs the normal record and permission checks. Action confirmation still requires the user to submit the modal. Window dimensions are a browser preference ([ADR 0176](0176-remember-admin-modal-dimensions.md)).

## Consequences

- Reload restores the dialog in the same tab. The URL depends on the tab's stored state.
- Forms load their current server values. Unsaved input and uploads are discarded on reload.
- Filament's Blade override must retain the visibility hook on upgrades. `ModalDefaultsTest` checks the upstream view hash.
