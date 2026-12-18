# 0239 — A workflow step's tenant chosen by the previous step's assignee

- **Date:** 2026-12-18
- **Status:** accepted

## Context
[ADR 0016](0016-workflows.md) gave every step a fixed tenant, and left out forwarding to a tenant chosen at run time. In hiring, the head office's education expert checks the applicant's documents in «بررسی و تأیید مدارک هویتی و تحصیلی». Only then do they know which school should interview the applicant in «مصاحبه‌ی تخصصی و آزمون تدریس». A fixed tenant would need one workflow per school.

The user wants the expert to choose the next step's tenant. Everything else about the next step stays as designed: its role, allowed actions, deadline and settings.

## Options considered
- **One workflow per tenant:**
  - Pro: no change to the engine.
  - Con: many copies of the same workflow to keep in step.
  - Con: the applicant's position would have to pick the right copy before anyone has read the application.
- **A setting on the step that chooses** («مرحله‌ی بعد را به شعبه‌ی انتخابی بفرست»):
  - Con: the choice belongs to the next step, which has to be designed without a tenant.
- **A setting on the step whose tenant is chosen** (chosen):
  - Pro: the step says where it goes: «کارشناس آموزش در شعبه انتخابی مرحله‌ی قبل».
  - Pro: its role, deadline and settings are designed in the same place.
- **Who may be chosen:**
  - Any active tenant: a tenant where nobody holds the role leaves the case in an empty cartable.
  - **Active tenants where someone holds the step's role** (chosen).

## Decision
- A step has the switch «شعبه را مسئول مرحله‌ی قبل انتخاب کند» (`tenant_chosen_by_previous_step` in the step's jsonb, `WorkflowStep::$tenantChosenByPreviousStep`). The workflow saves no tenant for it (`tenantId` 0).
  - The assignee must be a role, because a person belongs to a particular tenant. Only roles that can be held in every tenant are offered. The follow-up recipient after the deadline is also a role, held in the chosen tenant.
  - The first step cannot use it, since there is no earlier step to choose.
- When the previous step is approved, its approval dialog asks for the tenant. The choices are the active tenants where at least one person holds the step's role (`WorkflowEngine::tenantChoices()`). The engine refuses a missing choice or a tenant outside that list.
- The choice is written into the case's copy of the steps. The cartable, the step bar and the notifications then work as they do for a fixed tenant. The workflow definition is not changed.
- The history's approval line records the choice as a change: «شعبه مرحله‌ی «…»: — ← مدرسه مهرگان».
- After a case is returned, approving the earlier step again asks again. The earlier choice is offered as the default. A return to the chosen step itself keeps its tenant.

## Consequences
- One workflow can send cases to any branch where the role exists.
- The flowchart, the 3D view and the step bar show such a step as «… در شعبه انتخابی مرحله‌ی قبل» until the tenant is chosen. The 3D view gives it its own lane.
- A role that is specific to a single tenant cannot be the assignee of such a step.
- Choosing who the case goes to by person or by role at run time is still not possible.
