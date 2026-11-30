# 0170 — Term ranges on one chart

- **Date:** 2026-11-30
- **Status:** accepted

## Context

Head-office staff define the organization's terms one by one, and the list page shows each term's start and end as two separate dates. Seeing how terms sit next to each other — gaps, overlaps, which one runs today — needed reading the whole table and doing the math. The user asked for a button on «ترم‌های آموزشی» that opens a modal with the terms' time ranges on a chart, in the spirit of the [TGJU gold chart](https://www.tgju.org/profile/geram18/charts).

## Options considered

- **A charting package (ApexCharts, Chart.js)** — a range-bar chart out of the box, but a new dependency of several hundred kilobytes for one modal, plus theming work to match the panel in both modes.
- **A hand-drawn SVG timeline** — more code to write, but no dependency, the panel's own colors and font, and the axis is Jalali by construction (ADR 0015 already has the browser helpers).

## Decision

Draw an SVG timeline in a modal: one row per term, the bar spanning `starts_on` to `ends_on`, the term in progress outlined and a dashed «امروز» line, Jalali month or year ticks depending on the zoom, and a tooltip with the dates, weeks and class count. The range buttons zoom to the last one or two years of terms.

The «نمودار بازه‌ها» action on «دوره‌های نمره‌دهی» reuses the modal. Each primary-branch grading period appears as a blue bar over its own term's bar, below the term title. Overlapping periods stack within the term's row. Period bars keep their actual dates, even when they extend beyond their term. A period with no visible parent term has its own row. Both sets of bars share the Jalali axis and range controls. The grading-period tooltip shows its dates and, when the viewer can access the term list, its parent term. Term ranges and class counts follow the term-list permission.

The data comes from [TermTimeline](../../Modules/Class/app/Services/TermTimeline.php); the drawing lives in [term-timeline.js](../../Modules/Class/resources/js/term-timeline.js), loaded only when the modal opens, like the 3D views (ADR 0049).

The term-list modal shows summary cards below the chart. The grading-period modal shows the dates and term details through the chart's tooltips.

The axis and bars share one scroll area. The chart opens with «امروز» centered. A range that excludes today starts at its newest end. If the chart is wider than the viewport, staff can drag it horizontally with a mouse or touch. The horizontal scrollbar is hidden, and vertical scrolling stays available.

## Consequences

No chart package is needed for similar views. The chart is drawn client-side, so tests cover the data and the modal's content rather than the bars themselves; visual checks should include both themes and a narrow screen, where the chart scrolls horizontally. Terms outside the zoom window keep their rows out of the chart, so shortening the range keeps the rows readable.
