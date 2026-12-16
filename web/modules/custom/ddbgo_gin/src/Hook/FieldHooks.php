<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ddbgo_gin\Render\GinTheme;
use Drupal\ddbgo_gin\Status\RecordStatus;
use Drupal\node\NodeInterface;

/**
 * Adjusts multi-value fields, Paragraphs widgets and entity displays.
 */
final class FieldHooks {

  public function __construct(
    private readonly GinTheme $ginTheme,
  ) {}

  /**
   * Implements hook_field_widget_complete_form_alter().
   *
   * Mark the affected field-group labels on every build, including AJAX.
   * Scope by owning entity and field instead of route: contact/object Paragraphs
   * are embedded in node forms, and add/remove requests rebuild their widgets.
   * Other fields and the field configuration's default-value form stay intact.
   */
  #[Hook('field_widget_complete_form_alter')]
  public function fieldWidgetCompleteFormAlter(array &$field_widget_complete_form, FormStateInterface $form_state, array $context): void {
    if (!empty($context['default'])) {
      return;
    }
    $items = $context['items'];
    $entity = $items->getEntity();
    if ($items->getName() === RecordStatus::COMMENT && $entity instanceof NodeInterface
      && isset($field_widget_complete_form['widget'][0]['value'])) {
      $labels = RecordStatus::commentLabels($entity);
      if ($labels) {
        $input = &$field_widget_complete_form['widget'][0]['value'];
        $input['#title'] = $labels[$entity->get(RecordStatus::FIELD)->value] ?? reset($labels);
        if (count($labels) > 1) {
          $input['#ddbgo_comment_labels'] = $labels;
        }
      }
      return;
    }

    $fields = [
      'node' => [
        'person' => ['field_email'],
        'kwe' => ['field_email', 'field_personen', 'field_kontakt'],
        'aggregator' => ['field_personen', 'field_kontakt'],
        'bestand' => array_merge(['field_personen', 'field_kontakt'], array_keys(self::objectFieldLabels())),
      ],
      'paragraph' => [
        'europeana_objekte_content_tier' => ['field_objekte'],
        'europeana_objekte_metadata_tier' => ['field_objekte'],
      ],
    ];
    if (in_array($items->getName(), $fields[$entity->getEntityTypeId()][$entity->bundle()] ?? [], TRUE)) {
      $field_widget_complete_form['widget']['#ddbgo_field_group_label'] = TRUE;
    }
  }

  /**
   * Implements hook_preprocess_form_element().
   *
   * Conditional Fields controls the widget. Core states switch only its labels.
   */
  #[Hook('preprocess_form_element')]
  public function preprocessFormElement(array &$variables): void {
    $labels = $variables['element']['#ddbgo_comment_labels'] ?? [];
    if (!$labels) {
      return;
    }

    $original = $variables['label'];
    $variables['label'] = [];
    foreach ($labels as $status => $text) {
      $label = $original;
      $label['#title'] = $text;
      $label['#attributes']['class'][] = 'js-form-wrapper';
      $label['#states']['visible']['[name="' . RecordStatus::FIELD . '"]'] = ['value' => $status];
      if ($text !== $original['#title']) {
        $label['#attributes']['style'] = 'display: none';
      }
      $variables['label'][$status] = $label;
    }
  }

  /**
   * Implements hook_preprocess_field_multiple_value_form().
   *
   * Core builds multiple-value table labels as h4 in FieldPreprocess. The marked
   * labels name field groups, not document sections below the page h1. Change
   * only the tag; preserve table headers, label classes, required markers and
   * individual input labels. Claro/Gin can still apply their preprocessing.
   * Empty Paragraphs widgets already use strong, so they need no tag change.
   */
  #[Hook('preprocess_field_multiple_value_form')]
  public function preprocessFieldMultipleValueForm(array &$variables): void {
    // Check the theme at render time, independently of the cached widget build.
    if (empty($variables['element']['#ddbgo_field_group_label']) || !$this->ginTheme->isActive('gin')) {
      return;
    }
    if (($variables['table']['#header'][0]['data']['#tag'] ?? NULL) === 'h4') {
      $variables['table']['#header'][0]['data']['#tag'] = 'span';
    }
  }

