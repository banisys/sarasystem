# 0220 — Madreseyeto platform name

- **Date:** 2026-12-11
- **Status:** accepted

## Context

The platform previously called SaraSystem now uses Madreseyeto in English and «مدرسهٔ تو» in Persian. Existing installations have the old display name in branch and footer data.

## Options considered

- Apply the rename in settings and ask each installation to edit its existing branding manually.
- Update the defaults and migrate the known branding fields in existing installations.

## Decision

Use the new name in configuration, module metadata and current documentation. Migrate the former Persian brand in branch display names, branch addresses and public footer settings. Apply the footer migration with the Site module so the platform can run without it. The initial local administrator's email is now `admin@madreseyeto.test` and the local database name is `madreseyeto`.

## Consequences

The platform and the public marketing website described in [ADR 0219](0219-madreseye-to-and-sarasystem-demo.md) remain separate applications. Existing non-local installations keep the connection defined by their own `DB_DATABASE`. Rolling back the release keeps the migrated text because a rollback cannot identify which occurrences of the new name were already present before deployment.
