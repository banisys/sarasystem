# 0236 — Continuous scores beside the final score

- **Date:** 2026-12-17
- **Status:** accepted

## Context

Teachers could enter one score per learner, subject and period. Schools also give a «نمرهٔ مستمر» for classroom work, which counts towards the subject's score together with the final exam.

## Options considered

- **A separate score period titled «مستمر».** Needs no change, but the two scores end up on separate report cards and are never combined.
- **Several dated marks per learner, averaged into the continuous score.** Closest to a teacher's activity notebook, but a larger feature with its own entry page. It can fill the same field later.
- **One continuous score beside the final score**, switched on per period.

## Decision

- A score period has a «نمرهٔ مستمر» switch, off by default, with a weight for each score («ضریب نمرهٔ مستمر» and «ضریب نمرهٔ پایانی», both 1 by default). The head office sets them, so every branch combines scores in the same way.
- `class_scores.continuous_score` holds the continuous score. `score` keeps its meaning as the only score, or the final one when the period takes both.
- The subject's result is the weighted average rounded to two decimals ([ScorePeriod::resultOf](../../Modules/Class/app/Models/ScorePeriod.php)). It needs both scores. Until then the report card shows the score entered so far, and the subject stays out of the average and the «ثبت‌شده» count.
- Both scores are entered in «ثبت نمرات کلاس», a member's «ثبت نمرات» and the teachers' «ثبت نمرات» in the user panel, under the existing entry rules. The class and teacher pages show the result while typing.
- Report cards and their PDF list «مستمر» and «پایانی» before the subject's score.
- Descriptive assessment has no numbers to combine, so the switch has no effect on those classes.

## Consequences

- Switching it on for a period that already has scores leaves those subjects without a result until their continuous scores are entered.
- Changing the weights of a published period changes its report cards immediately.
- Switching it off hides the continuous scores but keeps them.
