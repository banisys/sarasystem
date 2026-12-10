# 0217 — Cross-branch guests in free sessions

- **Date:** 2026-12-10
- **Status:** accepted

## Context

Free sessions use the organizing branch for hosts and participants. The guest field is reserved for invitations to users from other branches.

## Options considered

- Require a role in another branch. This would also list users who hold a role in the organizing branch.
- Require a role in another branch and exclude users who hold a role in the organizing branch. This gives organizers distinct local and guest lists.

## Decision

Use the second option in both search and save validation. The guest picker and the guest column in the admin table include the user’s branch names so organizers can distinguish users with the same name. An existing guest can stay on the guest list when an organizer edits a session. Removing that guest makes any later addition subject to current eligibility.

## Consequences

The session still belongs to the organizing branch. An invited guest can read the session and its gallery from their own calendar. The guest assignment grants access to that session, and branch roles continue to govern management actions.
