# 0191 — Tenant-independent menu management

- **Date:** 2026-12-04
- **Status:** accepted

## Context

Editors use one menu in several branch headers. They need to find and manage menus from any branch they can access in the admin panel.

## Options considered

- Make menus installation-wide records. This would require migrating ownership and defining who can edit a shared menu.
- Keep menu ownership and list menus across authorized branches. Existing permissions and page links continue to use the menu’s owner.

## Decision

- [MenuResource](../../Modules/Site/app/Filament/Resources/SiteMenus/MenuResource.php) marks the list and the item editor as «مستقل از شعبه» under [ADR 0033](0033-tenant-independent-panel-pages.md). Their URLs continue to use Filament’s branch prefix.
- Users see menus from branches in which they have panel access and `ViewAny:Menu`. Opening a menu or changing it also requires the corresponding permission in its owning branch. Super admins can manage all menus.
- The list shows the owner of each menu. At creation, an editor chooses a branch that grants `Create:Menu`. If only one qualifies, the form selects it. Item changes and the page-link picker use the menu’s owning branch.

## Consequences

- Switching branches keeps the same accessible menu catalog. Existing menu and item identifiers, ownership, and tenant header assignments carry forward.
