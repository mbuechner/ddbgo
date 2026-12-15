<?php

/**
 * This file is included very early. See autoload.files in composer.json and
 * https://getcomposer.org/doc/04-schema.md#files
 */

use Dotenv\Dotenv;

/**
 * Load any .env file. See /.env.example.
 *
 * The unsafe variant also populates getenv(), which Drupal settings use
 * on both Linux and Windows.
 */
$dotenv = Dotenv::createUnsafeImmutable(__DIR__);
$dotenv->safeLoad();

// Drupal's CLI reads DRUPAL_URI from the Symfony runtime context. Keep the
// previous Drush setting as a fallback for existing deployments and .env files.
if (PHP_SAPI === 'cli' && empty($_SERVER['DRUPAL_URI'])) {
  $_SERVER['DRUPAL_URI'] = getenv('DRUSH_OPTIONS_URI')
    ?: (PHP_OS_FAMILY === 'Windows' ? 'http://localhost:8888' : 'http://localhost');
}
