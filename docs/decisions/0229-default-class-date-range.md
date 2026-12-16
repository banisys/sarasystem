# 0229 — Default class dates to the term

- **Date:** 2026-12-16
- **Status:** accepted

## Context

Most classes use the dates of their term. Showing two date pickers for every new class made those dates look like additional required inputs.

## Options considered

- Show the class dates for every new class and prefill both from the term.
- Use the term's dates by default and reveal date pickers when the class needs its own range.

## Decision

In «ایجاد کلاس», «بازهٔ اختصاصی کلاس» starts off. In «ویرایش کلاس», the option starts on when either stored date differs from the term's corresponding date. A class without a term uses empty dates for that comparison. This derives the initial option from the dates already stored for the class.

Both dialogs show the date pickers only while the option is on. The edit dialog initially fills them with the stored dates. Switching the option on in either dialog prefills the fields from the selected term. With the option off, saving copies the selected term's dates to the class, or saves empty dates when no term is selected.

## Consequences

The class stores the dates in effect when it is saved. Later term edits leave that range intact, so a saved range that now differs from the term appears as custom when the class is edited. Class dates continue to provide defaults and boundaries for teaching schedules.
