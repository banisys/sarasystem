# 0219 — Madreseyeto and the SaraSystem demo

- **Date:** 2026-12-10
- **Status:** accepted. [ADR 0220](0220-madreseyeto-platform-name.md) later renamed the platform. This decision retains the names in use when it was written.

## Context

School administrators need a Persian public site to learn about SaraSystem and request a demonstration. An interactive demo also needs its own installation so visitors can try the operational modules with sample data.

## Options considered

- Serve both the product introduction and the interactive demo from one SaraSystem installation.
- Run the public site and the SaraSystem demo as separate applications with independent data.

## Decision

Use two applications. Madreseyeto («مدرسهٔ تو») lives in the sibling checkout `../madreseyeto`. It started from SaraSystem's Laravel core and Site module and uses its own database, admin panel, and storage. Its intended domain is `madreseyeto.ir`. It describes SaraSystem's features and collects demo requests.

The intended `demo.madreseyeto.ir` installation runs SaraSystem with its operational modules, a separate database, and fictional demo data. Demo requests and editorial content belong to Madreseyeto.

## Consequences

Madreseyeto already has a local Persian landing page, a demo request form and admin inbox, and an admin editor for feature descriptions, images, videos, audio, and attachments. The public landing page currently uses static copy. Prepare the feature content and its public presentation locally before publishing either domain.
