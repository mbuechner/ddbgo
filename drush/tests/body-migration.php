<?php

/**
 * @file
 * Fixtures for body-migration.sh. Never run on a working site.
 */

declare(strict_types=1);

use Drupal\block_content\Entity\BlockContent;
use Drupal\block_content\Entity\BlockContentType;
use Drupal\Core\Config\FileStorage;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\Entity\EntityViewMode;
use Drupal\ddbgo_gin\Update\BodyFieldMigration;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

$db = Drupal::database();
if (getenv('DDBGO_BODY_TEST') !== '1' || $db->driver() !== 'sqlite' || Drupal::config('system.site')->get('name') !== 'BodyProbe') {
  throw new RuntimeException('Only run in a disposable BodyProbe site.');
}
$check = static function (bool $ok, string $message): void {
  if (!$ok) {
    throw new RuntimeException($message);
  }
};
$types = ['node' => 'page', 'block_content' => 'basic'];
$hook = 'ddbgo_gin_post_update_body_text_long';
$updates = Drupal::keyValue('post_update');
$active = Drupal::service('config.storage');
$sync = Drupal::service('config.storage.sync');
$names = ['core.entity_view_display.node.page.search_result'];
foreach ($types as $type => $bundle) {
  $names[] = "field.storage.$type.body";
  $names[] = "field.field.$type.$bundle.body";
  $names[] = "core.entity_form_display.$type.$bundle.default";
}

