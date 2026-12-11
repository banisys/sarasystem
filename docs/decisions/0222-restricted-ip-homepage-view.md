# 0222 — Restricted IP homepage view

- **Date:** 2026-12-11
- **Status:** superseded by [ADR 0223](0223-public-ip-homepage-view.md) for viewer IP access

## Context

The preview runs with data copied from the local database, including user accounts. The operator needs to open the homepage using the server’s IP address and HTTP port.

## Options considered

- Provide access to the application over the SSH tunnel.
- Add an origin-restricted Nginx listener for viewing the homepage on the server IP alongside the tunneled application.

## Decision

Publish the homepage through a separate Nginx service on the server IP. Limit access to the operator’s current network address and forward only homepage and public frontend asset reads. Strip authorization and cookies from forwarded requests and omit response cookies. Keep the application listener on loopback for SSH access to the rest of the platform.

## Consequences

The operator can verify the homepage at its IP address and use the tunnel for signed-in work. If the operator’s network address changes, update the allowlist. The view tracks the active release through the preview’s private web service.
