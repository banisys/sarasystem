# 0174 — Published report cards from class members

- **Date:** 2026-12-01
- **Status:** accepted

## Context

Class editors need to check which report cards a learner can see and review their contents from the class roster.

## Options considered

- Add previews to the existing grade entry page, which is tied to one class and term.
- Open a dedicated page that uses the learner panel’s publication rules and can show cards across the current branch.

## Decision

The «مشاهدهٔ کارنامه‌ها» action on an attendee's row opens [ClassMemberReportCards](../../Modules/Class/app/Filament/Resources/Classrooms/Pages/ClassMemberReportCards.php) in a new tab. The page requires view and update access to the class and resolves the selected member through that class in the current branch. Former attendees can be reached from the member history.

The page shows the learner's published cards from the current branch using the same [ReportCards](../../Modules/Class/app/Services/ReportCards.php) service as the learner panel. It opens at the latest grading period and offers a selector when more than one card is available. The report header labels the grading period, academic year or term, classroom, grade, and major individually when applicable. It reuses the class details styling, with muted labels and emphasized values on separate surfaces.

## Consequences

Staff can verify what a learner sees without leaving the admin panel. School's separate academic-record PDF action can still be used for drafts under [ADR 0171](0171-grading-in-class.md).
