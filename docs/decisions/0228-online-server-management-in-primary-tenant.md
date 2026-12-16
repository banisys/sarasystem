# 0228 — Manage online class servers from the primary tenant

- **Date:** 2026-12-16
- **Status:** accepted

## Context

The online server catalog is shared across the installation. Its admin page could open under any branch where the user had server-management permissions.

## Options considered

- Keep online server management accessible in every branch with the appropriate permissions.
- Use the primary tenant for online server management, following the «درس‌ها» resource.

## Decision

Use the shared `OnlyInPrimaryTenant` check for «سرورهای کلاس آنلاین». The resource uses the standard tenant switcher and evaluates its existing permissions in the primary tenant.

## Consequences

The sidebar lists the resource in the primary tenant. Direct URLs under other branches return HTTP 403. Schedulers in any branch can select available servers from the shared catalog.
