<?php

namespace Drupal\ddbgo_gin\EventSubscriber;

use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Config\ConfigImporterEvent;
use Drupal\ddbgo_gin\Status\StatusMigration;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Protects the legacy status field and prevents incomplete migrations.
 */
final class StatusImportSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly StatusMigration $migration,
  ) {}

  public static function getSubscribedEvents(): array {
    return [ConfigEvents::IMPORT_VALIDATE => 'validate'];
  }

  public function validate(ConfigImporterEvent $event): void {
    $importer = $event->getConfigImporter();
    if ($this->migration->isPending()) {
      $importer->logError('Complete the status migration with DDBgo v11.1.0 before importing configuration.');
    }
    foreach ($importer->getUnprocessedConfiguration('delete') as $name) {
      if ($name === 'field.storage.node.field_status' || preg_match('/^field\.field\.node\.(aggregator|bestand|kwe)\.field_status$/', $name)) {
        $importer->logError('The legacy status field is retained for recovery and must not be deleted.');
      }
    }
  }

}
