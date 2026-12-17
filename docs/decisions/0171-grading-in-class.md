# 0171 — Grading and report cards in Class

- **Date:** 2026-11-30
- **Status:** accepted

## Context

Training programs and language institutes need grading and report cards for their classes. The original workflow in [ADR 0032](0032-scores-and-report-cards.md) required a school curriculum and an academic record, which are specific to school deployments.

## Options considered

- Keep School in charge of grading and add a second workflow for other organizations. The two workflows would each need period management, score entry, publication, and PDF generation.
- Give Class one workflow for both uses, with School supplying its curriculum and annual academic records through a Class-owned interface.

## Decision

- Class owns grading periods, the score book, report-card computation and publication, and PDF delivery. Staff manage periods per term in «کلاس‌ها → دوره‌های نمره‌دهی» from the primary branch. Subject teachers can enter scores until the period closes or is published. Class editors can make corrections afterward.
- «ثبت نمرات کلاس» on a class row opens a page for one subject and period at a time ([ADR 0234](0234-class-score-book-page.md)).
- Class editors can open «ثبت نمرات» from a current attendee's row on the class members page to edit that learner's grades across all subjects in the selected period ([ADR 0173](0173-class-member-scores.md)).
- Class editors can inspect the learner’s published cards for the current branch in «مشاهدهٔ کارنامه‌ها» from the class roster ([ADR 0174](0174-admin-class-member-report-cards.md)).
- A period can take a continuous score beside the final one ([ADR 0236](0236-continuous-scores.md)).
- The grading-period list's «نمودار بازه‌ها» action plots periods alongside educational terms on the same Jalali axis ([ADR 0170](0170-term-timeline-chart.md)).
- A regular class uses the subjects on its schedules and numeric scores out of 20 with equal weights. Published periods show a card per class in which the learner received a score or note. Attendance and homework summaries cover that class and period. The card stays available to the learner if they leave the class.
- School provides [academic grading details](../../Modules/School/app/Services/SchoolGrading.php) through [AcademicGrading](../../Modules/Class/app/Support/Grading/AcademicGrading.php). A school class uses its curriculum, coefficients and stage scale. Its scores follow the learner within the branch and term. A school card still follows the learner’s academic record for the year. Staff can export the PDF, including before publication, from «پرونده‌های تحصیلی».
- Class loads the existing creation migration under its original name. The upgrade renames the score and period tables to `class_scores` and `class_score_periods` and preserves IDs, links, and data. Existing scores retain their academic scope. Classroom scores use a separate uniqueness constraint so overlapping subjects in different classes have independent scores.
- The user panel serves «ثبت نمرات» and «کارنامه» at `/profile/classes/scores` and `/profile/classes/report-cards`. Learners and their guardians can see published cards for their current branch and download PDFs. The page shows one report card at a time, starting with the latest grading period. When multiple cards are available, «انتخاب کارنامه» lists them by period, year, and classroom when applicable. Legacy profile links still work. The old enrollment-based PDF link is available when School is enabled. The admin period page keeps its existing URL.

## Consequences

- Class can grade and publish report cards with School disabled. School remains dependent on Class and Student for its academic structure and learner records.
- A regular class needs a term and at least one scheduled subject before grading can start.
- The old database constraint cannot represent multiple classroom or branch scores for the same learner, period, and subject. A rollback fails if such rows exist, preserving them in PostgreSQL.
