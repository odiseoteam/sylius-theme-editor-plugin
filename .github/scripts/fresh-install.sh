#!/usr/bin/env sh
#
# Installs this checkout on a clean Sylius-Standard, with Flex applying recipe/ and the assets of
# docs/installation.md, and asks for the editor.
#
#     DATABASE_URL=mysql://root@127.0.0.1/theme_editor_install .github/scripts/fresh-install.sh <work dir> [Sylius-Standard version]
#
# It empties that database. The work dir has to be empty.

set -eu

PLUGIN_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
WORK_DIR="${1:?Usage: fresh-install.sh <work dir> [Sylius-Standard version]}"
SYLIUS_VERSION="${2:-^2.0}"
ENDPOINT_PORT=8765
SHOP_PORT=8766
SHOP="http://127.0.0.1:$SHOP_PORT"
PACKAGE='odiseoteam/sylius-theme-editor-plugin'

mkdir -p "$WORK_DIR"
WORK_DIR="$(cd "$WORK_DIR" && pwd)"
PIDS=''
trap 'kill $PIDS 2>/dev/null || true' EXIT

fail() {
    echo "$1" >&2
    if [ -f "$WORK_DIR/server.log" ]; then tail -50 "$WORK_DIR/server.log" >&2; fi
    exit 1
}

# The status of a page, whose content is left in page.html.
get() {
    curl --silent --location --retry 10 --retry-connrefused --retry-delay 1 --cookie "$WORK_DIR/cookies" --cookie-jar "$WORK_DIR/cookies" --output "$WORK_DIR/page.html" --write-out '%{http_code}' "$@"
}

echo "== Serving the recipe of this checkout"
php "$PLUGIN_DIR/.github/scripts/flex-endpoint.php" "$WORK_DIR/flex"
php -S "127.0.0.1:$ENDPOINT_PORT" -t "$WORK_DIR/flex" >/dev/null 2>&1 &
PIDS="$!"

echo "== Creating a clean Sylius-Standard $SYLIUS_VERSION"
composer create-project sylius/sylius-standard "$WORK_DIR/app" "$SYLIUS_VERSION" --no-interaction --no-scripts --no-progress
cd "$WORK_DIR/app"

echo "== Requiring the plugin"
# Copied and not linked, as the package of a release is.
composer config repositories.odiseo-theme-editor "{\"type\": \"path\", \"url\": \"$PLUGIN_DIR\", \"options\": {\"symlink\": false}}"
composer config extra.symfony.allow-contrib true
# The local endpoint is plain http.
composer config secure-http false
SYMFONY_ENDPOINT="http://127.0.0.1:$ENDPOINT_PORT/index.json" composer require "$PACKAGE:*@dev" --no-interaction --no-scripts --no-progress

echo "== Checking what the recipe did"
grep -q 'Odiseo\\SyliusThemeEditorPlugin\\OdiseoSyliusThemeEditorPlugin::class' config/bundles.php || fail 'The bundle is not registered.'
test -f config/packages/odiseo_sylius_theme_editor_plugin.yaml || fail 'The configuration was not copied.'
test -f config/routes/odiseo_sylius_theme_editor_plugin.yaml || fail 'The routes were not copied.'

echo "== Checking the application"
# In a file and not only in the environment: the server of PHP may not pass it on, depending on its php.ini.
printf 'DATABASE_URL="%s"\n' "$DATABASE_URL" >.env.local
bin/console lint:container
bin/console doctrine:database:drop --if-exists --force --no-interaction
bin/console doctrine:database:create --no-interaction
bin/console doctrine:migrations:migrate --no-interaction
# Sylius-Standard's own plugins drift from their migrations: only the tables of this one are checked.
bin/console doctrine:schema:update --dump-sql >"$WORK_DIR/schema.sql"
if grep -i 'odiseo_theme_editor' "$WORK_DIR/schema.sql"; then
    fail "The migrations don't match the mapping."
fi
bin/console assets:install
test -f public/bundles/odiseosyliusthemeeditorplugin/fonts/lora/lora-latin.woff2 || fail 'The fonts were not published.'
bin/console sylius:fixtures:load --no-interaction

echo "== Building the assets as the guide says"
node "$PLUGIN_DIR/.github/scripts/apply-guide.mjs" "$WORK_DIR/app"
yarn install --force
yarn build
grep -rlq 'sylius-theme-editor-plugin-admin' public/build || fail 'The controller of the admin is not in the build.'
grep -rlq 'theme-editor-preview' public/build || fail 'The controller of the shop is not in the build.'

echo "== Asking for the editor"
php -S "127.0.0.1:$SHOP_PORT" -t public public/index.php >"$WORK_DIR/server.log" 2>&1 &
PIDS="$PIDS $!"
test "$(get "$SHOP/en_US/")" = 200 || fail 'The shop does not answer.'
test "$(get "$SHOP/admin/login")" = 200 || fail 'The admin does not answer.'
TOKEN="$(sed -n 's/.*name="_csrf_admin_security_token"[^>]*value="\([^"]*\)".*/\1/p' "$WORK_DIR/page.html" | head -1)"
get "$SHOP/admin/login-check" --data-urlencode '_username=sylius' --data-urlencode '_password=sylius' --data-urlencode "_csrf_admin_security_token=$TOKEN" >/dev/null
test "$(get "$SHOP/admin/theme-editor/home")" = 200 || fail 'The editor does not answer.'
grep -q 'data-controller="theme-editor"' "$WORK_DIR/page.html" || fail 'The editor did not open: is the administrator signed in?'
test "$(get "$SHOP/admin/theme-editor/home/state")" = 200 || fail 'The editor does not get its state.'
grep -q 'previewUrl' "$WORK_DIR/page.html" || fail 'The editor has nothing to preview.'

echo "== Fresh install OK"
