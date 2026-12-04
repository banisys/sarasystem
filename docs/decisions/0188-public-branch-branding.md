# 0188 — Branch branding in the public header

- **Date:** 2026-12-04
- **Status:** accepted

## Context

The public header identifies the branch whose site the visitor is on. Branches can configure a display name and logo in the tenant editor. A branch may set either field independently.

## Options considered

- Fall back to the primary branch for the entire header identity. This discards the local value when only one field is missing.
- Fall back independently for each field. This lets a branch use its own display name or logo with the primary branch supplying the other value.
- Copy logo uploads to a public disk. This requires a second copy and separate cleanup. Laravel's signed local storage URLs can serve the existing upload.

## Decision

Resolve each branding field independently in [PublicSite](../../app/PublicSite/PublicSite.php). A missing display name uses the primary branch's display name or ordinary name. If there is no primary branch, use the current branch's ordinary name. A missing logo, including a missing stored file, uses the primary branch logo. The header shows its default icon if neither logo is available. The logo uses a temporary signed URL to the existing private-disk upload.

## Consequences

A change to the primary branch's branding reaches branches that inherit the changed field. The header's home link and navigation remain tied to the branch the visitor is viewing. The display name and logo work when the Site module is disabled.
