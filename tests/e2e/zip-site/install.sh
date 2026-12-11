#!/usr/bin/env bash
# Wipes the zip site, puts a YayLoyalty zip on it and seeds it. Partner plugins come from release/partners/, inactive.
#   tests/e2e/zip-site/install.sh <zip name in release/> [partner zip...]
set -euo pipefail
cd "$(dirname "$0")"
site() { ../node_modules/.bin/wp-env run cli "$@"; }
wp() { site wp "$@"; }

zip="$1"; shift
case "$zip" in *-lite-*) plugin=yayloyalty ;; *) plugin=yayloyalty-pro ;; esac

wp db reset --yes
site rm -rf wp-content/uploads/qa-mail wp-content/debug.log
wp core install --url=http://localhost:9290 --title='YayLoyalty zip site' --admin_user=admin --admin_password=password --admin_email=admin@example.com --skip-email
wp plugin delete yayloyalty yayloyalty-pro || true
wp theme activate "${THEME:-twentytwentyfive}"
wp plugin activate woocommerce
# The first command after WooCommerce's activation on an empty database exits before doing its work.
wp plugin list >/dev/null
site unzip -oq "wp-content/release-zips/$zip" -d wp-content/plugins
for partner in "$@"; do site unzip -oq "wp-content/release-zips/partners/$partner" -d wp-content/plugins; done
E2E_SITE_DIR=zip-site E2E_PLUGIN="$plugin" bash ../bin/setup-env.sh
