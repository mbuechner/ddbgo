<?php

/**
 * @file
 * Start a separate Drupal request for a CLI integration test.
 */

declare(strict_types=1);

use Symfony\Component\Process\Process;

/**
 * Uses the current PHP interpreter and passes arguments without a shell.
 */
return static function (string ...$arguments): Process {
  $project = dirname(DRUPAL_ROOT);
  return new Process([
    PHP_BINARY,
    $project . '/vendor/bin/dr',
    '--url=' . Drupal::request()->getUri(),
    ...$arguments,
  ], $project);
};
