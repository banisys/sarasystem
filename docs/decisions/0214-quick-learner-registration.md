# 0214 — Quick learner registration

- **Date:** 2026-12-09
- **Status:** accepted

[ADR 0215](0215-learner-excel-import.md) adds bulk registration from Excel in the same list.

## Context

Staff need to enter learners directly from the branch’s learner list, following the quick employee entry pattern in [ADR 0038](0038-quick-employee-entry.md). Public preregistration and admission serve applicants who need a review.

## Options considered

- Add a staff shortcut to the admission workflow. This would create an application and case for each direct registration.
- Add a list action that registers the learner in the current branch and shares account and membership rules with admission.

## Decision

[QuickCreateStudentAction](../../Modules/Student/app/Filament/Actions/QuickCreateStudentAction.php) is available in the branch’s learner list to staff with `Create:Student`. Its heading uses the installation’s learner label by default. `LEARNER_QUICK_REGISTRATION_LABEL` can set a title for this action, such as «ثبت سریع دانش‌آموز». It accepts a national or foreign-national code, collects a name and login mobile for new accounts, and asks for the enrollment date, optional learner code, and branch roles. The default learner role is selected when assignable. The role list excludes the super admin and panel access roles. «ثبت و بعدی» keeps the date and roles for the next registration.

[RegisterStudent](../../Modules/Student/app/Services/RegisterStudent.php) creates the account, roles and active branch membership in one transaction. It reuses existing accounts under [ADR 0003](0003-role-assignment-rules.md) and checks for duplicate branch membership. Workflow admission calls the same registration service before closing the application and processing guardians and documents.

## Consequences

Quick entry creates an active learner directly. Staff can complete related records from the learner list. A new account verifies its mobile when the learner uses an SMS code to sign in.
