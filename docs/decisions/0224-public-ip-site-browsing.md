# 0224 — Browse public site pages on the IP preview

- **Date:** 2026-12-11
- **Status:** accepted

## Context

The public IP view established in [ADR 0223](0223-public-ip-homepage-view.md) serves the platform homepage. Visitors also need to browse the public pages linked from it.

## Options considered

- Forward all application routes to the preview.
- Forward a set of public read routes while using SSH for the full application.

## Decision

Publish the course catalog, public form views, branch sites, and the public assets used by those pages on the IP listener. Keep deployment-specific site paths in an Nginx route map. Forward GET and HEAD requests, strip incoming authorization and cookies, and omit response cookies.

## Consequences

Visitors can browse the public site over the IP listener. Sign-in, form submission, staff pages, and private records use the SSH-connected preview.
