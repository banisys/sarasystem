# 0183 — Percentage spacing for site widgets

- **Date:** 2026-12-04
- **Status:** accepted

## Context

Editors want one spacing field that applies equally to both edges of a widget and scales with the available page width.

## Options considered

- Use one shared pixel value. It would keep a fixed gap across screen sizes.
- Use one percentage. Each side scales with the width of the page, and editors can specify fractional percentages.

## Decision

- The common widget form exposes «فاصله از لبه‌های صفحه» for both horizontal sides, plus independent «فاصله از بالا» and «فاصله از پایین» fields. All three are percentages of page width from 0 to 25 and default to 0. The page applies them around the widget and its optional title.
- For widgets saved with separate pixel values, the editor and public renderer compute the mean of their effective left and right gaps at a reference width of 1440 px. The previous rendering cap of 25% per side applies before averaging. The result is expressed as a percentage and rounded to two decimal places. Saving the page replaces the pixel fields with the percentage.

## Consequences

- Previously asymmetric gaps are centered at approximately the same content width on a 1440 px page. They scale proportionally at other widths.
- Widget types inherit the field and rendering through the shared infrastructure in [ADR 0182](0182-full-width-site-pages.md).
