# 0229 — Default new class dates to the term

- **Date:** 2026-12-16
- **Status:** accepted

## Context

Most classes use the dates of their term. Showing two date pickers for every new class made those dates look like additional required inputs.

## Options considered

- Show the class dates for every new class and prefill both from the term.
- Use the term's dates by default and reveal date pickers when the class needs its own range.

## Decision

In «ایجاد کلاس», «بازهٔ اختصاصی کلاس» starts off. Saving with the option off copies the selected term's dates to the class. A class without a term can be saved with empty dates.

Turning the option on reveals both date pickers and prefills them from the selected term. The class uses the dates entered in the visible fields. The edit dialog continues to show the stored class dates.

## Consequences

The class stores the dates in effect when it is created. Later term edits leave that saved range intact. Class dates continue to provide defaults and boundaries for teaching schedules.
