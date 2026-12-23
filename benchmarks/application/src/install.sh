#!/bin/sh
# Installs every engine with an autoloader that knows all its classes. An engine named kariricode@LABEL is a copy of
# kariricode with the code of packages/LABEL, so that nothing but that code differs. The Dockerfile runs this.
set -eu
cd "$(dirname "$0")/.."
php src/generate.php

for engine in by-hand kariricode symfony php-di nette laravel; do
    composer install --working-dir="engines/$engine" --no-dev --classmap-authoritative --ignore-platform-reqs --no-interaction --no-progress --quiet
done

for package in packages/*/; do
    label=$(basename "$package")
    engine=engines/kariricode

    if [ "$label" != checkout ]; then
        engine="engines/kariricode@$label"
        rm -rf "$engine"
        cp -R engines/kariricode "$engine"
    fi

    rm -rf "$engine/vendor/kariricode/dependency-injection/src"
    cp -R "$package/src" "$engine/vendor/kariricode/dependency-injection/src"
    composer dump-autoload --working-dir="$engine" --no-dev --classmap-authoritative --ignore-platform-reqs --quiet
done
