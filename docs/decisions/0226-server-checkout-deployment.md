# 0226 — Git-backed preview deployment

- **Date:** 2026-12-11
- **Status:** accepted

## Context

The operator needs to browse the source tree at `/var/www/madreseyeto` and deploy new commits through the same command used to deploy a prepared release.

## Options considered

- Check out and build directly in the directory served by Compose.
- Keep the Git checkout in the deployment directory and build each fetched commit in a versioned release directory.

## Decision

Use the second option. Fetch the configured upstream and require a fast-forward from the server's `main`. Build the committed source in an isolated directory before applying migrations or switching containers. Keep the existing Compose project, private environment file, and persistent volumes.

## Consequences

The source is visible at the deployment root while PHP and Nginx serve a built release. The server needs read access to the Git remote and package sources. The packaged deployment path from [ADR 0221](0221-platform-ip-preview.md) remains available when the server cannot reach those sources.
