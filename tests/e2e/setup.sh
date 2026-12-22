#!/usr/bin/env bash
#
# Builds a throwaway WordPress + WooCommerce store for the browser tests.
#
#   bash tests/e2e/setup.sh <empty-dir>      then      node tests/e2e/run.mjs <same-dir>
#
# Needs PHP 8.1+ with pdo_sqlite, git, curl and unzip. No database server: WordPress runs on
# SQLite. Everything is downloaded from the official GitHub repositories. Never point it at a
# real site — it installs a new one.

set -euo pipefail

DIR="${1:?Usage: setup.sh <empty-dir>}"
WP_VERSION="${WP_VERSION:-7.2}"
WC_VERSION="${WC_VERSION:-11.4.1}"
SQLITE_VERSION="${SQLITE_VERSION:-v3.2.1}"
PORT="${PORT:-8899}"
PLUGIN="$( cd "$( dirname "${BASH_SOURCE[0]}" )/../.." && pwd )"

mkdir -p "${DIR}"
DIR="$( cd "${DIR}" && pwd )"

if [ -n "$( ls -A "${DIR}" )" ]; then
	echo "${DIR} is not empty. Choose a new directory." >&2
	exit 1
fi

cd "${DIR}"
curl -fsSL -o wp-cli.phar https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar &
curl -fsSL -o wc.zip "https://github.com/woocommerce/woocommerce/releases/download/${WC_VERSION}/woocommerce.zip" &
curl -fsSL -o sqlite.zip "https://github.com/WordPress/sqlite-database-integration/releases/download/${SQLITE_VERSION}/plugin-sqlite-database-integration.zip" &
git clone -q --depth 1 --branch "${WP_VERSION}" https://github.com/WordPress/WordPress.git site &
wait

PLUGINS="${DIR}/site/wp-content/plugins"
unzip -q wc.zip -d "${PLUGINS}"
unzip -q sqlite.zip -d "${PLUGINS}"
ln -s "${PLUGIN}" "${PLUGINS}/kanzoo-commerce-pages"

SQLITE="plugin-sqlite-database-integration"
sed "s|{SQLITE_IMPLEMENTATION_FOLDER_PATH}|${PLUGINS}/${SQLITE}|; s|{SQLITE_PLUGIN}|${SQLITE}/load.php|" \
	"${PLUGINS}/${SQLITE}/db.copy" > site/wp-content/db.php

cat > wp <<EOF
#!/usr/bin/env bash
exec php -d memory_limit=768M -d error_reporting=22527 -d display_errors=stderr "${DIR}/wp-cli.phar" --allow-root --path="${DIR}/site" "\$@"
EOF
chmod +x wp

./wp config create --dbname=wp --dbuser=x --dbpass=x --skip-check --extra-php >/dev/null 2>&1 <<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
PHP
./wp core install --url="http://127.0.0.1:${PORT}" --title="Test Store" --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email >/dev/null 2>&1
# From the command line WordPress guesses a sub-directory address, so set the real one.
./wp option update siteurl "http://127.0.0.1:${PORT}" >/dev/null 2>&1
./wp option update home "http://127.0.0.1:${PORT}" >/dev/null 2>&1
./wp plugin activate woocommerce >/dev/null 2>&1
./wp plugin activate kanzoo-commerce-pages >/dev/null 2>&1
./wp eval-file "${PLUGIN}/tests/e2e/store.php" 2>/dev/null
./wp rewrite structure '/%postname%/' >/dev/null 2>&1
echo "Store ready in ${DIR}. Run: node tests/e2e/run.mjs ${DIR}"
