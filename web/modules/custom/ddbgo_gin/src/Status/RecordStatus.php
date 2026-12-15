<?php

namespace Drupal\ddbgo_gin\Status;

/**
 * Stable status values shared by the affected node types.
 */
final class RecordStatus {

  public const FIELD = 'field_record_status';
  public const BUNDLES = ['aggregator', 'bestand', 'kwe'];
  public const LABELS = [
    'rejected' => 'Abgelehnt',
    'in_progress' => 'In Bearbeitung',
    'ingested' => 'Ingestiert',
  ];

}
