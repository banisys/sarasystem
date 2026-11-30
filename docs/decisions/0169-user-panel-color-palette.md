# 0169 — User-panel color palette

- **Date:** 2026-11-30
- **Status:** accepted

## Context

The user panel should use the color relationships of the [Signal dashboard](https://signal-devops.dashboardpack.com/dashboard) in light and dark mode. The panel serves multiple modules, so its shared controls and page surfaces need to switch together.

## Options considered

- Change the shared accent alone. This leaves the sidebar and content surfaces with their previous color relationships.
- Change the shared palette and give the navigation its own colors. This lets the navigation stay dark in both modes while cards, forms, and overlays follow the selected mode.

## Decision

Use the second option in [profile.css](../../resources/css/profile.css). Pair a dark green sidebar and mobile drawer with pale content surfaces in light mode and near-black content surfaces in dark mode. Use a deeper green with white labels for light-mode primary actions and a brighter green with dark labels in dark mode.

Use the reference dashboard's surface colors for the page, cards, overlays, muted fills and navigation in both modes. The mobile header uses a translucent page background.

## Consequences

Module pages inherit the palette through the existing panel tokens and Element Plus variables. Use those tokens for page-specific controls such as the calendar view selector and score-entry fields. The [embedded admin exam frame](0167-admin-session-exams-modal.md) has its own palette overrides.
