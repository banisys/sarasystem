#!/bin/sh
set -eu

if [ "$#" -ne 1 ]; then
    printf '%s\n' 'Usage: docker/package-release.sh /absolute/path/to/release.tar.gz' >&2
    exit 2
fi
case "$1" in
    /*) output=$1 ;;
    *) printf '%s\n' 'Use an absolute output path.' >&2; exit 2 ;;
esac
test ! -e "$output"

cd "$(dirname "$0")/.."
project_dir=$(pwd)
workspace=$(mktemp -d)
trap 'rm -rf "$workspace"' EXIT

# Package committed source and build without loading the local environment.
git archive --output="$workspace/source.tar" HEAD
mkdir "$workspace/release"
tar -xf "$workspace/source.tar" -C "$workspace/release"
cp -R vendor "$workspace/release/vendor"

docker run --rm --network none --user "$(id -u):$(id -g)" --entrypoint sh \
    -e COMPOSER_DISABLE_NETWORK=1 -e COMPOSER_HOME=/tmp/composer \
    -e VITE_APP_NAME='مدرسهٔ تو' \
    -v "$workspace/release:/var/www/html" \
    -v "$project_dir/node_modules:/var/www/html/node_modules:ro" \
    -w /var/www/html sail-8.5/app -eu -c '
        composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
        npm run build -- --configLoader runner
        ln -s ../storage/app/public public/storage
    '

rm -rf "$workspace/release/storage"
mkdir "$workspace/release/storage"
tar -C "$workspace/release" -czf "$workspace/release.tar.gz" \
    app artisan bootstrap composer.json composer.lock config database lang Modules \
    modules_statuses.json public resources routes storage vendor
mv -n "$workspace/release.tar.gz" "$output"
test ! -e "$workspace/release.tar.gz"
printf 'Packaged %s at %s\n' "$(git rev-parse --short=12 HEAD)" "$output"
