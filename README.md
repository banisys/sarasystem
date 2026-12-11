# madreseyeto

Madreseyeto is a Persian-first education management platform for school networks, language institutes, and organizations that train their staff. It combines a learning management system (LMS), training management system (TMS), and student information system (SIS). One installation serves one organization. Its branches or departments share a PostgreSQL database, with branch-scoped records and role assignments.

This checkout uses «مدرسهٔ تو» as its default display name. Set `APP_NAME` in `.env` to customize the name displayed by an installation.

## Features

- **Learning** — Self-paced courses, lesson content, progress tracking, and online exams.
- **Training operations** — Learner admission, class schedules, session attendance, homework, and gradebooks.
- **School records** — Grade levels, majors, curricula, academic-year records, promotion, and PDF report cards through the School module.
- **Administration** — Branch and role management, staff recruitment, configurable approval workflows, documents, and contracts.

The interface supports Persian right-to-left layouts and Jalali dates. The [architecture guide](docs/architecture.md) explains how the optional modules fit together.

## Local setup

Use Docker with the Compose plugin. The [Compose configuration](docker-compose.yml) expects the local `sail-8.5/app` image, which supplies PHP 8.5, Composer, and Node.js. The project reuses the image from the legacy LMS checkout. If the image is missing and that checkout has the Sail runtime installed, build it from the Madreseyeto directory:

```bash
docker build --build-arg WWWGROUP="$(id -g)" -t sail-8.5/app ../LMS/vendor/laravel/sail/runtimes/8.5
```

From a fresh Madreseyeto checkout, copy the environment file:

```bash
cp .env.example .env
```

On Linux, set `WWWUSER` in `.env` to your host user ID if it differs from `1000`. See the [development conventions](docs/conventions.md#working-environment) for Docker networking and registry access through the development VPN.

Install dependencies from the lockfiles, seed the database, and build the frontend:

```bash
docker compose run --rm -T laravel.test composer install --no-interaction
docker compose up -d laravel.test
docker compose exec -u sail laravel.test php artisan key:generate --no-interaction
docker compose exec -u sail laravel.test php artisan migrate --seed --no-interaction
docker compose exec -u sail laravel.test npm ci
docker compose exec -u sail laravel.test npm run build
docker compose up -d queue scheduler
```

The default app address is `http://localhost:8000`.

| Surface | Path |
| --- | --- |
| Public site | `/` |
| Sign-in | `/login` |
| Staff admin panel | `/cpadmin` |
| Learner, guardian, and instructor panel | `/profile/dashboard` |

With `APP_ENV=local`, the database seeder creates the `head-office` branch and a development-only administrator. Sign in with `admin@madreseyeto.test` and `password`, then open `/cpadmin`. The default SMS driver writes messages to `storage/logs/sms.log`.

## Development commands

Run these from the repository root with the app service running:

```bash
# Vite hot reload (port 5174 by default)
docker compose exec -u sail laravel.test npm run dev

# Targeted tests and formatting
docker compose exec -u sail laravel.test php artisan test --compact Modules/School/tests
docker compose exec -u sail laravel.test vendor/bin/pint --dirty
```

PostgreSQL provisions a separate `testing` database when it initializes a new volume. See [Testing](docs/conventions.md#testing) for the full suite and existing-volume setup.

## Repository guide

- [`app/`](app/) — Platform core, including identity, tenancy, and shared workflows.
- [`Modules/`](Modules/) — Business modules such as Class, Course, Exam, and School.
- [`resources/js/`](resources/js/) — Shared Inertia pages, layouts, and Vue components.
- [Architecture](docs/architecture.md) and [decision records](docs/decisions/) — System boundaries, module integration, and design rationale.
- [Project overview](docs/overview.md), [progress](docs/progress.md), and [conventions](docs/conventions.md) — Scope, current work, and development practices.