  /**
   * Implements hook_field_widget_complete_WIDGET_TYPE_form_alter().
   *
   * Inline Paragraphs calls empty entries "Seitenabschnitte", even for person
   * links or object counts. Omit its generic empty-state text while retaining
   * the field label, description, required marker and add actions. Altering the
   * widget also covers AJAX rebuilds and future fields using this widget type.
   * The contrib widget builds this text directly, without a dedicated template.
   */
  #[Hook('field_widget_complete_entity_reference_paragraphs_form_alter')]
  public function alterParagraphsWidget(array &$field_widget_complete_form, FormStateInterface $form_state, array $context): void {
    unset($field_widget_complete_form['widget']['text']);

    $entity = $context['items']->getEntity();
    $labels = self::objectFieldLabels();
    $field = $context['items']->getName();
    if (!$entity instanceof NodeInterface || $entity->bundle() !== 'bestand'
      || !isset($labels[$field]) || !$this->ginTheme->isActive('gin_frontend')) {
      return;
    }
    // Mark only the owning node widget, including its AJAX rebuilds. Nested
    // object inputs inherit this scope; unrelated Paragraphs widgets do not.
    $field_widget_complete_form['#attributes']['class'][] = 'ddbgo-object-widget';
    $field_widget_complete_form['#attached']['library'][] = 'ddbgo_gin/object_paragraphs';
    $field_widget_complete_form['widget']['#title'] = $labels[$field];
    if (isset($field_widget_complete_form['widget']['title'])) {
      $field_widget_complete_form['widget']['title']['#value'] = $labels[$field];
    }
  }

  /**
   * Consistent titles for Bestand object components, matching field/group labels.
   */
  public static function objectFieldLabels(): array {
    return [
      'field_ddb_objekte' => new TranslatableMarkup('DDB-Objekte'),
      'field_europeana_objekte_content_' => new TranslatableMarkup('Europeana-Objekte: Content-Tier'),
      'field_europeana_objekte_metadata' => new TranslatableMarkup('Europeana-Objekte: Metadata-Tier'),
    ];
  }

  /**
   * Implements hook_entity_view_display_alter().
   */
  #[Hook('entity_view_display_alter')]
  public function entityViewDisplayAlter(EntityViewDisplayInterface &$display, array $context): void {
    if ($context['entity_type'] !== 'node' || $context['bundle'] !== 'bestand'
      || $context['view_mode'] !== 'full' || !$this->ginTheme->isActive('gin_frontend')) {
      return;
    }
    // The default display can also serve other view modes in this request.
    // Never mutate that shared config entity. A separate paragraph view mode
    // also keeps nested render caches independent of lists and form previews.
    $display = clone $display;
    foreach (array_keys(self::objectFieldLabels()) as $field) {
      if ($component = $display->getComponent($field)) {
        $component['settings']['view_mode'] = 'ddbgo_object_details';
        $display->setComponent($field, $component);
      }
    }
  }

  /**
   * Implements hook_node_view_alter().
   */
  #[Hook('node_view_alter')]
  public function nodeViewAlter(array &$build, NodeInterface $node, EntityViewDisplayInterface $display): void {
    if (isset($build[RecordStatus::COMMENT]) && ($labels = RecordStatus::commentLabels($node))) {
      // Conditional Fields applies to form displays only.
      $status = $node->get(RecordStatus::FIELD)->value;
      if (isset($labels[$status])) {
        $build[RecordStatus::COMMENT]['#title'] = $labels[$status];
      }
      else {
        unset($build[RecordStatus::COMMENT]);
      }
    }

    $build['#cache']['contexts'][] = 'theme';
    if ($node->bundle() !== 'bestand' || ($build['#view_mode'] ?? '') !== 'full'
      || !$this->ginTheme->isActive('gin_frontend')) {
      return;
    }
    foreach (self::objectFieldLabels() as $field => $label) {
      if (isset($build[$field])) {
        $build[$field]['#attributes']['class'][] = 'ddbgo-object-list';
        $build[$field]['#title'] = $label;
        $build[$field]['#attached']['library'][] = 'ddbgo_gin/object_paragraphs';
      }
    }
  }

}
