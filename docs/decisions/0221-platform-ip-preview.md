# 0221 — Isolated platform IP preview

- **Date:** 2026-12-11
- **Status:** accepted

## Context

The Madreseyeto platform needs a browser preview on the same host as the legacy LMS. The host already serves other Docker projects, and access to package registries is slow.

## Options considered

- Build the site on the host as part of each deployment.
- Prepare a versioned release on the development machine and deploy it using the server’s cached runtime images.

## Decision

Package committed platform source, production Composer dependencies, and built frontend assets locally. Run the release with Nginx, PHP-FPM, and PostgreSQL in a dedicated Compose project. Publish only the Nginx port. Keep application storage and the database in project-specific volumes, with CPU and memory limits for the services.

## Consequences

The preview can be updated by uploading a release and running the deployment script. It uses a fresh database and production configuration. The public website and the planned domain-based interactive demo remain separate installations.
