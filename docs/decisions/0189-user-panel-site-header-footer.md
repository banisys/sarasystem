# 0189 — Homepage header and footer in the user panel

- **Date:** 2026-12-04
- **Status:** accepted

## Context

The public site and user panel share the same header and footer components. Signed-in users expect the branding, navigation and footer to follow the branch they open in the panel.

## Options considered

- Resolve the public header and footer for the active panel branch. Branding, navigation and footer content follow that branch.
- Reuse the site root’s header and footer. The panel can render the same public navigation from any working branch.

## Decision

[AppLayout.vue](../../resources/js/Layouts/AppLayout.vue) and [PublicLayout.vue](../../resources/js/Layouts/PublicLayout.vue) use the same [SiteHeader](../../resources/js/Components/Public/SiteHeader.vue) and [SiteFooter](../../resources/js/Components/Public/SiteFooter.vue) components. [HandleInertiaRequests](../../app/Http/Middleware/HandleInertiaRequests.php) supplies the public layout for the resolved panel branch. The primary branch supplies the layout when the panel has no branch context.

## Consequences

- Updates to branch branding, navigation and footer reach that branch’s public pages and user panel ([ADR 0192](0192-branch-site-footers.md)).
- The panel’s sidebar and mobile drawer continue to follow the user’s selected branch. The shared header, menus and footer use the panel navigation palette in dark mode. The public site and light panel use the published site colors.
- Embedded exam views use the compact panel layout. With Site disabled, the panel uses the public site’s core branding and footer defaults.
