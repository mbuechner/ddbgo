<?php

/**
 * @file
 * Check hook discovery and Form API callbacks without saving any content.
 */

use Drupal\Core\Form\FormState;
use Drupal\Core\Url;
use Drupal\node\Entity\Node;

$check = static function (bool $ok, string $message): void {
  if (!$ok) {
    throw new RuntimeException($message);
  }
};

$handler = Drupal::moduleHandler();
$hooks = [
  'element_info_alter',
  'entity_view_display_alter',
  'field_widget_complete_entity_reference_paragraphs_form_alter',
  'field_widget_complete_form_alter',
  'form_alter',
  'form_views_exposed_form_alter',
  'library_info_alter',
  'locale_translation_projects_alter',
  'node_predelete',
  'node_presave',
  'node_view_alter',
  'page_attachments',
  'page_bottom',
  'preprocess_block',
  'preprocess_field_multiple_value_form',
  'preprocess_fieldset',
  'preprocess_flag',
  'preprocess_form_element',
  'preprocess_html',
  'preprocess_page',
  'preprocess_page_title',
  'preprocess_status_messages',
  'runtime_requirements',
  'system_breadcrumb_alter',
  'theme',
  'theme_registry_alter',
  'theme_suggestions_alter',
  'theme_suggestions_block_alter',
  'theme_suggestions_page_alter',
  'theme_suggestions_pager_alter',
  'toolbar_alter',
  'update_requirements',
];
foreach ($hooks as $hook) {
  $check($handler->hasImplementations($hook, 'ddbgo_gin'), "Missing hook implementation for $hook");
}

// Run the registered callback through the form array, including a rebuild.
$node = Node::create(['type' => 'bestand']);
$node_form = Drupal::entityTypeManager()->getFormObject('node', 'default')->setEntity($node);
$state = (new FormState())->setFormObject($node_form);
$state->setValues(['title' => [['value' => "  A\u{0308}  "]], 'number' => 0]);
$form = ['#validate' => ['::validateForm']];
for ($build = 0; $build < 2; $build++) {
  $handler->invoke('ddbgo_gin', 'form_alter', [&$form, $state, 'node_bestand_form']);
}
$check(count($form['#validate']) === 2 && $form['#validate'][1] === '::validateForm', 'Normalize once, before the original validator');
$normalize = $form['#validate'][0];
$check(is_callable($normalize), 'Node validator is callable');
$normalize($form, $state);
$check($state->getValue(['title', 0, 'value']) === 'Ä' && $state->getValue('number') === 0, 'Preserve normalized text and numeric values');

$state = (new FormState())->setBuildInfo(['callback_object' => NULL]);
$state->setRedirectUrl(Url::fromRoute('ddbgo_gin.bookmark_remove_confirm'));
$form = ['bulk_actions_container' => ['status' => []]];
$handler->invoke('ddbgo_gin', 'form_alter', [&$form, $state, 'views_form_flag_bookmark_page']);
foreach ($form['#after_build'] as $callback) {
  $form = $callback($form, $state);
}
$check(!isset($form['bulk_actions_container']['status']), 'After-build callbacks remove the bookmark selection summary');
$submit = $form['#submit'][0];
$submit($form, $state);
$check($state->getIgnoreDestination(), 'Keep the bookmark confirmation redirect');

echo 'PASS: ' . count($hooks) . " registered hooks and form callbacks.\n";
