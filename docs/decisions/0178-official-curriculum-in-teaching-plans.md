# 0178 — Official curriculum in teaching plans

- **Date:** 2026-12-02
- **Status:** accepted

## Context
An author creating a teaching plan for an official school curriculum needs to find a subject by educational stage and grade. A subject may appear in several grades, so its ID alone cannot restore the selection when the author edits the plan.

## Options considered
- Use the stage and grade as temporary filters. This keeps the current storage but loses the selected grade on edit.
- Save the grade with the plan. A School-owned association can preserve the selection and allows Class to continue managing its plans when School is disabled.

## Decision
School supplies the curriculum fields through [TeachingPlanCurriculum](../../Modules/Class/app/Support/TeachingPlanCurriculum.php). When «برنامهٔ درسی رسمی» is on, the form requires a stage, one of that stage's grades, and a subject in the selected curriculum. For grades with majors, it also requires a major and offers the grade's common subjects and that major's subjects without duplicates. Changing a parent selection clears its dependent selections.

School saves the grade and, where applicable, the major in `school_teaching_plan_grades`, one association per plan in the primary tenant. The form derives the stage from the grade. Turning the option off removes the association and makes the subject optional. Both the plan and its association save in the action's transaction.

## Consequences
Plans without an official assignment open with the switch off. An older official plan that has a grade with majors needs a major the next time it is edited. Plans remain usable when School is disabled. Schedule suggestions continue to use the plan's subject. A grade or major used by a plan cannot be deleted until its assignment is removed.
