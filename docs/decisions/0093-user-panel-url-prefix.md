# 0093 — User-panel URL prefix

- **Date:** 2026-11-13
- **Status:** accepted

## Context

The public site and user-panel sections used the same top-level URL space. Users want panel sections under a recognizable prefix, such as `/profile/exams/library`.

## Options considered

- Keep panel sections at the root. Each new section would continue to reserve a top-level public slug.
- Move the sections below the existing `/profile` account page. The URL identifies the panel and groups its sections in one namespace.

## Decision

Keep the account page at `/profile`. Move the dashboard, tenant selection and switching, and the Class, Contract, Exam and School panel routes under that prefix. Keep route names and access checks so links, forms and tutorial missions resolve the new URLs automatically. Public pages, sign-in and sign-out, and shared endpoints such as signed files and entry to online sessions keep their existing paths.

## Consequences

Bookmarks to the previous panel URLs need updating. The old top-level segments are available to the public site where no other route reserves them.

## Branch-scoped URLs (2026-12-04)

Branch-specific dashboard, Class, Contract, Exam and School pages and actions use `/profile/{branch-slug}/…`, for example `/profile/north/academic-calendar`. The branch in the URL selects the context for that request. Resolve it before model binding and authorize the user’s membership in the active branch. The branch picker maintains a session default for links without a branch, and a sole active membership is still selected automatically.

Keep the old route names and endpoints for saved links and existing forms. The unqualified dashboard and calendar open the branch-qualified destination. The account and branch picker have branch-independent URLs. Course links include the current branch when available, and accounts without a branch use `/profile/courses`. On the frontend, [app.js](../../resources/js/app.js) wraps Ziggy's `route()` to use the `panel-branch.*` route with the current branch when one exists. The wrapper is both the template helper and the global `route`, so URLs built in script code also keep the branch.
