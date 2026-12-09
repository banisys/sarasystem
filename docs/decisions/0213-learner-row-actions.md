# 0213 — Learner detail actions in the learner list

- **Date:** 2026-12-09
- **Status:** accepted

## Context

Staff want to open each part of a learner record directly from the list in the current branch.

## Options considered

- **Open each section in a dialog.** Keeps the list in place and requires a host for each related table and its actions.
- **Use a dialog for information and dedicated pages for related records.** Follows the employee list and gives each related table a stable URL.

## Decision

«اطلاعات» opens the learner’s information in a read-only dialog. «اولیا» and the sections registered by enabled modules open dedicated pages for the learner. Each page reuses its relation manager and checks access to the learner in the current branch and to the requested relation.

«موبایل ورود …» opens the login mobile form directly from the learner’s row ([ADR 0028](0028-guardian-details-and-login-mobile.md)).

## Consequences

The existing learner detail URL opens the information page without tabs. Contract and document creation use the related page headers, following [ADR 0211](0211-relation-page-header-actions.md). Disabling an optional module removes its action from the list and makes its related page unavailable.
