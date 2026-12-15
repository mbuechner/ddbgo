#!/bin/sh
# Run only in a disposable DDBgo container. See drush/README.md.
set -eu

test "${DDBGO_BODY_TEST:-}" = 1
grep -q ' /var/www/html/web/sites/default tmpfs ' /proc/mounts
test ! -e .env
test ! -e web/sites/default/settings.php
cp web/core/assets/scaffold/files/default.settings.php web/sites/default/
cp web/core/assets/scaffold/files/default.services.yml web/sites/default/
dr install minimal --site-name=BodyProbe --no-interaction --quiet >/tmp/install.log
test "$(dr php:eval 'echo \Drupal::database()->driver();')" = sqlite
dr ex:install node,path,views,language,block_content,text_with_summary,ddbgo_gin --yes --no-interaction

fixture() {
  dr php:script ../drush/tests/body-migration.php -- "$1"
}

fixture setup
dr config:export --yes --no-interaction >/tmp/export.log
fixture prepare
export UPDATEDB_ON_STARTUP=yes CONFIG_IMPORT_ON_STARTUP=yes CACHEREBUILD_ON_STARTUP=yes
if drupal-maintenance >/tmp/rejected.log 2>&1 || ! grep -q 'Non-empty body_summary' /tmp/rejected.log; then
  cat /tmp/rejected.log
  exit 1
fi
if grep -q 'Importing Drupal configuration' /tmp/rejected.log; then
  exit 1
fi
if dr config:import --yes --no-interaction >/tmp/early.log 2>&1 || ! grep -q 'Run updatedb' /tmp/early.log; then
  cat /tmp/early.log
  exit 1
fi
fixture unblock
drupal-maintenance
fixture verify
drupal-maintenance
fixture write
