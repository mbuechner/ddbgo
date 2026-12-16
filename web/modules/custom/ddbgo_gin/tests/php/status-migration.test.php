<?php

/**
 * @file
 * Run through php vendor/bin/dr php:script. Only in-memory state and schema are modified.
 */

use Drupal\Core\Cache\MemoryBackend;
use Drupal\Core\Config\ConfigImporter;
use Drupal\Core\Config\ConfigImporterEvent;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\KeyValueStore\KeyValueMemoryFactory;
use Drupal\Core\Lock\NullLockBackend;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\State\State;
use Drupal\Core\Update\UpdateHookRegistry;
use Drupal\ddbgo_gin\EventSubscriber\StatusImportSubscriber;
use Drupal\ddbgo_gin\Hook\StatusHooks;
use Drupal\ddbgo_gin\Status\RecordStatus;
use Drupal\ddbgo_gin\Status\StatusMigration;
use Drupal\node\Entity\Node;

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
  if (!$ok) {
    throw new RuntimeException($message);
  }
  $checks++;
};

Drupal::moduleHandler()->loadInclude('ddbgo_gin', 'install');
$check(ddbgo_gin_update_last_removed() === 11002, 'Older schemas need an intermediate release');
$memory = new KeyValueMemoryFactory();
$state = new State($memory, new MemoryBackend(Drupal::service('datetime.time')), new NullLockBackend());
$updates = new UpdateHookRegistry(['ddbgo_gin' => TRUE], $memory);
$migration = new StatusMigration($state, $updates);
$subscriber = new StatusImportSubscriber($migration);
$validate = static function (array $deletions = []) use ($subscriber): array {
  $importer = new class($deletions) extends ConfigImporter {
    public function __construct(protected readonly array $deletions) {}
    public function getUnprocessedConfiguration($op, $collection = '') {
      return $op === 'delete' ? $this->deletions : [];
    }
  };
  $subscriber->validate(new ConfigImporterEvent($importer));
  return $importer->getErrors();
};

$hooks = new StatusHooks(Drupal::service('extension.list.module'), $migration, $state);
$updates->setInstalledVersion('ddbgo_gin', 11001);
$check($hooks->updateRequirements()['ddbgo_gin']['severity'] === RequirementSeverity::Error, 'Old schemas cannot skip migration');
$check(str_contains(implode(' ', $validate()), 'v11.1.0'), 'Imports on old schemas point to the migration release');

$updates->setInstalledVersion('ddbgo_gin', 11002);
$check($validate() === [], 'Fresh installs need no migration markers');
$state->set('ddbgo_gin.status_migrating', TRUE);
$state->set('ddbgo_gin.status_active', TRUE);
$check($hooks->updateRequirements()['ddbgo_gin']['severity'] === RequirementSeverity::Error, 'Reindexing must finish before upgrading');
$check(str_contains(implode(' ', $validate()), 'v11.1.0'), 'Unfinished migration blocks import even after activation');
foreach (RecordStatus::BUNDLES as $bundle) {
  try {
    $hooks->protectNodeWrites(Node::create(['type' => $bundle]));
    throw new RuntimeException('Expected write lock');
  }
  catch (RuntimeException $e) {
    $check(str_contains($e->getMessage(), 'v11.1.0'), 'Interrupted migration retains write lock');
  }
}

$state->delete('ddbgo_gin.status_migrating');
$check($hooks->updateRequirements() === [] && $validate() === [], 'Finished migration permits updates and imports');
$check($hooks->runtimeRequirements()['ddbgo_gin']['severity'] === RequirementSeverity::Info, 'Status report uses the severity enum');
$check(count($validate(['field.storage.node.field_status', 'field.field.node.kwe.field_status'])) === 2, 'Legacy field data remains protected');

