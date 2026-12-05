# 0194 — Dedicated branch creation page

- **Date:** 2026-12-05
- **Status:** accepted

## Context

Branch creation uses the same tabbed form as branch editing, which already has its own page ([ADR 0187](0187-tenant-details.md)).

## Options considered

- Keep the form in a modal on the branch list.
- Open the form on a dedicated resource page with a direct URL, matching the branch edit flow.

## Decision

Open [CreateTenant](../../app/Filament/Resources/Tenants/Pages/CreateTenant.php) at `/cpadmin/{tenant}/tenants/create` from the branch list. Reuse the shared form and the resource's super-admin authorization. Its logos tab accepts six optional uploads ([ADR 0199](0199-branch-logo-slots.md)). A successful save returns to the branch list.

## Consequences

The create page stores its active tab in the `tab` query parameter. A bookmark or reload restores the selected tab, and URLs without a recognized tab open «مشخصات». Tab identifiers stay stable across label changes. Old create-modal references expire when the list is reloaded.
