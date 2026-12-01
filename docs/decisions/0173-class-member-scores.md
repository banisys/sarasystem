# 0173 — Grade entry by class member

- **Date:** 2026-12-01
- **Status:** accepted

## Context

The class score book enters scores for a single subject across the roster. A class editor entering or correcting one learner's grades had to reopen it for each subject.

## Options considered

- Extend the existing score book with a learner filter. The editor would still need to switch subjects to enter a full set of grades.
- Open a page from the class members list showing the selected learner's grades across all subjects in one period.

## Decision

The «ثبت نمرات» row action opens [ClassMemberScores](../../Modules/Class/app/Filament/Resources/Classrooms/Pages/ClassMemberScores.php) in a new tab for a current attendee, keeping the members list open in the original tab. It requires the class's view and update permissions. The editor selects a period from the class's term and sees saved grades across the class's grading profile.

The page uses the existing [ScoreBook](../../Modules/Class/app/Services/ScoreBook.php) for numeric grades, descriptive levels, and notes. One submission saves changed subjects together for the selected learner and period.

## Consequences

The existing subject score book remains available to staff and subject teachers under its current rules. Regular classes use their scheduled subjects and School classes use their curriculum under [ADR 0171](0171-grading-in-class.md).
