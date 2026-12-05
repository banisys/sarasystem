# 0200 — Preset branch social networks

- **Date:** 2026-12-05
- **Status:** accepted

## Context

The branch create and edit forms previously asked for a label and a URL for each social link. Common networks need recognizable icons and ready-to-use URL fields.

## Options considered

- Keep a dynamic list and ask the user to select a network before entering its URL.
- Show an optional URL field for each supported network and keep the existing list format for storage and compatibility.

## Decision

The shared branch form shows preset Iranian and international platforms with locally served icons. The form saves each populated field with a stable platform key and label in the existing `social_links` JSON list. Blank fields are skipped. The editor recognizes older links by their host and keeps custom links and additional links for the same platform editable.

## Consequences

The change needs no database migration. The Iranian icons come from the Eitaa, Rubika, Bale, Soroush Plus, and Aparat websites. The international icons are from [Simple Icons 11.0.0](https://github.com/simple-icons/simple-icons/tree/11.0.0), distributed under CC0 with brand marks subject to their owners' terms.
