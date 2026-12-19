# 0169 — User-panel color palette

- **Date:** 2026-11-30
- **Status:** accepted

## Context

The user panel should use the color relationships of the [Signal dashboard](https://signal-devops.dashboardpack.com/dashboard) in light and dark mode. The panel serves multiple modules, so its shared controls and page surfaces need to switch together.

## Options considered

- Change the shared accent alone. This leaves the sidebar and content surfaces with their previous color relationships.
- Change the shared palette and give the navigation its own colors within each mode.

## Decision

Use the second option in [profile.css](../../resources/css/profile.css). The sidebar and mobile drawer use the light card surface in light mode and a dark green surface in dark mode. Use a deeper green with white labels for light-mode primary actions and a brighter green with dark labels in dark mode.

Use the reference dashboard's surface colors for the page, cards, overlays and muted fills in both modes, and for the navigation in dark mode. The mobile panel toolbar uses a translucent page background. In dark mode, the shared site header, its menus and the footer use the same navigation palette as the sidebar.

Use the [Signal user form](https://signal-devops.dashboardpack.com/users/new) as the reference for shared form controls. Fields show the form surface in light mode and a translucent green-gray fill in dark mode. Labels use the panel's foreground, and focus and validation use green and red rings respectively.

### Lively surfaces (2026-12-19)

The panel is used mostly by students, so flat near-white surfaces were too plain. Outside the embedded admin exam frame, shared components now carry colour from the active palette (the branch's palette or the default green) and a second hue rotated 80° from it: a soft glow behind the page, a plain page header with a gradient icon (a tinted header background was tried and dropped as too much), soft coloured card shadows with a hover lift on card links, a tinted account box and table header, a gradient for the active menu item, and a fixed set of six icon colours that repeat down the menu. Text keeps the plain ink colours, so contrast does not depend on the palette. Browsers without relative colour syntax use the palette's lighter shade as the second hue.

## Consequences

Module pages inherit the palette through the existing panel tokens and Element Plus variables. Use those tokens for page-specific controls such as the calendar view selector and score-entry fields. The [embedded admin exam frame](0167-admin-session-exams-modal.md) has its own palette overrides.
