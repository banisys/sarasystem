# 0234 — A page for the class score book

- **Date:** 2026-12-17
- **Status:** accepted

## Context

«دفتر نمره» on a class row opened a dialog. It started empty until a period and a subject were picked, showed the whole roster in a scrolling window, gave no progress per subject, and rewrote every row on save.

## Options considered

- **Keep the dialog and widen it.** Least change, but a roster with notes needs more room, and a dialog has no address for a period and subject.
- **A learners × subjects grid for a period.** Shows everything at once, but has no room for notes and becomes very wide with a school curriculum. [ADR 0173](0173-class-member-scores.md) already covers one learner across all subjects.
- **A page for one subject and period at a time**, with the subjects listed beside the roster.

## Decision

The row action opens [ClassScoreBook](../../Modules/Class/app/Filament/Resources/Classrooms/Pages/ClassScoreBook.php) at `classes/{id}/score-book` in a new tab, as «ثبت نمرات» on a member row does.

The page and its row action are titled «ثبت نمرات کلاس», and the teachers' pages in the user panel «ثبت نمرات». Both replace «دفتر نمره» and match the member action «ثبت نمرات».

- It opens on the first period still open for entry and the first subject. A chosen period and subject are kept in the URL.
- The subject list shows how many current learners have a score. Class editors see every subject; a subject teacher sees only their own.
- Enter and the up and down keys move between rows. Persian digits and «٫», «/» or «,» as the decimal mark are accepted.
- The count and average follow the typing. Changed rows are highlighted, and leaving with unsaved changes asks for confirmation.
- Only changed rows are saved, so scores a colleague saved meanwhile for other learners stay.
- A teacher whose period is closed sees the scores read-only with the reason. An editor is told when a period is closed or its report cards are published.

Entry rules stay in [ScoreBook](../../Modules/Class/app/Services/ScoreBook.php).

## Consequences

- The page requires the class's view permission; the dialog was available to a subject teacher who could only see the list.
- If two people change the same learner's score at the same time, the last save wins.
