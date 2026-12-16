<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Status;

use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Field\FieldConfigInterface;
use Drupal\Core\Field\FieldStorageDefinitionInterface;

/**
 * Bundle-specific labels for the shared status and its optional comment.
 */
final class RecordStatus {

  public const FIELD = 'field_record_status';
  public const COMMENT = 'field_ablehnungsgrund';
  public const BUNDLES = ['aggregator', 'bestand', 'kwe'];

  /**
   * List field callback for both the select widget and entity validation.
   */
  public static function allowedValues(FieldStorageDefinitionInterface $definition, ?FieldableEntityInterface $entity, bool &$cacheable): array {
    if ($entity === NULL) {
      // Consumers without a specific record need the complete list of keys.
      return $definition->getSetting('allowed_values');
    }

    // Core's options cache distinguishes fields, but not individual bundles.
    $cacheable = FALSE;
    $field = $entity->getFieldDefinition($definition->getName());
    return $field instanceof FieldConfigInterface
      ? $field->getThirdPartySetting('ddbgo_gin', 'status_labels', [])
      : [];
  }

  /**
   * Retrieve the labels for the shared comment in forms and node displays.
   */
  public static function commentLabels(FieldableEntityInterface $entity): array {
    $field = $entity->getFieldDefinition(self::FIELD);
    return $field instanceof FieldConfigInterface
      ? $field->getThirdPartySetting('ddbgo_gin', 'comment_labels', [])
      : [];
  }

}
