<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Update;

use Drupal\Core\Utility\UpdateException;
use Drupal\field\Entity\FieldStorageConfig;

/**
 * One-time conversion of the two DDBgo body fields on Drupal 11.5.
 *
 * The target schema differs only by one nullable column. Keep the existing
 * tables, field UUIDs, translations and revisions instead of resaving content.
 */
final class BodyFieldMigration {

  private const BUNDLES = ['node' => 'page', 'block_content' => 'basic'];

  /**
   * Check both fields before writing anything. A retry may find a mixture of
   * old and new definitions because MySQL implicitly commits schema changes.
   */
  public function run(): void {
    $db = \Drupal::database();
    $manager = \Drupal::entityDefinitionUpdateManager();
    $changes = $this->configurationChanges();
    $definitions = [];
    $snapshots = [];

    foreach (array_keys(self::BUNDLES) as $type) {
      $name = "field.storage.$type.body";
      $data = $changes[$name] ?? \Drupal::service('config.storage')->read($name);
      $original = $manager->getFieldStorageDefinition('body', $type);
      if (!$data && !$original) {
        continue;
      }
      if (!$original instanceof FieldStorageConfig || ($data['type'] ?? NULL) !== 'text_long'
        || ($data['module'] ?? NULL) !== 'text' || ($data['entity_type'] ?? NULL) !== $type
        || ($data['field_name'] ?? NULL) !== 'body' || $original->isDeleted()
        || !in_array($original->getType(), ['text_with_summary', 'text_long'], TRUE)
        || $original->hasCustomStorage() || $original->uuid() !== ($data['uuid'] ?? NULL)) {
        throw new UpdateException("Unexpected field storage for $type.body. Check the installed schema.");
      }

      $new = new FieldStorageConfig($data);
      $expected = $original->getSchema();
      unset($expected['columns']['summary']);
      if ($new->getSchema() != $expected) {
        throw new UpdateException("Incompatible columns or indexes for $type.body.");
      }

      $storage = \Drupal::entityTypeManager()->getStorage($type);
      $mapping = $storage->getTableMapping();
      $tables = [
        $mapping->getDedicatedDataTableName($original),
        $mapping->getDedicatedRevisionTableName($original),
      ];
      $rows = 0;
      foreach ($tables as $table) {
        foreach (array_keys($original->getColumns()) as $column) {
          if (!$db->schema()->fieldExists($table, $mapping->getFieldColumnName($original, $column))) {
            throw new UpdateException("Missing body column $column in $table.");
          }
        }
        $snapshots[$table] = $this->snapshot($table);
        $rows += $snapshots[$table]['count'];
      }

      if ($original->getType() === 'text_with_summary' || $original->getSetting('column_changes_handled')) {
        // Core recreates both tables if countFieldData() sees no revision
        // data. Never take that path if either table actually contains rows.
        if ($rows && !$storage->countFieldData($original, TRUE)) {
          throw new UpdateException("Inconsistent revision storage for $type.body.");
        }
        $definitions[$type] = $new;
      }
    }

    foreach ($definitions as $definition) {
      // Core checks the old revision columns here, so they must still exist.
      // Let Drupal record the new SQL schema without rebuilding populated
      // tables. The override must never survive in the installed definition.
      $transition = clone $definition;
      $transition->setSetting('column_changes_handled', TRUE);
      $manager->updateFieldStorageDefinition($transition);
      \Drupal::service('entity.last_installed_schema.repository')->setLastInstalledFieldStorageDefinition($definition);
    }

    // Ordinary FieldStorageConfig::save() forbids changing the field type.
    // The schema transition above handles that part of the update explicitly.
    foreach ($changes as $name => $data) {
      \Drupal::configFactory()->getEditable($name)->setData($data)->save(TRUE);
    }
    foreach (['field_storage_config', 'field_config', 'entity_form_display', 'entity_view_display'] as $type) {
      \Drupal::entityTypeManager()->getStorage($type)->resetCache();
    }
    \Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();

    foreach ($snapshots as $table => $before) {
      if ($db->schema()->fieldExists($table, 'body_summary')) {
        // Also checks for values written since preflight.
        if ($this->snapshot($table) !== $before || !$db->schema()->dropField($table, 'body_summary')) {
          throw new UpdateException("Could not safely remove the empty summary column in $table.");
        }
      }
      if ($this->snapshot($table) !== $before) {
        throw new UpdateException("Body data changed in $table. Stop deployment and verify the backup.");
      }
    }
  }

