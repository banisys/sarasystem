# 0179 — Pin shortcuts in the admin sidebar

- **Date:** 2026-12-03
- **Status:** accepted

## Context

Users need quick access to selected destinations in the admin sidebar. Dashboard is the permanent top-level destination. Users, branches, system and access maps, and modules belong in «مدیریت سامانه».

## Options considered

- Store shortcuts as an account preference on the server for use across browsers.
- Store shortcuts in the browser, as with collapsed admin navigation groups and modal sizes.

## Decision

Store pinned Filament navigation keys in browser local storage under the signed-in account. The [sidebar hook](../../resources/views/filament/admin/sidebar-nav-pins.blade.php) builds shortcuts immediately below Dashboard from the currently available group links. Each shortcut uses the current branch's URL and preserves the active state and badge. The original link stays in its group.

In the sidebar, mouse hover or keyboard focus reveals the pin button. Touch users see it on each row. Users can remove a pin from the shortcut or its original group. Sidebar search applies to both links.

## Consequences

Preferences follow the account within the current browser. When permissions, the current branch, or enabled modules remove a destination from the menu, its shortcut disappears until the destination becomes available again.
