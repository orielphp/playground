#!/bin/sh
# Swaps the registry copies of oriel/oriel and @orielphp/vue3 for relative symlinks to the sibling checkouts, and back.
# shortcut: a linked checkout's new dependencies and Composer autoload files entries are not picked up, release it or add a Composer path repository when you need them
set -eu
cd "$(dirname "$0")/.."

php=vendor/oriel/oriel
js=node_modules/@orielphp/vue3

fail() {
    echo "oriel-link: $1" >&2
    exit 1
}

mode() {
    if [ -L "$php" ] && [ -L "$js" ]; then
        echo linked
    elif [ -d "$php" ] && [ -d "$js" ] && [ ! -L "$php" ] && [ ! -L "$js" ]; then
        echo registry
    else
        echo broken
    fi
}

[ -d vendor ] && [ -d node_modules ] || fail 'run composer install and npm install first'

case "${1:-}" in
    link)
        [ -f ../oriel/composer.json ] || fail 'no core checkout at ../oriel'
        [ -f ../oriel-vue3/package.json ] || fail 'no renderer checkout at ../oriel-vue3'
        [ -f ../oriel-vue3/dist/index.js ] || fail 'the renderer has no dist, run npm install && npm run build in ../oriel-vue3'
        mkdir -p vendor/oriel node_modules/@orielphp
        # No trailing slash, so an existing link is removed and its target is left alone.
        rm -rf "$php" "$js"
        ln -s ../../../oriel "$php"
        ln -s ../../../oriel-vue3 "$js"
        # The optimized classmap still lists the registry copy's files.
        "${COMPOSER_BINARY:-composer}" dump-autoload --no-interaction
        want=linked
        ;;
    unlink)
        if [ -L "$php" ]; then rm "$php"; fi
        if [ -L "$js" ]; then rm "$js"; fi
        "${COMPOSER_BINARY:-composer}" reinstall oriel/oriel --no-interaction
        npm install --no-save
        want=registry
        ;;
    *)
        fail 'usage: oriel-link.sh link|unlink'
        ;;
esac

got=$(mode)
echo "oriel-link: the app is in $got mode"
[ "$got" = "$want" ] || exit 1
