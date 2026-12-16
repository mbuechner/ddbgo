<?php

/**
 * @file
 * Read-only status checks. Run with php:script after importing configuration.
 */

use Drupal\conditional_fields\ConditionalFieldsFormHelper;
use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\Core\Entity\EntityDisplayBase;
use Drupal\Core\Form\FormState;
use Drupal\Core\Session\UserSession;
use Drupal\ddbgo_gin\Status\RecordStatus;
use Drupal\node\Entity\Node;

$check = static function (bool $condition, string $message): void {
  if (!$condition) {
    throw new RuntimeException($message);
  }
};
$renderer = Drupal::service('renderer');
$expected = [
  'kwe' => [
    'in_progress' => 'Erste Infos, noch nicht registriert',
    'ingested' => 'KWE ist registriert',
    'administrative_unit' => 'administrative Einheit',
  ],
  'bestand' => ['in_progress' => 'In Bearbeitung', 'ingested' => 'Daten in der DDB'],
  'aggregator' => ['in_progress' => 'Potentieller Aggregator', 'ingested' => 'offizieller Aggregator'],
];
foreach ($expected as $bundle => $labels) {
  $labels = ['rejected' => 'Abgelehnt'] + $labels;
  $node = Node::create(['type' => $bundle, RecordStatus::FIELD => 'administrative_unit']);
  $check($node->get(RecordStatus::FIELD)->first()->getPossibleOptions() === $labels, "Options for $bundle in a mixed request");
  $valid = $node->get(RecordStatus::FIELD)->validate()->count() === 0;
  $check($valid === ($bundle === 'kwe'), "Only KWE accepts administrative_unit in entity validation: $bundle");

  foreach (['default', 'full', 'teaser', EntityDisplayBase::CUSTOM_MODE] as $mode) {
    // Views creates an unsaved custom EntityViewDisplay for its field columns;
    // entity displays instead pass their named view mode to the formatter.
    $display = EntityViewDisplay::create([
      'targetEntityType' => 'node',
      'bundle' => $bundle,
      'mode' => $mode,
      'status' => TRUE,
    ]);
    $display->setComponent(RecordStatus::FIELD, ['type' => 'ddbgo_record_status']);
    $formatter = $display->getRenderer(RecordStatus::FIELD);
    $is_table = $mode === EntityDisplayBase::CUSTOM_MODE;
    foreach ($labels + ['' => 'Keine Angabe', 'unrecognized' => 'unrecognized'] as $status => $label) {
      $node = Node::create(['type' => $bundle, RecordStatus::FIELD => $status === '' ? [] : $status]);
      $elements = $formatter->viewElements($node->get(RecordStatus::FIELD), 'de');
      $expected_theme = $is_table ? 'ddbgo_record_status' : 'ddbgo_record_status_plain';
      $check($elements[0]['#theme'] === $expected_theme, "Template selection: $bundle / $mode / $status");
      $check(in_array('ddbgo_gin/record_status', $elements[0]['#attached']['library'], TRUE), 'Shared CSS remains attached');
      $html = (string) $renderer->renderRoot($elements);
      $check(str_contains($html, 'title=') === $is_table, "Hover hint only in table template: $bundle / $mode / $status");
      $check(str_contains($html, 'ddbgo-record-status__cursor') === $is_table, 'Help cursor only in table template');
      if ($status === 'administrative_unit') {
        $check(str_contains($html, 'ddbgo-record-status--administrative-unit'), 'Blue status uses its own color class');
      }
      $check(str_contains($html, $label) && str_contains($html, 'aria-hidden="true"'), "Accessible text and decorative color retained: $bundle / $mode / $status");
    }
  }
}

// Build real widgets and detail pages with the same comment through all statuses.
$switcher = Drupal::service('account_switcher');
$switcher->switchTo(new UserSession(['uid' => 1]));
try {
  foreach ($expected as $bundle => $labels) {
    $node = Node::create(['type' => $bundle, 'title' => 'Status test', RecordStatus::COMMENT => 'Testnotiz']);
    $comments = ['rejected' => 'Ablehnungsgrund'];
    if ($bundle === 'kwe') {
      $comments['administrative_unit'] = 'Bemerkung';
    }
    foreach (array_keys($comments + $labels + ['' => '']) as $status) {
      $object = Drupal::entityTypeManager()->getFormObject('node', 'default')->setEntity($node);
      $state = new FormState();
      $form = Drupal::formBuilder()->buildForm($object, $state);
      $widget = $form[RecordStatus::COMMENT];
      $input = $widget['widget'][0]['value'];
      $check(empty($input['#required']) && empty($input['#disabled']) && $input['#value'] === 'Testnotiz', "Optional, retained comment for $bundle / $status");
      $check(isset($widget['#states']['visible']) && empty($widget['#conditional_fields_reset_if_untriggered']), 'Conditional Fields hides without reset');
      $current = $node->get(RecordStatus::FIELD)->value;
      if (isset($comments[$current])) {
        $check((string) $input['#title'] === $comments[$current], "Initial label for $bundle / $current");
      }
      if ($bundle === 'kwe' && isset($comments[$current])) {
        $build = $form;
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $renderer->renderInIsolation($build));
        $elements = (new DOMXPath($dom))->query('//label[@for="' . $input['#id'] . '"]');
        $check($elements->length === 2, 'Both KWE labels name the same textarea');
        foreach ($elements as $element) {
          $states = json_decode($element->getAttribute('data-drupal-states'), TRUE, flags: JSON_THROW_ON_ERROR);
          $key = $states['visible']['[name="field_record_status"]']['value'];
          $check(trim($element->textContent) === $comments[$key], "Core states select the label for $key");
          $check($element->hasAttribute('style') === ($key !== $current), 'Only the current label is initially visible');
        }
      }

      // Exercise module validation and Drupal's actual widget extraction without saving.
      $state->setValue(RecordStatus::FIELD, $status === '' ? [] : [['value' => $status]]);
      $state->setValue(RecordStatus::COMMENT, [['value' => $input['#value']]]);
      ConditionalFieldsFormHelper::dependentValidate($widget, $state, $form);
      $label = $comments[$status] ?? NULL;
      $check(empty($state->getValue('conditional_fields_untriggered_dependents')) === ($label !== NULL), "Conditional Fields evaluates $bundle / $status");
      ConditionalFieldsFormHelper::formValidate($form, $state);
      $display = $object->getFormDisplay($state);
      foreach ([RecordStatus::FIELD, RecordStatus::COMMENT] as $name) {
        $display->getRenderer($name)->extractFormValues($node->get($name), $form, $state);
      }
      $check($node->get(RecordStatus::COMMENT)->value === 'Testnotiz', "Retained text after switching to $bundle / $status");
      $view = Drupal::entityTypeManager()->getViewBuilder('node')->view($node);
      $html = (string) $renderer->renderInIsolation($view);
      $check(str_contains($html, 'Testnotiz') === ($label !== NULL), "Comment visibility for $bundle / $status");
      $check($label === NULL || str_contains($html, ">$label<"), "Detail label for $bundle / $status");
    }
  }
}
finally {
  $switcher->switchBack();
}
echo "PASS: status options, validation, forms, comments, entity displays and Views fields. Nothing saved.\n";