  /**
   * Fingerprint every retained column in primary key order without logging it.
   */
  private function snapshot(string $table): array {
    $query = \Drupal::database()->select($table, 'b')->fields('b');
    foreach (['entity_id', 'revision_id', 'deleted', 'langcode', 'delta'] as $column) {
      $query->orderBy($column);
    }
    $hash = hash_init('sha256');
    $count = 0;
    foreach ($query->execute() as $row) {
      $values = (array) $row;
      if (($values['body_summary'] ?? '') !== '') {
        throw new UpdateException(sprintf(
          'Non-empty body_summary in %s (entity %s, revision %s, language %s, delta %s). Preserve summaries before retrying updatedb.',
          $table, $row->entity_id, $row->revision_id, $row->langcode, $row->delta,
        ));
      }
      unset($values['body_summary']);
      ksort($values);
      hash_update($hash, serialize($values));
      $count++;
    }
    return ['count' => $count, 'hash' => hash_final($hash)];
  }

  /**
   * Prepare only the affected config keys, preserving site-specific settings.
   */
  private function configurationChanges(): array {
    $storage = \Drupal::service('config.storage');
    $changes = [];
    $expected = [];
    foreach (self::BUNDLES as $type => $bundle) {
      $expected["field.storage.$type.body"] = 'storage';
      $expected["field.field.$type.$bundle.body"] = 'field';
      $expected["core.entity_form_display.$type.$bundle.default"] = 'widget';
    }
    $expected['core.entity_view_display.node.page.search_result'] = 'formatter';

    foreach (array_chunk($storage->listAll(), 100) as $names) {
      foreach ($storage->readMultiple($names) as $name => $data) {
        $modules = (array) ($data['dependencies']['module'] ?? []);
        $plugin = $data['content']['body']['type'] ?? NULL;
        $role = match (TRUE) {
          ($data['type'] ?? NULL) === 'text_with_summary' => 'storage',
          ($data['field_type'] ?? NULL) === 'text_with_summary' => 'field',
          $plugin === 'text_textarea_with_summary' => 'widget',
          $plugin === 'text_summary_or_trimmed' => 'formatter',
          default => NULL,
        };
        $depends = in_array('text_with_summary', $modules, TRUE);
        if (!$role && !$depends) {
          continue;
        }
        if (!$role || $role !== ($expected[$name] ?? NULL)) {
          throw new UpdateException("Unexpected text_with_summary dependency in $name. Check it before retrying updatedb.");
        }

        switch ($role) {
          case 'storage':
            $data['type'] = 'text_long';
            $data['module'] = 'text';
            break;

          case 'field':
            $data['field_type'] = 'text_long';
            unset($data['settings']['display_summary'], $data['settings']['required_summary']);
            foreach ($data['default_value'] ?? [] as $delta => $item) {
              if (($item['summary'] ?? '') !== '') {
                throw new UpdateException("Non-empty default summary in $name.");
              }
              unset($data['default_value'][$delta]['summary']);
            }
            break;

          case 'widget':
            $data['content']['body']['type'] = 'text_textarea';
            unset($data['content']['body']['settings']['summary_rows'], $data['content']['body']['settings']['show_summary']);
            break;

          case 'formatter':
            $data['content']['body']['type'] = 'text_trimmed';
            break;
        }

        if ($depends) {
          $modules = array_diff($modules, ['text_with_summary']);
          $modules[] = 'text';
          $modules = array_unique($modules);
          sort($modules);
          $data['dependencies']['module'] = $modules;
        }
        $changes[$name] = $data;
      }
    }
    return $changes;
  }

}
