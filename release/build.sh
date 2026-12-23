#!/bin/sh
# Makes the archive of the version of this checkout: sh release/build.sh <empty folder>
# It needs PHP, Composer and Node, and a fresh clone: it installs the packages twice.
set -eu

out=$(cd "$1" && pwd)
cd "$(dirname "$0")/.."

if [ -e vendor ] || [ -e node_modules ] || [ -e public/build ]; then
    echo 'Run it in a fresh clone: it would replace vendor/, node_modules/ and public/build.' >&2
    exit 1
fi

# The modules of this repository are copied into vendor/, not linked.
export COMPOSER_MIRROR_PATH_REPOS=1

version=$(php -r 'require "app/Narvi.php"; echo App\Narvi::VERSION;')

# The build reads the routes, so it needs the PHP packages first.
composer install --no-interaction --prefer-dist
npm ci
NARVI_BUILD_DIRECTORY="build/$version" npm run build

php artisan narvi:modules
composer install --no-interaction --prefer-dist --no-dev --classmap-authoritative

php release/package.php "$out"
