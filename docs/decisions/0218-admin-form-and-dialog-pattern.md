# 0218 — Shared admin form and dialog pattern

- **Date:** 2026-12-10
- **Status:** accepted

## Context

The north branch’s [class creation form](../../Modules/Class/app/Filament/Resources/Classrooms/Schemas/ClassroomForm.php) is the reference for staff forms. The pattern needs to follow Filament forms across modules and keep the footer at the bottom of resized dialogs.

## Options considered

- Copy the class CSS and layout into each resource. This would require an update for every new form and let the styles drift apart.
- Share visual rules in the admin theme and use Filament configuration for titled form sections. Let each resource define its field groups and responsive columns.

## Decision

Use the shared defaults in [AdminPanelProvider](../../app/Providers/Filament/AdminPanelProvider.php) and [forms.css](../../resources/css/filament/admin/forms.css). They apply to ordinary Filament forms and dialogs across admin modules. Dedicated viewers and full-screen canvases keep their own layout. Confirmation dialogs and slide-overs retain their existing window behavior.

### Form layout

- Render a single group of fields directly in the form body, as in the class dialogs. Use compact, titled `Section` components for forms with distinct groups. Keep those sections expanded initially and independently collapsible.
- Use a responsive `Grid` whose columns follow the available width of the form. Start with one column, keep related short fields together when there is room, and use full-width rows for long content. In the class form, keep the term next to the [custom date range control](0229-default-class-date-range.md) and make the description full width.
- Use a 24 px vertical gap between ordinary field rows. Place switches on one row when there is room and stack them in narrow windows. Place each switch label to the right of the control in RTL. Keep optional module fields and switches in their existing integration hooks.
- On standalone pages, use 24 px of padding inside compact contained sections. Align the header text with the fields using 24 px horizontal and 12 px vertical header padding.
- Use Filament’s section chevron and a 200 ms open/close transition. Honor reduced motion and fall back to immediate toggling in browsers without intrinsic-size transitions. Preserve field values and validation when a section is closed.

### Dialog layout and dark theme

- Keep the title and window controls in the header. Use regular-weight white text at 75% opacity for the dark dialog title, with no added title icon by default. Keep the existing full-screen and edge-resize controls.
- Keep the action bar flush with the bottom inside the window during scrolling, resizing, and full-screen mode. Let the body take the available height and scroll. Use the same dark surface for the header and action bar and omit the line above the action bar. Omit the outer dark window ring.
- In dark mode, use an 8 px corner radius, a 2% white fill, and a 1 px white border at 5% opacity for form sections. Give each section header a subtle dark tint at about 19% opacity. Omit both borders at the seam between a section header and its body.
- Use 15 px section titles with the standard section heading weight. Use 40% white in dialogs and 55% white on standalone pages, where the backdrop varies with the form's location and scroll position. Keep the existing label and focus styles. Use a 2% white fill on enabled input wrappers and preserve disabled and invalid states. In light mode, use the standard Filament palette.
- On standalone pages, apply the 45% navy background and 8% white border directly to each contained form section. Leave the space between sections on the page backdrop.

## Consequences

New forms get the shared appearance through regular Filament markup. Keep choices such as labels, group boundaries, submit text, and field order in the resource schema. Check the form at narrow and wide sizes, with collapsed groups, validation errors, scrolling and resizing. Check dropdowns and date pickers where the body scrolls.
