# Conventions

## Working environment
_(Carried over from how the user works on LMS; confirm once the Madreseyeto stack is decided.)_
- Development runs in Docker (Laravel Sail for LMS); run project commands inside the container.
- Containers have **no internet access** by default. If a package needs installing, give the user the exact command and let them run it.
  - The user's VPN is `sshuttle`, which only tunnels the host's own traffic. [docker/vpn-proxy/install.sh](../docker/vpn-proxy/install.sh) gives all containers internet while the VPN runs: a tinyproxy container on the host network (`vpn-proxy`, files in `~/docker-vpn-proxy`) plus `proxies` in `~/.docker/config.json`. It is per machine (run once on each), not part of `docker-compose.yml`. The sshuttle command must exclude `172.16.0.0/12`; don't change it otherwise (`-l 0.0.0.0` broke the VPN).
  - For the same reason the project's Docker network has a fixed subnet inside `172.16.0.0/12` (`SAIL_SUBNET`, default `172.16.60.0/24`, in `docker-compose.yml`). When Docker picks one itself it can land in `192.168.x` once the 172.x ranges are taken; sshuttle then tunnels host traffic to the containers and `localhost:8000` hangs. If the subnet clashes with another network on a machine, change `SAIL_SUBNET` in `.env`.
- For a fresh clone, follow the [README setup](../README.md#local-setup). Without `.env` the app runs as `production` with no key (500) and Boost's MCP does not start.
- After a fresh clone or a change to `package-lock.json`, stop any running Vite server and sync the frontend dependencies with `docker compose exec -u sail laravel.test npm ci`. Start Vite again with `docker compose exec -u sail laravel.test npm run dev`. Running both commands as `sail` keeps `node_modules` and the Vite cache writable on the host.
- The user pulls Docker images through the ArvanCloud mirror and then tags them with the standard name, so `docker-compose.yml` keeps standard image names. Example: `docker pull docker.arvancloud.ir/postgres:18-alpine && docker tag docker.arvancloud.ir/postgres:18-alpine postgres:18-alpine`.
- Talk to the user in Persian (Persian script); code, identifiers and these docs stay in English.
- **Laravel Boost** is installed: use its MCP tools (`search-docs`, `database-schema`, `database-query`, logs) before guessing about Laravel, Filament or Inertia APIs. Its generated guidelines sit at the bottom of `AGENTS.md`, and its skills live in `.agents/skills/`. The project rules in `AGENTS.md` take precedence.
  - The existing `.mcp.json` runs `boost:mcp` through `docker compose exec` because the host has no PHP.
  - `boost.json` selects `codex` so `php artisan boost:update` writes to these paths. Laravel Cloud is disabled.
  - Package skills are selected through `boost.json`, including Filament's official skill. Edit Madreseyeto's custom skills in `.ai/skills/`. The matching paths under `.agents/skills/` link to those sources. The Element Plus library is vendored directly in `.agents/skills/`. See [ADR 0114](decisions/0114-codex-project-skills.md).

## Porting from LMS
Nothing is copied from `../LMS` as-is. Port only on the user's request, one named part at a time:

1. **Review** the LMS implementation of that part: models, tables (live DB, read-only), Filament resources, controllers/ViewModels, bridges and business rules. Note bugs, dead code, MySQL-specific SQL, legacy patterns and overlaps (see [legacy-lms.md](legacy-lms.md)).
2. **Summarize** for the user before writing code: what the part does, which business rules must be kept, what you plan to drop or change and why. Ask when a rule is unclear instead of guessing.
3. **Rewrite** it for this stack ([ADR 0001](decisions/0001-tech-stack.md)): clean PostgreSQL schema and naming, Filament for admin, Inertia/Vue for user-facing parts, Spatie packages instead of the legacy subsystems, and no ViewModels or legacy theme/block layer. Refactor wherever the legacy design is weak.
4. **Document** it: update the module's docs and `progress.md`. Record any real design choice as an ADR. In `legacy-lms.md`, note that the part has been ported and where it now lives.

## Code style
_(TODO: formatter/linter, naming rules, file naming.)_

## Patterns we use
- Build Filament staff forms and dialogs using the class form as the [admin form and dialog pattern](decisions/0218-admin-form-and-dialog-pattern.md). Reuse the shared theme and panel defaults when adding form sections, RTL switches, and dialog actions.
- For Vue pages, reuse the shared controls and Tailwind tokens in [ADR 0094](decisions/0094-vue-design-system.md). Use logical spacing and positioning, and set explicitly left-to-right fields such as phone numbers with `dir="ltr"`.
- In the user panel, use Element Plus for standard controls. Reuse the [shared panel components](../resources/js/Components/Ui) for buttons, cards, empty states, notices, dialogs, pagination and Jalali date fields. Import additional Element Plus components and their styles where used. The [panel layout](../resources/js/Layouts/AppLayout.vue) supplies the Persian locale and [RTL styles](../resources/css/profile.css); append teleported dropdowns to `#profile-overlays` so they inherit the theme. Use the shared surface and text tokens, apply the scoped `panel-dark:` variant for specific accents, and check light and dark controls at mobile widths ([ADR 0101](decisions/0101-user-panel-dark-theme.md)). Keep Inertia for forms, validation and navigation ([ADR 0100](decisions/0100-element-plus-for-user-panel.md)).

- Define user-panel routes under `/profile` and generate links and form actions from route names ([ADR 0093](decisions/0093-user-panel-url-prefix.md)).

- For successful user-panel actions, flash a `status` message on the Laravel redirect or use `router.flash('status', message)` after a client-side operation. The shared layout displays the notification. Keep validation messages and ongoing page conditions inline ([ADR 0123](decisions/0123-user-panel-status-notifications.md)).

- Select fields and dropdown options in the user panel use the shared right alignment and option padding from [profile.css](../resources/css/profile.css). Keep teleported select options inside `#profile-overlays` so they receive these styles.

- Display hierarchical paths with directional chevron icons between labels, as in [Tree Select](decisions/0081-admin-tree-select.md). In admin Blade views, reuse `<x-hierarchy-path-separator />` and keep labels as separate segments so a slash in a label stays visible.

- Admin forms use server-side validation and Persian field labels/messages. Keep native browser validation disabled (`novalidate`) through the panel defaults; custom raw HTML input forms in the panel must set it too. Do not remove server validation or enable browser bubbles on new forms ([ADR 0037](decisions/0037-admin-server-side-validation.md)).

- Page help ([ADR 0065](decisions/0065-page-help.md)): to give a panel page help, `use HasPageHelp` on the page and implement `pageHelpKey()` (fixed, e.g. `contract.contract-types`) and `defaultPageHelp()` (plain text). Add a page's help when the user asks for it. Keep the text true to what the code does, and update it when the page's behaviour changes.

- Create rows with Eloquent (`create()`, `save()`), not query-builder `insert()`, in code a web request runs. The step-by-step tutorial records rows through model events and deletes them on «شروع دوباره» ([ADR 0040](decisions/0040-step-by-step-tutorial.md)). Public-site lists of tenants or other records a tutorial could make go through `HiddenRecords::exclude()`.

## Step-by-step tutorial
Routine maintenance of «آموزش گام‌به‌گام» is paused. Feature additions and edits can ship without reviewing or updating tutorial missions, adding tutorial-specific tests, or tracking tutorial follow-ups. Work on the tutorial when the user explicitly requests it. [ADR 0040](decisions/0040-step-by-step-tutorial.md) describes the existing module.

## Patterns we avoid
_(TODO: things that look tempting but we decided against — link ADR if any.)_

## Creating a module ([ADR 0005](decisions/0005-modules.md))
1. `docker compose exec -u sail laravel.test php artisan module:make {Name} --inertia`, then `… composer dump-autoload`.
2. Delete the generated example controller/pages/routes you don't need; keep page names as `{Name}::Page`.
3. Models whose rows belong to a tenant: `use BelongsToTenant` and give the table a `tenant_id` FK (see Tenancy rules).
4. Admin screens go in `app/Filament/Resources` of the module. Determine whether their data depends on the current tenant and apply the tenant-independent page rule below where appropriate. Then `php artisan shield:generate --all --panel=admin --ignore-existing-policies`, and give the default roles the new permissions with `app(DefaultRoles::class)->grant([...])` in the module's service provider ([ADR 0039](decisions/0039-default-roles.md)).
5. Tests go in `Modules/{Name}/tests` (extend `Tests\TestCase`, use `Tests\Concerns\InteractsWithTenants`) and must include a cross-tenant isolation test.
6. Keep the module’s `description` and optional `sitemap` manifest metadata current; verify its card, links and connections in «نقشهٔ سامانه». New pages/modules are discovered automatically; see [System map maintenance](system-map.md).
7. Document the module in `docs/architecture.md` (module list) and, if it was ported, in `docs/legacy-lms.md` → Porting status.

Business features never go in `app/`; the core in `app/` is only for platform concerns used by every module.

## Independent modules ([ADR 0041](decisions/0041-independent-modules-per-feature-licensing.md))
Some clients pay per feature, so an installation must work with any module disabled.
- A module uses only the core in `app/` and its own code. No `use Modules\Other\…`, no foreign keys to another module's tables, no other module's permissions, routes or pages.
- To work with another module, use a core hook (an interface or registry in `app/`, an event, `ModelRelationManagers`) or a hook owned by the module being extended. When the other module is disabled, the hook is simply not registered and nothing breaks.
- A real dependency (a module that only makes sense on top of another, like School on Class) is the exception: discuss it with the user, declare it in `module.json` (`requires`) and in `architecture.md`.
- Cross-module features (tutorial missions, default-role grants, tabs, workflow steps) check `Module::isEnabled('Name')` and are left out otherwise.
- Tests that need another module skip when it is disabled; core tests assume no module.
- **Before a module or cross-module feature is done,** disable each module it touches (`php artisan module:disable Name`) and run the remaining tests and a page load, then enable it again.

## Tenancy rules (see [ADR 0002](decisions/0002-tenancy-model.md))
- A model whose rows belong to one tenant **must** `use BelongsToTenant`, and its table needs a `tenant_id` foreign key to `tenants`.
- Never bypass the scope silently. `withoutTenantScope()` is only for code that has checked the user may see every tenant.
- Background work for one tenant runs inside `$tenant->execute(fn () => …)`.
- Never hard-code school-only concepts. Make them optional or configurable.
- **Tenant-independent admin pages ([ADR 0033](decisions/0033-tenant-independent-panel-pages.md)):** determine whether an admin page's data depends on the current tenant and which label its tenant menu should show. [IndependentOfTenant](../app/Filament/Support/IndependentOfTenant.php) gives the trigger the label «مستقل از شعبه» while retaining tenant switching. Mark the resource once when all its pages use that label, or mark the relevant pages individually. Tenant-dependent resources and head-office lists such as document types display the current tenant name. Verify the menu on the affected pages and on a tenant-dependent page. Filament's `isScopedToTenant = false` also applies to tenant-owned resources that use our own scopes.

## Testing
- PHPUnit; tests live in `tests/Feature`, `tests/Unit` and `Modules/{Name}/tests`.
- **Which tests to run ([ADR 0059](decisions/0059-running-tests.md)):**
  - For small appearance-only changes, check the affected UI once in the browser. Run a build when needed to see the change or a targeted test if it covers the result.
  - For behavior changes, run only the affected tests while working. Use `php artisan test --compact Modules/{Name}/tests`, a file, or `--filter`. Include `Modules/Tutorial/tests` for changes to the Tutorial module itself.
  - Run the whole suite once at the end for changes to shared infrastructure (such as test helpers, config or core hooks) or behavior across modules. A commit alone does not require the whole suite.
- The whole suite runs in parallel with `php artisan test --parallel --processes=8` (`brianium/paratest`). More processes gave no real gain on the dev machine. Each process gets its own database (`testing_test_1`, `testing_test_2`, …, created and migrated automatically). Single files or `--filter` runs stay sequential.
- Before adding expensive work to a `setUp()`, check its cost: it is paid once per test. A slow helper or service used in `setUp()` is usually better fixed at its source.
- Tests run on PostgreSQL, in the `testing` database of the `pgsql` container (`phpunit.xml`), with `RefreshDatabase`. The database is created by `docker/pgsql/create-testing-database.sql` when the volume is first initialised; on an existing volume, create it with `CREATE DATABASE testing`.
- Tenancy helpers: `Tests\Concerns\InteractsWithTenants` (`grantRole()`, `makeStaff()`). `Tests\Fixtures\TenantNote` is a minimal tenant-owned model.
- Every tenant-owned feature gets a test that another tenant's rows are invisible.

## Git
- Default branch: `main`. _(TODO: branch naming for features.)_
- Commit messages: [Conventional Commits](https://www.conventionalcommits.org/) in English, e.g. `feat(school): add classroom resource`, `docs: record tenancy ADR`, `chore: add docker compose`.
- Agents leave small edits uncommitted until related changes form a meaningful, verified batch or the user asks for a commit. They commit substantial finished work and ready batches on `main` without asking and tell the user what they committed. Unrelated edits stay separate. Agents don't push unless asked.
