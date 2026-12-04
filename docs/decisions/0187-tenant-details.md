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

Use a dedicated edit page on [TenantResource](../../app/Filament/Resources/Tenants/TenantResource.php) with tabs for identity, appearance, contact details, and social links. The list exposes editing as a link so saved modal references cannot reopen the former form. The create modal shares these tabs. Tenant administration remains installation-wide and limited to super admins.

Store the optional display name, address, and phone number on the tenant record, with an ordered JSON list of social link labels and HTTP(S) URLs. The list supports any network without a schema change. Store a single raster logo on the private disk. Filament previews it with a temporary URL.

## Consequences

Existing branches can leave all new fields empty. The fields are available even when Site is disabled. The public header uses the display name and logo ([ADR 0188](0188-public-branch-branding.md)).
