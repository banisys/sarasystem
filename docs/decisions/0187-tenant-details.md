# 0187 — Branch profile details in the tenant editor

- **Date:** 2026-12-04
- **Status:** accepted

## Context

Each branch needs its own logo, address, phone number, and social profiles. The tenant list previously opened the edit form in a modal.

## Options considered

- Keep the edit modal and add tabs inside it. This retains the existing interaction, with limited space for the image and editable link list.
- Give the edit form a dedicated resource page. This gives each record a direct URL and space for a tabbed form.
- Put branch details in the Site module. This would make the editor and data depend on Site being enabled.

## Decision

Use a dedicated edit page on [TenantResource](../../app/Filament/Resources/Tenants/TenantResource.php) with tabs for identity, appearance, logos, contact details, and social links. The list exposes editing as a link so saved modal references cannot reopen the former form. The [dedicated create page](0194-standalone-tenant-creation.md) shares these tabs. Tenant administration remains installation-wide and limited to super admins.

Store the optional display name, address, and phone number on the tenant record. The social links tab offers preset network fields and stores filled HTTP(S) URLs with their network keys and labels in the existing JSON list ([ADR 0200](0200-branch-social-network-presets.md)). The dedicated logos tab stores up to six raster logos on the private disk ([ADR 0199](0199-branch-logo-slots.md)). Filament previews them with temporary URLs.

## Consequences

Existing branches can leave all new fields empty. The fields are available even when Site is disabled. The public header uses the display name and logo ([ADR 0188](0188-public-branch-branding.md)).
