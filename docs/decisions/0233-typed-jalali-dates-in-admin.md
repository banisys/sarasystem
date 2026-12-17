# 0233 — Typed Jalali dates in the admin panel

- **Date:** 2026-12-17
- **Status:** accepted

## Context
The admin panel's Jalali date fields (`->jalali()` from `ariaieboy/filament-jalali`) were read-only: a date could only be picked from the calendar. Typing is faster for known or distant dates. The Vue fields ([ADR 0015](0015-jalali-date-input.md)) and the clock field ([ADR 0067](0067-clock-field.md)) can already be typed in.

## Options considered
- **Our own date field class, as for the clock** — full control, but we would also have to rebuild and maintain the calendar.
- **Override the package's view and add typing to its text field** — keeps the package's calendar and every form's `->jalali()` call. The overridden view must be compared after a package upgrade.

## Decision
Override the [package view](../../resources/views/vendor/filament-jalali/components/jalali-datetimepicker.blade.php). The text input has its own small Alpine component, [jalali-typing.js](../../resources/js/filament/jalali-typing.js), which uses the picker's state and the shared helpers in [jalali.js](../../resources/js/jalali.js). It applies to every `DatePicker` and `DateTimePicker` with `->jalali()`.
- **Typing:** «14050701», «1405/7/1», «1405-7-1» or Persian digits; separators are added while typing. A complete date is saved at once and the calendar follows it. A shorter one is completed on leaving the field or pressing Enter.
- **Invalid input:** a date that doesn't exist, is outside the field's limits or is outside the years 1200–1599 (probably Gregorian) goes back to the saved one on leaving the field. Emptying the field clears it.
- **Date and time:** «1405/07/01 08:30». Without a time, the current one is kept. Fields with `->seconds(false)` no longer show seconds.
- **Keys:** ↑ / ↓ highlight the previous or next day (a week with Shift) and Enter picks it. ← / → and Backspace now edit the text.
- **Calendar position:** the calendar is a `popover` in the browser's top layer, so a short dialog or a dark glass pane doesn't cut it off. It opens below or above the field depending on the room in the browser window. `x-float` still positions and closes it.

## Consequences
- Saved values are unchanged, so forms and validation need no changes.
- Compare the view and the Alpine members it uses (`setDisplayText`, `clearState`, `focusedDate`, …) after upgrading the package.
