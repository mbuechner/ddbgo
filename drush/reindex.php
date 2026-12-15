<?php

/**
 * @file
 * Reindex one Search API index without clearing existing search results.
 *
 * Run from the project directory with
 * php vendor/bin/dr php:script ../drush/reindex.php -- suche_kwe
 */

declare(strict_types=1);

use Drupal\search_api\Entity\Index;

if (count($extra) !== 1 || $extra[0] === '') {
  throw new InvalidArgumentException('Specify exactly one Search API index ID.');
}
$id = $extra[0];
$index = Index::load($id);
if (!$index || !$index->status() || $index->isReadOnly() || !$index->getServerInstance()->status()) {
  throw new RuntimeException("Index $id is missing, disabled or not writable.");
}
if (!Drupal::service('search_api.index_task_manager')->isTrackingComplete($index)) {
  throw new RuntimeException("Finish tracking items on $id before reindexing.");
}

$tracker = $index->getTrackerInstance();
$batchSize = (int) $index->getOption('cron_limit');
$index->reindex();
$remaining = $tracker->getRemainingItemsCount();
echo "$id: $remaining items queued.\n";
while ($remaining > 0) {
  $index->indexItems($batchSize > 0 ? $batchSize : 50);
  $next = $tracker->getRemainingItemsCount();
  if ($next >= $remaining) {
    throw new RuntimeException("Indexing stalled on $id with $next items left. Check the Search API logs.");
  }
  $remaining = $next;
}
echo "$id: indexing complete.\n";
