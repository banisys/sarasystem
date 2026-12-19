# 0062 — Each tenant's public site has its own primary colour

- **Status:** accepted
- **Date:** 2026-11-05

## Context
An organization's tenants can address different audiences, e.g. a girls' institute in pink and a boys' one in blue. The user asked for a colour chosen on the tenant form and used on that tenant's public site. Until now the public pages used fixed violet Tailwind classes, in components they share with the user panel (`JalaliDateInput`, `VerifiedMobileInput`, `CustomFieldInput`).

## Options
- **Override `--color-violet-*` inside the public layout:** no class changes, but `violet` would stop meaning violet and the tutorial bar would change colour too.
- **A stylesheet generated per tenant, or shades chosen and stored by hand:** more moving parts, and more for the person choosing a colour to do.
- **Named `brand-*` colours, worked out in CSS from one stored colour** (chosen).

## Decision
- In the tenant editor’s «ظاهر» tab, select a named palette with a shade preview. Its accent is saved in `tenants.primary_color`. The empty choice uses the system defaults, and an existing custom value remains available to its tenant until replaced.
- [TenantPalette](../../app/PublicSite/TenantPalette.php) maps preset accents to their standard shade scales. The public site and user panel receive the resolved tenant's accent, contrast and palette through `PublicSite::layoutProps()`.
- [app.css](../../resources/css/app.css) applies the shade scale to public branding and surfaces. [profile.css](../../resources/css/profile.css) applies the same palette to panel accents, surfaces, navigation and Element Plus controls in both light and dark modes. In dark mode, surfaces, lines and text are near-neutral with only a small tint of the palette; the palette's colour shows in accents, buttons and the active item, so warm palettes such as Amber don't turn the page brown.
- `Tenant::primaryColorContrast()` chooses white or black for higher contrast on the tenant colour ([ADR 0094](0094-vue-design-system.md)).
- Legacy custom accents use the existing public color mix.

## Consequences
- Filled primary buttons in the pink palette use white text on a deeper shade of pink in both theme modes.
- A chosen palette supplies the header and footer colors. Footer content and layout come from the branch’s footer settings ([ADR 0192](0192-branch-site-footers.md)).
- Status colors communicate success, warnings and errors across palettes. The admin panel and shared sign-in page use the application theme.
- HTML written into a Site widget keeps its own colours.
- Use a dark brand shade or the normal text colour for links on light backgrounds.
