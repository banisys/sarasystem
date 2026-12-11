# 0225 — HTTPS for the platform preview

- **Date:** 2026-12-11
- **Status:** accepted

## Context

The operator needs to sign in to the platform preview from a regular browser. The preview uses a copy of the development database. The shared server already runs a host Nginx instance for several applications.

## Options considered

- Keep interactive access on the SSH-forwarded listener.
- Add a dedicated HTTPS virtual host that proxies to the platform’s loopback listener.

## Decision

Use the host Nginx virtual host for demo.madreseyeto.ir. Certbot uses the dedicated ACME webroot `/var/www/madreseyeto/acme` and a renewal job. Nginx forwards HTTPS and the client address to the preview’s loopback listener. Laravel continues to enforce authentication and authorization and uses secure session cookies. Expose the preview publicly through the HTTPS virtual host. Keep port 8053 bound to loopback on the live host.

## Consequences

Visitors can browse and sign in using HTTPS. The copied administrator’s password is managed independently from the local development database. The host Nginx configuration is tested before a graceful reload, including after certificate renewal.
