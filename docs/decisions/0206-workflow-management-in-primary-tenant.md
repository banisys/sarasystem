# 0206 — Workflow management in the primary tenant

- **Date:** 2026-12-08
- **Status:** accepted

## Context

Workflow definitions are shared across the installation ([ADR 0036](0036-tenant-independent-workflow-definitions.md)). The user wants to manage them from the primary tenant, alongside other shared settings such as contract types.

## Options considered

- Keep management available in each branch. Staff could edit shared definitions without switching to the primary tenant.
- Centralize management in the primary tenant’s panel. This gives staff one place to manage definitions used across branches.

## Decision

Use the same primary-tenant access check as the contract types resource for the workflow list, create, view and edit pages. The sidebar entry and tenant switcher follow the primary-tenant page conventions. Existing workflow permissions still govern each operation in that tenant.

## Consequences

The definition model and its references remain shared. Cases continue to use their existing owner, step assignments, snapshots and cartable access rules.
