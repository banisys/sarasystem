# 0189 — Homepage header and footer in the user panel

- **Date:** 2026-12-04
- **Status:** accepted

## Context

The user panel needs the same public navigation, branding and footer as the site root. Signed-in users can choose a branch for their work inside the panel.

## Options considered

- Resolve the public header for the active panel branch. Branding and navigation would change when the user switches branch.
- Reuse the site root’s header and footer. The panel can render the same public navigation from any working branch.

## Decision

[AppLayout.vue](../../resources/js/Layouts/AppLayout.vue) and [PublicLayout.vue](../../resources/js/Layouts/PublicLayout.vue) use the same [SiteHeader](../../resources/js/Components/Public/SiteHeader.vue) and [SiteFooter](../../resources/js/Components/Public/SiteFooter.vue) components. Panel requests get the public layout props for the primary branch through [HandleInertiaRequests](../../app/Http/Middleware/HandleInertiaRequests.php).

## Consequences

- Updates to the primary branch’s homepage branding, navigation and footer reach the panel. Public branch pages use their own footers ([ADR 0192](0192-branch-site-footers.md)).
- The panel’s sidebar and mobile drawer continue to follow the user’s selected branch. The panel theme is scoped to its content and controls.
- Embedded exam views use the compact panel layout. With Site disabled, the panel uses the public site’s core branding and footer defaults.
