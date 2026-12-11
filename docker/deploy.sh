#!/bin/sh
set -eu

cd "$(dirname "$0")/.."

if [ "$#" -gt 1 ] || { [ "$#" -eq 1 ] && [ "$1" != '--initialize' ]; }; then
    printf '%s\n' 'Usage: docker/deploy.sh [--initialize]' >&2
    exit 2
fi

compose() {
    docker compose --env-file .env.production --project-name sarasystem-preview -f compose.prod.yaml "$@"
}

# Validate the complete file and check that this release is loaded before touching services.
compose config --quiet
images=$(compose config --images)
for image in $images; do
    docker image inspect "$image" >/dev/null
done
compose run --rm --no-deps --user root --entrypoint sh app -eu -c '
    test -f artisan && test -f vendor/autoload.php && test -f public/build/manifest.json
    install -d -m 755 -o www-data -g www-data storage/app storage/app/public storage/app/private \
        storage/framework storage/framework/cache storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs
'
compose up -d --wait --wait-timeout 90 pgsql
compose run --rm --no-deps --entrypoint php app artisan migrate --force --no-interaction

if [ "$#" -eq 1 ]; then
    compose run --rm --no-deps --entrypoint php app artisan db:seed --force --no-interaction
fi

compose up -d --no-deps app
compose up -d --no-deps --force-recreate --wait --wait-timeout 90 web
compose ps
