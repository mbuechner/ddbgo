#!/bin/sh
set -eu

dr=/var/www/html/vendor/bin/dr

if [ "${UPDATEDB_ON_STARTUP:-no}" = "yes" ]; then
  echo "Applying Drupal database updates..."
  "$dr" updatedb --no-interaction
fi

if [ "${CONFIG_IMPORT_ON_STARTUP:-no}" = "yes" ]; then
  echo "Importing Drupal configuration..."
  "$dr" config:import --yes --no-interaction
fi

if [ "${CACHEREBUILD_ON_STARTUP:-no}" = "yes" ]; then
  echo "Rebuilding Drupal caches..."
  "$dr" cache:rebuild --no-interaction
fi
