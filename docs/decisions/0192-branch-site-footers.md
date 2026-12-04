# 0192 — Branch site footers

- **Date:** 2026-12-04
- **Status:** accepted

## Context

Each branch needs to publish its own public footer and be able to use another branch’s footer as a starting point. Existing installations may already have published a shared footer under [ADR 0186](0186-shared-site-footer.md).

## Options considered

- Copy the shared footer into a row for every existing branch. This would duplicate the settings even for branches that only need the default.
- Keep the previous shared configuration as a default and store one configuration per branch when it publishes its own footer.

## Decision

- [SiteFooterSettings](../../Modules/Site/app/Models/SiteFooterSettings.php) stores a branch’s settings in `site_tenant_footer_settings`. Branches without a saved configuration use the previous shared configuration, or the built-in default on a fresh installation.
- In «وب‌سایت → پاورقی سایت», super admins edit the selected branch. «درون‌ریزی پاورقی» loads another active branch’s saved footer or effective default into the form. Saving publishes the edited copy for the selected branch.
- [PublicSite](../../app/PublicSite/PublicSite.php) passes the branch being visited to the optional footer provider. The user panel takes its public layout from the primary branch ([ADR 0189](0189-user-panel-site-header-footer.md)).

## Consequences

- Later changes to the import source leave the destination’s saved copy independent. The branch directory follows the visibility setting of the footer being displayed.
- Disabling Site falls back to the core footer. The additive migration leaves the old shared settings in place for existing installations and for rollback.
