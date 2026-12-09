# 0215 — Learner registration from Excel

- **Date:** 2026-12-09
- **Status:** accepted

## Context

Registrars need to add learners in bulk from the branch’s learner list. Quick registration handles one learner at a time ([ADR 0214](0214-quick-learner-registration.md)).

## Options considered

- Use Filament’s CSV upload with manual column mapping.
- Reuse the Excel upload and template pattern already used for [employees](0063-employee-excel-template.md). The workbook preserves leading zeros and offers a role list.

## Decision

«ورود از فایل» uses [SpreadsheetImportAction](../../app/Filament/Actions/SpreadsheetImportAction.php), with an Excel template generated from [StudentImporter](../../Modules/Student/app/Filament/Imports/StudentImporter.php). Each row supplies a name, national or foreign-national code, and login mobile. The optional enrollment date is Jalali and defaults to today. Learner code is optional. Staff can choose one or more authorized branch roles. A blank role uses the default learner role when assignable.

The action and queue both check branch access and learner creation permission. The importer calls the same registration service as quick entry. It reuses eligible accounts, refuses duplicate branch membership, and reports a leftover sample row as an error.

## Consequences

The import runs through the queue. Valid rows are saved even when other rows fail. The completion notification provides the result and a downloadable report with the row errors. Filament escapes spreadsheet formulas in that report.
