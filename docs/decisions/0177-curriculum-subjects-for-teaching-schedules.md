# 0177 — Curriculum subjects in teaching schedules

- **Date:** 2026-12-02
- **Status:** accepted

## Context
The class calendar's teaching schedule form offers the organization's subject catalog. A class that follows an official curriculum needs the subjects for its assigned grade and major.

## Options considered
- Add a separate scheduling integration for schools. This would query grade assignments and curricula through a second interface.
- Reuse the optional academic grading profile, which already resolves the class's curriculum and its common and major-specific subjects.

## Decision
The teaching schedule subject selector intersects the usual subject options with the class's curriculum from [AcademicGrading](../../Modules/Class/app/Support/Grading/AcademicGrading.php). This uses the grade and major stored on the class and includes common subjects. Classes without a profile use the organization's usual subject options. The form validates the selected subject against these options.

## Consequences
Curriculum changes are reflected when adding or editing a schedule. Previously saved schedules keep their subjects until edited. If a scheduled subject has since left the curriculum, select a current subject or clear the field when saving an edit.

A [shared schedule](0193-shared-teaching-schedules.md) offers the subjects available to every selected class.
