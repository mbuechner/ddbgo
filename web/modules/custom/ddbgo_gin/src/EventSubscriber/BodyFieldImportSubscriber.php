<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\EventSubscriber;

use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Config\ConfigImporterEvent;
use Drupal\Core\Update\UpdateRegistry;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Prevents an import from uninstalling the old field provider prematurely.
 */
final class BodyFieldImportSubscriber implements EventSubscriberInterface {

  public function __construct(
    private readonly UpdateRegistry $postUpdates,
  ) {}

  public static function getSubscribedEvents(): array {
    return [ConfigEvents::IMPORT_VALIDATE => 'validate'];
  }

  public function validate(ConfigImporterEvent $event): void {
    $importer = $event->getConfigImporter();
    $comparer = $importer->getStorageComparer();
    $active = $comparer->getTargetStorage();
    $incoming = $comparer->getSourceStorage();
    // Also cover a failed update that already saved the new field types.
    $uninstall = isset($active->read('core.extension')['module']['text_with_summary'])
      && !isset($incoming->read('core.extension')['module']['text_with_summary']);
    $blocked = $uninstall && in_array(
      'ddbgo_gin_post_update_body_text_long',
      $this->postUpdates->getPendingUpdateFunctions(),
      TRUE,
    );
    foreach (['field.storage.node.body', 'field.storage.block_content.body'] as $name) {
      if (($active->read($name)['type'] ?? NULL) === 'text_with_summary'
        && ($uninstall || ($incoming->read($name)['type'] ?? NULL) === 'text_long')) {
        $blocked = TRUE;
      }
    }
    if ($blocked) {
      $importer->logError('Run updatedb to migrate the DDBgo body fields before importing configuration.');
    }
  }

}