if ($extra[0] === 'setup') {
  ConfigurableLanguage::createFromLangcode('de')->save();
  FilterFormat::create(['format' => 'basic_html', 'name' => 'Basic HTML'])->save();
  NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
  BlockContentType::create(['id' => 'basic', 'label' => 'Block'])->save();
  foreach ($types as $type => $bundle) {
    $field = FieldStorageConfig::create([
      'field_name' => 'body',
      'entity_type' => $type,
      'type' => 'text_with_summary',
      'persist_with_no_fields' => TRUE,
      'translatable' => TRUE,
    ]);
    $field->save();
    FieldConfig::create([
      'field_storage' => $field,
      'bundle' => $bundle,
      'label' => 'Body',
      'translatable' => TRUE,
      'settings' => ['display_summary' => $type === 'node', 'allowed_formats' => ['basic_html']],
    ])->save();
    $display = EntityFormDisplay::load("$type.$bundle.default") ?? EntityFormDisplay::create([
      'targetEntityType' => $type, 'bundle' => $bundle, 'mode' => 'default',
    ]);
    $display->setComponent('body', ['type' => 'text_textarea_with_summary', 'settings' => ['rows' => 9]])->save();
    $data = $type === 'node' ? ['title' => 'Test page'] : ['info' => 'Test block'];
    $class = $type === 'node' ? Node::class : BlockContent::class;
    $entity = $class::create(['type' => $bundle, 'langcode' => 'en'] + $data);
    $entity->addTranslation('de', $data);
    foreach (['old', 'current'] as $label) {
      foreach (['en', 'de'] as $langcode) {
        $entity->getTranslation($langcode)->set('body', [
          'value' => "$label $type $langcode — ä <p>Body</p>",
          'format' => 'basic_html',
          'summary' => ($label === 'old' && $type === 'block_content' && $langcode === 'de') ? '0' : '',
        ]);
      }
      $entity->setNewRevision();
      $entity->save();
    }
  }
  if (!EntityViewMode::load('node.search_result')) {
    EntityViewMode::create(['id' => 'node.search_result', 'targetEntityType' => 'node', 'label' => 'Search result'])->save();
  }
  $display = EntityViewDisplay::load('node.page.search_result') ?? EntityViewDisplay::create([
    'targetEntityType' => 'node', 'bundle' => 'page', 'mode' => 'search_result',
  ]);
  $display->setComponent('body', ['type' => 'text_summary_or_trimmed', 'settings' => ['trim_length' => 300]])->save();

  // A fresh installation marks all post updates as completed.
  $updates->set('existing_updates', array_values(array_diff($updates->get('existing_updates'), [$hook])));
  echo "PASS: two translated revisions per entity created.\n";
}
elseif ($extra[0] === 'prepare') {
  // Use the real target config with the UUIDs of this temporary site.
  $project = new FileStorage(DRUPAL_ROOT . '/../config/sync');
  foreach ($names as $name) {
    $data = $project->read($name);
    $check($data && $active->read($name), "Missing config $name");
    $data['uuid'] = $active->read($name)['uuid'];
    $sync->write($name, $data);
  }
  $extensions = $sync->read('core.extension');
  $check(!isset($project->read('core.extension')['module']['text_with_summary']), 'Provider still in sync');
  unset($extensions['module']['text_with_summary']);
  $sync->write('core.extension', $extensions);
}
elseif ($extra[0] === 'unblock') {
  foreach (array_keys($types) as $type) {
    $check(FieldStorageConfig::loadByName($type, 'body')->getType() === 'text_with_summary', 'Preflight changed storage');
    foreach ([$type . '__body', $type . '_revision__body'] as $table) {
      $check($db->schema()->fieldExists($table, 'body_summary'), "Preflight changed $table");
    }
  }
  // Remove only the synthetic blocker from the old German block revision.
  $changed = $db->update('block_content_revision__body')->fields(['body_summary' => ''])
    ->condition('body_summary', '0')->condition('langcode', 'de')->execute();
  $check($changed === 1, 'Expected exactly one synthetic summary');
  echo "PASS: unsafe update and premature import rejected before changing either field.\n";
}
elseif ($extra[0] === 'verify') {
  $check(!Drupal::moduleHandler()->moduleExists('text_with_summary'), 'Provider still enabled');
  $check(in_array($hook, $updates->get('existing_updates'), TRUE), 'Post update not recorded');
  (new BodyFieldMigration())->run();
  foreach ($names as $name) {
    $check($active->read($name) == $sync->read($name), "Unexpected config drift in $name");
  }
  $changes = Drupal::entityDefinitionUpdateManager()->getChangeList();
  foreach (array_keys($types) as $type) {
    $storage = FieldStorageConfig::loadByName($type, 'body');
    $check($storage->getType() === 'text_long' && $storage->getTypeProvider() === 'text', 'Wrong storage type or provider');
    $last = Drupal::entityDefinitionUpdateManager()->getFieldStorageDefinition('body', $type);
    $check($last->getType() === 'text_long' && !$last->getSetting('column_changes_handled'), 'Incorrect installed definition');
    $check(!isset($changes[$type]['field_storage_definitions']['body']), 'Pending body schema updates');
    $table = $type . '_revision__body';
    $check(!$db->schema()->fieldExists($table, 'body_summary') && !$db->schema()->fieldExists($type . '__body', 'body_summary'), 'Summary column still present');
    $repo = Drupal::entityTypeManager()->getStorage($type);
    $vids = $db->select($table, 'b')->fields('b', ['revision_id'])->distinct()->orderBy('revision_id')->execute()->fetchCol();
    $check(count($vids) === 2, 'Incorrect number of revisions');
    foreach ($vids as $i => $vid) {
      $label = $i === 0 ? 'old' : 'current';
      $entity = $repo->loadRevision($vid);
      foreach (['en', 'de'] as $langcode) {
        $body = $entity->getTranslation($langcode)->get('body');
        $check($body->value === "$label $type $langcode — ä <p>Body</p>" && $body->format === 'basic_html', 'Revision mismatch');
      }
    }
  }
  echo "PASS: configuration, schema, translations, revisions, text and formats preserved.\n";
}
elseif ($extra[0] === 'write') {
  foreach (array_keys($types) as $type) {
    $storage = Drupal::entityTypeManager()->getStorage($type);
    $entity = $storage->load(1);
    $previous = $entity->getRevisionId();
    $entity->setNewRevision();
    $entity->getTranslation('de')->set('body', ['value' => 'neu', 'format' => 'basic_html']);
    $entity->save();
    $storage->resetCache();
    $latest = $storage->load(1);
    $check($latest->getRevisionId() !== $previous && $latest->getTranslation('de')->get('body')->value === 'neu', "Cannot save $type");
  }
  echo "PASS: second deployment and new revisions.\n";
}
else {
  throw new InvalidArgumentException('Unknown test step.');
}