$storage_data = \Symfony\Component\Yaml\Yaml::parseFile(DRUPAL_ROOT . '/../config/sync/field.storage.node.field_record_status.yml');
$storage_data['settings'] = \Drupal\options\Plugin\Field\FieldType\ListStringItem::storageSettingsFromConfigData($storage_data['settings']);
$storage = \Drupal\field\Entity\FieldStorageConfig::create($storage_data);
$callback = $storage->getSetting('allowed_values_function');
$check(is_callable($callback), 'The configured options callback is available');
$cacheable = TRUE;
$keys = array_keys($callback($storage, NULL, $cacheable));
$check($keys === ['rejected', 'in_progress', 'ingested', 'administrative_unit'], 'Preserve all stored keys and add the KWE status');
$handler = Drupal::service('plugin.manager.conditional_fields_handlers')->createInstance('states_handler_options_select');
foreach (RecordStatus::BUNDLES as $bundle) {
  $config = \Symfony\Component\Yaml\Yaml::parseFile(DRUPAL_ROOT . '/../config/sync/core.entity_form_display.node.' . $bundle . '.default.yml');
  $check($config['content'][RecordStatus::FIELD]['type'] === 'options_select' && $config['hidden']['field_status'], 'Native status widget replaces color widget');
  $field = \Symfony\Component\Yaml\Yaml::parseFile(DRUPAL_ROOT . '/../config/sync/field.field.node.' . $bundle . '.field_record_status.yml');
  $settings = $field['third_party_settings']['ddbgo_gin'];
  $labels = $settings['status_labels'];
  $check(array_keys($labels) === ($bundle === 'kwe' ? $keys : array_slice($keys, 0, 3)), "Bundle-specific options for $bundle");
  $dependency = reset($config['content'][RecordStatus::COMMENT]['third_party_settings']['conditional_fields']);
  $options = $dependency['settings'] + ['field_cardinality' => 1];
  $options['selector'] = '[name="field_record_status"]';
  $states = $handler->statesHandler(['#key_column' => 'value', '#multiple' => FALSE], [], $options);
  $check($dependency['dependee'] === RecordStatus::FIELD && !$options['reset'], "Preserve the comment when changing status for $bundle");
  $conditions = $states['visible'][$options['selector']];
  $values = isset($conditions['value']) ? [$conditions['value']] : array_column($conditions, 'value');
  $check($values === array_keys($settings['comment_labels']), "Conditional Fields and display labels agree for $bundle");
  foreach ($labels as $key => $label) {
    $html = Drupal::service('renderer')->executeInRenderContext(new RenderContext(), static fn () => Drupal::service('twig')->render('@ddbgo_gin/ddbgo-record-status-plain.html.twig', ['status' => $key, 'label' => $label]));
    $check(str_contains($html, $label) && str_contains($html, 'aria-hidden="true"'), 'Status text visible, color decoration hidden from screen readers');
    $check(!str_contains($html, 'title='), 'Status has no native hover hint');
  }
}
foreach (['aggregator', 'bestand', 'suche_kwe'] as $id) {
  $index = \Symfony\Component\Yaml\Yaml::parseFile(DRUPAL_ROOT . '/../config/sync/search_api.index.' . $id . '.yml');
  $check($index['field_settings']['field_status']['property_path'] === RecordStatus::FIELD, 'Search field ID retained with new source');
  if ($id === 'bestand') {
    $check($index['field_settings']['field_status_kwe']['property_path'] === 'field_kwe:entity:' . RecordStatus::FIELD, 'Related KWE status uses new source');
  }
}
$view_count = 0;
foreach (glob(DRUPAL_ROOT . '/../config/sync/views.view.*.yml') as $file) {
  $view = \Symfony\Component\Yaml\Yaml::parseFile($file);
  $affected = FALSE;
  foreach ($view['display'] as $display) {
    foreach ($display['display_options']['fields'] ?? [] as $field) {
      if (($field['type'] ?? '') === 'ddbgo_record_status') {
        $affected = TRUE;
        $check($field['click_sort_column'] === 'value', 'Status sorting uses list value column');
        $check($field['plugin_id'] === 'search_api_field' || ($field['table'] === 'node__field_record_status' && $field['field'] === RecordStatus::FIELD), 'Native Views handlers use new storage');
      }
    }
  }
  $view_count += (int) $affected;
}
$check($view_count === 9, 'All nine affected Views use shared status formatter');

echo "PASS: $checks status migration, configuration and Twig checks. Live content unchanged.\n";
