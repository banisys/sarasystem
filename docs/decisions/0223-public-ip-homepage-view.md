# 0223 — Public IP homepage view

- **Date:** 2026-12-11
- **Status:** accepted. [ADR 0224](0224-public-ip-site-browsing.md) extends the route scope.

## Context

The operator wants to share the preview homepage with people on other networks. [ADR 0222](0222-restricted-ip-homepage-view.md) initially enabled the IP view for one address.

## Options considered

- Update the allowlist for each viewer.
- Allow any network to read the homepage and its frontend assets.

## Decision

Allow any source IP on the separate homepage listener. It forwards read requests for the homepage and public frontend assets. The private listener serves the full application over SSH.

## Consequences

The homepage can be shared using the IP and port. Signing in and working with copied records use the SSH-connected preview.
