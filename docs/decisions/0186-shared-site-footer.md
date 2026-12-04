# 0186 — Shared public-site footer

- **Date** 2026-12-04
- **Status** superseded by [ADR 0192](0192-branch-site-footers.md)

## Context

The public layout previously built its footer from the branch being visited. The organization needs one footer that an administrator can edit for all branches.

## Options considered

- Store settings on the primary branch. This would tie the footer to a branch that can change.
- Store one configuration in the Site module. The organization can edit it from every admin branch URL and the settings follow the installation.

## Decision

- [SiteFooterSettings](../../Modules/Site/app/Models/SiteFooterSettings.php) stores one JSON configuration in `site_footer_settings`. Its defaults let existing installations render the shared footer before the first save.
- Super admins edit the settings under «وب‌سایت → پاورقی سایت» in the [tenant-independent Filament page](../../Modules/Site/app/Filament/Pages/EditSiteFooter.php). Saving publishes the settings across the public layout and user panel ([ADR 0189](0189-user-panel-site-header-footer.md)). Editors can configure visibility, colors, the desktop column count, width, vertical spacing, alignment, the top line, the active branch directory and the closing text. Ordered sections contain a title, optional text and ordered links.
- The Site module supplies the configuration through [PublicSite::footerUsing()](../../app/PublicSite/PublicSite.php). Public pages get the same configuration in `site.footer`. The branch directory uses active branches in a stable order and applies the public visibility filter. The [Vue footer](../../resources/js/Components/Public/SiteFooter.vue) stacks sections on phones and can show two columns on tablets.

## Consequences

- The public site and light panel use the published footer colors. The dark panel uses its navigation colors.
- Switching the primary branch keeps the saved footer settings. Branch links follow their current public URLs.
- Disabling Site removes the editor and restores the core footer with the installation name and active branch directory. Re-enabling Site restores the saved configuration.
