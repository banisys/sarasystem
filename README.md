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

## IP preview deployment

### Deploy from the server checkout

The preview host uses a clean `main` checkout in `/var/www/madreseyeto` with [banisys/sarasystem](https://github.com/banisys/sarasystem) as its Git remote. The host needs Docker Compose, Git, Python 3, `flock`, and the cached runtime images from [the production environment example](.env.production.example), PostgreSQL 17 Alpine, and `node:22-bookworm-slim`. Builds need access to the Composer and npm package sources.

```bash
cd /var/www/madreseyeto
docker/deploy.sh
```

The script fetches `origin/main`, builds a release from that commit with the lockfiles, and fast-forwards the checkout. Runtime code and generated assets live in `releases/<commit>`. The script runs pending migrations, checks the web service, and saves the active release in the private `.env.production` file. PostgreSQL and uploads live in the existing Compose volumes.

### Deploy a packaged release

Install dependencies from the lockfiles using the local setup above. Package the current commit with the local Sail runtime.

```
release=$(git rev-parse --short=12 HEAD)
docker/package-release.sh "/tmp/sarasystem-preview-$release.tar.gz"
```

On the preview host, extract the package under the deployment directory as `releases/<release>`. The directory needs to be readable by the PHP-FPM and Nginx container users. The deployment directory also contains `compose.prod.yaml`, `docker/deploy.sh`, `docker/nginx-preview.conf` and both PHP configuration files under `docker/php`.

For the first deployment, create a private `.env.production` from [the example](.env.production.example). Set a unique Laravel key and database password, the bind IP and HTTP port, and tags for the preloaded runtime images. The PHP image needs PHP-FPM, the extensions required by Composer, and PDO PostgreSQL. Reuse the same key and database password on later releases.

Set `APP_RELEASE` to the extracted directory name and run `docker/deploy.sh --initialize` on a fresh database. The production seeder creates the head-office branch and its roles. For subsequent packaged releases, update `APP_RELEASE` and run `docker/deploy.sh --release`.

### Public IP site view with copied data

Bind the main preview to `127.0.0.1` and use SSH forwarding to reach signed-in routes. The optional [IP view](compose.ip-view.yaml) serves the homepage, course catalog, and public form views at the server’s external IP. Place `docker/nginx-ip-view.conf` and `compose.ip-view.yaml` on the preview host. Create `docker/nginx-ip-view-access.conf` with `allow all;`, and add branch homepages and published custom paths to `docker/nginx-ip-view-site-routes.conf` as Nginx map entries such as `/north 1;`. Use a map pattern such as `~^/north/courses(/[0-9]+)?/?$ 1;` for branch course URLs. Create an empty map file if there are no additional routes. Then start the view service.

```bash
IP_VIEW_BIND_IP=203.0.113.10 docker compose --env-file .env.production \
    -p sarasystem-preview -f compose.prod.yaml -f compose.ip-view.yaml up -d --no-deps ip-view
```

See [ADR 0224](docs/decisions/0224-public-ip-site-browsing.md).

### HTTPS preview

For interactive access, configure the host’s virtual host to terminate HTTPS and proxy to the loopback preview. Set `APP_URL` to the HTTPS URL and `SESSION_SECURE_COOKIE=true`. Forward the original host, HTTPS scheme, and verified client IP. Add the Docker bridge gateway as a trusted peer in a deployment-specific configuration under `docker/nginx-preview-proxy/`. The Compose file mounts that directory into Nginx.

The live preview deploys from `/var/www/madreseyeto` and is publicly accessible at `https://demo.madreseyeto.ir`. The app's port 8053 listens on loopback only. The dedicated certificate renewal job validates and reloads host Nginx after renewals. See [ADR 0225](docs/decisions/0225-https-platform-preview.md).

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
