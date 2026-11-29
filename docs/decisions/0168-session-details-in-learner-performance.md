# 0168 — Session details in learner performance

- **Date:** 2026-11-29
- **Status:** accepted

## Context

Learners need to identify the class session behind an exam result. The exam attempt records when the learner participated and the session has its own schedule.

## Options considered

- Copy session details onto exams when they are assigned. The copy would preserve the original schedule and require new stored fields.
- Read session details through the existing exam host extension. Hosts can supply the details in batches alongside the subjects they already provide.

## Decision

Use the existing Exam context extension to load subjects and optional session details for authorized results. Class supplies the classroom, optional session title and scheduled time range. The learner’s table displays these details alongside a separate participation date. A result can have session details even if the session has no subject.

## Consequences

The table reflects the current session schedule. Standalone exams and hosts without session metadata still display their scores. Exam does not query Class tables directly, and branch and participant checks keep using the existing exam access rules.
