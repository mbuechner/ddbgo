<?php

/**
 * @file
 * Read-only checks for the Drupal CLI and nested PHP scripts.
 */

declare(strict_types=1);

$cli = require __DIR__ . '/cli-process.php';

if (($extra[0] ?? '') === 'nested') {
  $cli('updatedb:status', '--format=json')->mustRun();
  echo 'nested-ok';
  return;
}
if (($extra[0] ?? '') === 'arguments') {
  echo json_encode(array_slice($extra, 1), JSON_THROW_ON_ERROR);
  return;
}

$child = $cli('updatedb:status', '--format=json')->mustRun();
if (!is_array(json_decode($child->getOutput(), TRUE, 512, JSON_THROW_ON_ERROR))) {
  throw new RuntimeException('Unexpected update status output.');
}
echo "PASS: update status subprocess. No updates executed.\n";

$payload = ['argument with spaces', 'Status "probe"', 'C:\\fixtures\\status', '{"status":"ingested"}', '--option'];
$child = $cli('php:script', __FILE__, '--', 'arguments', ...$payload)->mustRun();
if (json_decode($child->getOutput(), TRUE, 512, JSON_THROW_ON_ERROR) !== $payload) {
  throw new RuntimeException('Arguments or JSON escapes changed.');
}
echo "PASS: subprocess arguments and JSON preserved.\n";

$child = $cli('php:script', __FILE__, 'nested')->mustRun();
if ($child->getOutput() !== 'nested-ok') {
  throw new RuntimeException('Nested subprocess failed.');
}
echo "PASS: nested subprocess.\n";

$child = $cli('php:eval', 'throw new \RuntimeException("Expected launcher test failure", 23);');
if ($child->run() !== 23) {
  throw new RuntimeException('Child exit code not preserved.');
}
echo "PASS: child exit code preserved.\n";

$child = $cli('php:eval', 'echo \Drupal::request()->getUri();')->mustRun();
if ($child->getOutput() !== Drupal::request()->getUri()) {
  throw new RuntimeException('Child site URL changed.');
}
echo "PASS: site URL preserved.\n";
