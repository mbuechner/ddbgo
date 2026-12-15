<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\ddbgo_gin\Render\FormErrorAccessibility;
use Drupal\ddbgo_gin\Render\GinTheme;
use Drupal\ddbgo_gin\Render\Select2Markup;
use Drupal\node\Form\NodeForm;
use Symfony\Component\String\AbstractUnicodeString;
use Symfony\Component\String\UnicodeString;

/**
 * Adjusts form controls, bookmark actions and node validation.
 */
final class FormHooks {

  public function __construct(
    private readonly GinTheme $ginTheme,
  ) {}

  /**
   * Implements hook_element_info_alter().
   *
   * Register independently of the theme: element definitions are cached. The
   * callback checks the active theme when rendering, after errors are known.
   */
  #[Hook('element_info_alter')]
  public function elementInfoAlter(array &$info): void {
    if (isset($info['select2'])) {
      // Run after Select2 deliberately restores the empty placeholder option.
      $info['select2']['#pre_render'][] = [Select2Markup::class, 'preRender'];
    }
    foreach ($info as &$definition) {
      if (FormErrorAccessibility::usesWrapper($definition)) {
        $definition['#pre_render'][] = [FormErrorAccessibility::class, 'preRender'];
      }
    }
  }

  /**
   * Implements hook_preprocess_fieldset().
   *
   * Core replaces fieldset aria-describedby with its description ID. Restore
   * the original references and our error reference after that preprocessing.
   */
  #[Hook('preprocess_fieldset')]
  public function preprocessFieldset(array &$variables): void {
    FormErrorAccessibility::preprocessFieldset($variables);
  }

  /**
   * Implements hook_form_alter().
   *
   * Form values and validation belong in Form API, independently of the theme.
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    self::setResetButtonLabels($form);

    if ($form_id === 'user_login_form' && isset($form['name'])) {
      // Core uses "none", which belongs to autocapitalize, not autocorrect.
      $form['name']['#attributes']['autocorrect'] = 'off';
    }
    if ($this->ginTheme->isActive('gin')) {
      // Gin adds its focus helper in the subsequent theme form alter. Adjust it
      // after the complete build, retaining its position and keyboard behavior.
      $form['#after_build'][] = [self::class, 'fixFocusHelper'];
    }

    if ($form_id === 'views_form_flag_bookmark_page') {
      self::alterBookmarkBulkForm($form);
      // The intermediate confirmation takes precedence over a destination on
      // the list page. Views preserves that destination in the confirmation URL.
      $form['#submit'][] = [self::class, 'bookmarkConfirmationRedirect'];
    }

    $form_object = $form_state->getFormObject();
    if (!$form_object instanceof NodeForm) {
      return;
    }

    $normalized_bundles = ['kwe', 'bestand', 'person', 'aggregator'];
    if (!in_array($form_object->getEntity()->bundle(), $normalized_bundles, TRUE)) {
      return;
    }

    if ($this->ginTheme->isActive('gin')) {
      // The form marker limits dynamic status announcements to these four node
      // forms. It also survives Paragraphs and other widget AJAX rebuilds.
      $form['#attributes']['data-ddbgo-form-status'] = '';
      $form['#attached']['library'][] = 'ddbgo_gin/form_status';
    }

    $validators = $form['#validate'] ?? [];

    // Form API expects a list, but custom forms occasionally provide one
    // callback directly. Preserve that callback while normalizing the shape.
    if (is_callable($validators)) {
      $validators = [$validators];
    }
    elseif (!is_array($validators)) {
      $validators = [];
    }

    if (!in_array([self::class, 'normalizeFormValues'], $validators, TRUE)) {
      array_unshift($validators, [self::class, 'normalizeFormValues']);
    }

    $form['#validate'] = $validators;
  }

  /**
   * Uses a valid custom attribute for Gin's existing focus-transfer link.
   *
   * The paired JS overrides only moveFocus() to read the data-* marker. Replace
   * the exact known token; no page-wide HTML parsing or vendor patch is needed.
   */
  public static function fixFocusHelper(array $form, FormStateInterface $form_state): array {
    if (isset($form['gin_move_focus_to_sticky_bar']['#markup'])) {
      $form['gin_move_focus_to_sticky_bar']['#markup'] = str_replace(
        ' gin-move-focus-to-sticky-bar',
        ' data-gin-move-focus-to-sticky-bar',
        (string) $form['gin_move_focus_to_sticky_bar']['#markup'],
      );
    }
    return $form;
  }

  /**
   * Uses one consistent German label for native form reset controls.
   */
  private static function setResetButtonLabels(array &$element): void {
    if (($element['#type'] ?? NULL) === 'reset') {
      $element['#value'] = new TranslatableMarkup('Zurücksetzen');
    }

    foreach (Element::children($element) as $key) {
      self::setResetButtonLabels($element[$key]);
    }
  }

  /**
   * Replaces the redundant one-option bulk-action select with a direct button.
   */
  private static function alterBookmarkBulkForm(array &$form): void {
    // Claro adds its selection counter after module form alters have run.
    $form['#after_build'][] = [self::class, 'removeBookmarkSelectionSummary'];

    $bulk_form_id = 'flagging_bulk_form';

    if (!isset($form['header'][$bulk_form_id]['action'])) {
      return;
    }

    $form['header'][$bulk_form_id]['action'] = [
      '#type' => 'hidden',
      '#value' => 'ddbgo_bookmark_remove',
    ];

    $button_label = new TranslatableMarkup('Ausgewählte Lesezeichen entfernen');
    if (isset($form['header'][$bulk_form_id]['actions']['submit'])) {
      $form['header'][$bulk_form_id]['actions']['submit']['#value'] = $button_label;
    }
    if (isset($form['actions']['submit'])) {
      $form['actions']['submit']['#value'] = $button_label;
    }
  }

  /**
   * Preserves the confirmation step when the list has a destination parameter.
   */
  public static function bookmarkConfirmationRedirect(array &$form, FormStateInterface $form_state): void {
    $redirect = $form_state->getRedirect();
    if ($redirect instanceof Url && $redirect->isRouted()
      && $redirect->getRouteName() === 'ddbgo_gin.bookmark_remove_confirm') {
      $form_state->setIgnoreDestination();
    }
  }

  /**
   * Removes Claro's counter, which assumes one select-all checkbox per form.
   */
  public static function removeBookmarkSelectionSummary(array $form, FormStateInterface $form_state): array {
    // Also detach the counter behavior: it requires the status element and would
    // otherwise announce incorrect counts for the separately grouped tables.
    // Core's table selection and the submitted bulk-action values are independent.
    unset(
      $form['bulk_actions_container']['status'],
      $form['bulk_actions_container']['#attributes']['data-drupal-views-bulk-actions'],
    );

    return $form;
  }

  /**
   * Normalizes all submitted form values before the form's own validators run.
   */
  public static function normalizeFormValues(array &$form, FormStateInterface $form_state): void {
    foreach ($form_state->getValues() as $key => $value) {
      self::normalizeFormValue($value);
      $form_state->setValue($key, $value);
    }
  }

  /**
   * Recursively trims and NFC-normalizes string values.
   */
  private static function normalizeFormValue(mixed &$value): void {
    if (is_array($value)) {
      foreach ($value as &$nested_value) {
        self::normalizeFormValue($nested_value);
      }
    }
    elseif (is_string($value)) {
      $value = (new UnicodeString($value))
        ->normalize(AbstractUnicodeString::NFC)
        ->trim()
        ->toString();
    }
  }

}
