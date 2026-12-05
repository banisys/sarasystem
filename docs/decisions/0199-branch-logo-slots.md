# 0199 — Six branch logo slots

- **Date:** 2026-12-05
- **Status:** accepted

## Context

Branch administrators need six separate logo uploads in one tab of the creation form. The editor uses the same form, and the public header already consumes the primary logo.

## Options considered

- Store additional paths in one JSON column. This groups the files but needs custom authorization for each nested upload path.
- Store five nullable path columns alongside the existing primary path. Each Filament upload can validate existing file references against its own record attribute.

## Decision

Use the «لوگوها» tab in the [branch form](../../app/Filament/Resources/Tenants/TenantResource.php) for one primary logo and five additional logos. Each upload is optional and uses private storage. Keep the primary path for the public header ([ADR 0188](0188-public-branch-branding.md)). Remove discarded files after the branch change commits.

## Consequences

Existing branches keep their primary logo and can fill the other slots independently. The additional logos are managed in the branch editor.
