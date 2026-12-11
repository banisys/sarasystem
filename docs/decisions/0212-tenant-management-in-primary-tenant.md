# 0212 — Manage branches from the primary tenant

- **Date:** 2026-12-09
- **Status:** accepted

## Context

Branch management covers the entire installation. Its list and forms were available under every branch URL.

## Options considered

- Keep branch management accessible from any branch, so super admins can open it in their current panel.
- Open branch management from the primary tenant, consistent with the document types catalog.

## Decision

Use the primary tenant for the branch list, creation, and editing. Reuse the same Filament access check as the document types catalog.

## Consequences

The sidebar shows branch management in the primary panel. A direct branch management URL under another tenant returns HTTP 403. When a super admin saves an active branch with «تعیین به‌عنوان شعبه اصلی» enabled in the «مشخصات» tab, the branch list opens in the new primary panel.
