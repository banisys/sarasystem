#!/bin/sh
set -eu

cd "$(dirname "$0")/.."

if [ "$#" -gt 1 ] || { [ "$#" -eq 1 ] && [ "$1" != '--initialize' ] && [ "$1" != '--release' ]; }; then
    printf '%s\n' 'Usage: docker/deploy.sh [--initialize | --release]' >&2
    exit 2
fi

exec 9>.deploy.lock
flock -x 9

release=''
stage=''
env_file=''
trap '
    if [ -n "$stage" ]; then rm -rf "$stage"; fi
    if [ -n "$env_file" ]; then rm -f "$env_file"; fi
' EXIT

compose() {
    docker compose --env-file .env.production --project-name sarasystem-preview -f compose.prod.yaml "$@"
}

if [ "$#" -eq 0 ] && [ -d .git ]; then
    if [ "$(git branch --show-current)" != main ] || [ -n "$(git status --porcelain --untracked-files=no)" ]; then
        printf '%s\n' 'Deploy from a clean main branch.' >&2
        exit 1
    fi
    GIT_TERMINAL_PROMPT=0 git fetch origin main
    commit=$(git rev-parse FETCH_HEAD)
    if ! git merge-base --is-ancestor HEAD "$commit"; then
        printf '%s\n' 'The server checkout cannot fast-forward to origin/main.' >&2
        exit 1
    fi
    release=$(git rev-parse --short=12 "$commit")

    if [ ! -d "releases/$release" ]; then
        mkdir -p releases .deploy-cache/composer .deploy-cache/npm
        stage=$(mktemp -d "$PWD/releases/.build.XXXXXXXX")
        mkdir "$stage/source"
        git archive --output="$stage/source.tar" "$commit"
        tar -xf "$stage/source.tar" -C "$stage/source"

        php_image=$(compose config --format json | python3 -c 'import json, sys; print(json.load(sys.stdin)["services"]["app"]["image"])')
        docker run --rm --pull=never --user "$(id -u):$(id -g)" --entrypoint composer \
            -e COMPOSER_HOME=/tmp/composer -e COMPOSER_CACHE_DIR=/cache \
            -v "$stage/source:/build" -v "$PWD/.deploy-cache/composer:/cache" -w /build \
            "$php_image" install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader
        docker run --rm --pull=never --user "$(id -u):$(id -g)" --entrypoint sh \
            -e npm_config_cache=/cache -e VITE_APP_NAME='مدرسهٔ تو' \
            -v "$stage/source:/build" -v "$PWD/.deploy-cache/npm:/cache" -w /build \
            node:22-bookworm-slim -eu -c 'npm ci --no-audit --no-fund && npm run build -- --configLoader runner'
        ln -s ../storage/app/public "$stage/source/public/storage"
        test -f "$stage/source/vendor/autoload.php"
        test -f "$stage/source/public/build/manifest.json"
        rm -rf "$stage/source/node_modules"
        chmod 755 "$stage/source"
        mv "$stage/source" "releases/$release"
    fi

    git merge --ff-only --no-overwrite-ignore "$commit"
    grep -q '^APP_RELEASE=' .env.production
    env_file=$(mktemp .env.production.XXXXXXXX)
    sed "s/^APP_RELEASE=.*/APP_RELEASE=$release/" .env.production > "$env_file"
    export APP_RELEASE="$release"
fi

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

if [ "${1:-}" = '--initialize' ]; then
    compose run --rm --no-deps --entrypoint php app artisan db:seed --force --no-interaction
fi

compose up -d --no-deps app
compose up -d --no-deps --force-recreate --wait --wait-timeout 90 web
if [ -n "$env_file" ]; then
    mv "$env_file" .env.production
    env_file=''
fi
compose ps
