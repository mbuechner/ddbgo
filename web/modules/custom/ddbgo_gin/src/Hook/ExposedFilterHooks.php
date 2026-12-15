<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\Element;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ddbgo_gin\Render\GinTheme;
use Drupal\tagify\Element\SelectTagify;
use Drupal\views\Plugin\views\filter\Date;
use Drupal\views\Plugin\views\filter\NumericFilter;
use Drupal\views\ViewExecutable;

/**
 * Prepares exposed Views filters and their form callbacks.
 */
final class ExposedFilterHooks {

  public function __construct(
    private readonly GinTheme $ginTheme,
  ) {}

  /**
   * Implements hook_form_views_exposed_form_alter().
   *
   * Prevents browsers from suggesting unrelated previous searches in the
   * exposed full-text query fields used throughout DDBgo.
   */
  #[Hook('form_views_exposed_form_alter')]
  public function alterExposedForm(array &$form, FormStateInterface $form_state, string $form_id): void {
    if (isset($form['query'])) {
      $form['query']['#attributes']['autocomplete'] = 'off';
    }

    // A clean URL can still restore remembered filters. Cache their values as
    // well as the URL, otherwise Reset can reload stale form/result markup.
    $view = $form_state->get('view');
    if ($view instanceof ViewExecutable) {
      foreach ($view->display_handler->getOption('filters') as $filter) {
        if (!empty($filter['exposed']) && (!empty($filter['expose']['remember']) || !empty($filter['group_info']['remember']))) {
          $form['#cache']['contexts'][] = 'ddbgo_view_filters:' . $view->id();
          $form['#after_build'][] = [self::class, 'prepareReset'];
          break;
        }
      }
    }

    if (!$this->ginTheme->isActive('gin_frontend')) {
      return;
    }

    $form['#after_build'][] = [self::class, 'buildFilterDetails'];
  }

  /**
   * Keeps Reset as a native submit so BEF clears remembered filters server-side.
   *
   * BEF's reset_ajax script only visits the clean URL, retaining session values.
   * Use core Views' reserved reset selector to exclude this button from AJAX.
   * Run after FormBuilder assigns selectors, before the visual filter grouping.
   */
  public static function prepareReset(array $form, FormStateInterface $form_state): array {
    if (isset($form['actions']['reset'])) {
      $form['actions']['reset']['#attributes']['data-drupal-selector'] = 'edit-reset';
      $form['#attached']['library'] = array_values(array_diff(
        $form['#attached']['library'] ?? [],
        ['better_exposed_filters/reset_ajax'],
      ));
    }
    return $form;
  }

  /**
   * Groups finalized exposed filter widgets in Gin's native details element.
   */
  public static function buildFilterDetails(array $form, FormStateInterface $form_state): array {
    if (isset($form['ddbgo_exposed_filters'])) {
      return $form;
    }

    self::prepareDateFilters($form, $form_state);

    // Views normally applies exposed labels during theme preprocessing. Since
    // the elements are nested below, apply the same metadata before moving them.
    foreach ($form['#info'] ?? [] as $info) {
      $value_key = $info['value'] ?? NULL;
      if (is_string($value_key) && isset($form[$value_key])) {
        if (!empty($info['label'])) {
          $form[$value_key]['#title'] = $info['label'];
        }
        if (!empty($info['description'])) {
          $form[$value_key]['#description'] = $info['description'];
          // Gin enables its help button automatically only on content forms.
          // Opt exposed filters in as well, keeping their help text in Views config.
          $form[$value_key]['#description_toggle'] = TRUE;
          $form[$value_key]['#ddbgo_help_mouseover'] = TRUE;
        }
      }
    }

    $filter_keys = [];
    $tag_filter_keys = [];

    foreach (Element::children($form) as $key) {
      $type = $form[$key]['#type'] ?? NULL;
      $classes = $form[$key]['#attributes']['class'] ?? [];
      $classes = is_array($classes) ? $classes : [$classes];

      if (
        (is_string($type) && str_contains($type, 'tagify'))
        || in_array('tagify-select-widget', $classes, TRUE)
        // Since Tagify 2.0.5, #process changes #type to 'select' for validation.
        // Its widget class is added only at render time, after this #after_build.
        // The resolved process callback still identifies the actual widget here.
        || in_array([SelectTagify::class, 'processSelectTagify'], $form[$key]['#process'] ?? [], TRUE)
      ) {
        $tag_filter_keys[] = $key;
      }
      elseif (is_string($type) && $type !== 'hidden') {
        $filter_keys[] = $key;
      }
    }

    if ($filter_keys === []) {
      return $form;
    }

    $user_input = $form_state->getUserInput();
    $numeric_filters = [];
    $view = $form_state->get('view');
    if ($view instanceof ViewExecutable) {
      foreach ($view->filter as $filter) {
        if ($filter instanceof NumericFilter && $filter->isExposed() && !$filter->isAGroup()) {
          $numeric_filters[$filter->exposedInfo()['value']] = $filter;
        }
      }
    }

    $has_active_filter = FALSE;
    foreach ($filter_keys as $key) {
      if (($form[$key]['#type'] ?? NULL) === 'actions') {
        continue;
      }
      $element = $form[$key];
      $value_key = $key;
      // Core wraps composite values and operators in a fieldset. The wrapper
      // is not submitted; its value widget keeps the exposed identifier.
      foreach ($form['#info'] ?? [] as $info) {
        $identifier = $info['value'] ?? NULL;
        if (is_string($identifier) && isset($element[$identifier])) {
          $value_key = $identifier;
          $element = $element[$value_key];
          break;
        }
      }
      $input_exists = FALSE;
      $input = NestedArray::getValue($user_input, $element['#parents'] ?? [$value_key], $input_exists);
      if (isset($numeric_filters[$value_key])) {
        $filter = $numeric_filters[$value_key];
        $operator_key = $filter->exposedInfo()['operator'];
        $operator = !empty($filter->options['expose']['use_operator'])
          ? ($user_input[$operator_key] ?? $filter->operator)
          : $filter->operator;
        $value_count = is_string($operator) ? ($filter->operators()[$operator]['values'] ?? NULL) : NULL;
        $operator_options = $form[$key][$operator_key]['#options'] ?? $form[$operator_key]['#options'] ?? [];
        $operator_allowed = empty($filter->options['expose']['use_operator']) || (is_string($operator) && array_key_exists($operator, $operator_options));
        if ($value_count === 0 && $operator_allowed && ($input_exists || array_key_exists($operator_key, $user_input))) {
          $has_active_filter = TRUE;
          break;
        }
        if (is_array($input) && ($value_count === 1 || $value_count === 2)) {
          // Hidden values from a previous operator do not restrict the query.
          $parts = $value_count === 1 ? ['value'] : ['min', 'max'];
          $input = array_intersect_key($input, array_flip($parts));
        }
      }
      if ($input_exists && self::hasSelection($element, $input)) {
        $has_active_filter = TRUE;
        break;
      }
    }

    if ($tag_filter_keys !== [] && isset($form['actions']['submit'])) {
      // Keep the regular Views submit as the single submission path. The
      // frontend behavior clicks it after Tagify has synchronized its select,
      // preserving both normal and AJAX-enabled Views behavior.
      $form['actions']['submit']['#attributes']['data-ddbgo-tag-auto-submit-click'] = '';
    }

    $details = [
      '#type' => 'details',
      '#title' => new TranslatableMarkup('Filter'),
      '#open' => $has_active_filter,
      '#weight' => -100,
      '#attributes' => [
        'class' => ['ddbgo-exposed-filters'],
      ],
    ];

    foreach ($filter_keys as $key) {
      if (($form[$key]['#type'] ?? NULL) === 'actions') {
        $form[$key]['#attributes']['class'][] = 'views-exposed-form__item';
        $form[$key]['#attributes']['class'][] = 'views-exposed-form__item--actions';
      }
      else {
        $form[$key]['#wrapper_attributes']['class'][] = 'views-exposed-form__item';
        // Keep Views' configured identifier in the submitted request even
        // though the element is rendered inside the details container.
        $form[$key]['#parents'] = [$key];
        $form[$key]['#name'] = $key;
      }

      $details[$key] = $form[$key];
      unset($form[$key]);
    }

    $form['ddbgo_exposed_filters'] = $details;

    // Tag filters stay outside the collapsible details and therefore remain
    // available as the full-width final row directly above the view results.
    foreach ($tag_filter_keys as $key) {
      $form[$key]['#weight'] = -90;
      $form[$key]['#attributes']['data-ddbgo-tag-auto-submit'] = '';
      $form[$key]['#wrapper_attributes']['class'][] = 'ddbgo-exposed-filter--tags';
    }

    return $form;
  }

  /**
   * Selects the shared Twig component and initial date filter visibility.
   *
   * Keep the built widgets, names and #states intact, including BEF date pickers.
   */
  public static function prepareDateFilters(array &$form, FormStateInterface $form_state): void {
    $view = $form_state->get('view');
    if (!$view instanceof ViewExecutable) {
      return;
    }

    foreach ($view->filter as $filter) {
      if (!$filter instanceof Date || !$filter->isExposed() || $filter->isAGroup()) {
        continue;
      }
      $info = $filter->exposedInfo();
      $value_key = $info['value'];
      $wrapper_key = $value_key . '_wrapper';
      if (($form[$wrapper_key]['#type'] ?? NULL) !== 'fieldset') {
        continue;
      }

      $wrapper = &$form[$wrapper_key];
      $wrapper['#attributes']['class'][] = 'ddbgo-date-filter';
      // The operator carries the visible group title on the shared input row.
      // Keep the fieldset legend available to assistive technology.
      if (isset($wrapper[$info['operator'] ?? ''])) {
        $wrapper['#title_display'] = 'invisible';
      }
      $wrapper['#theme'] = 'ddbgo_date_filter';
      $wrapper['#ddbgo_date_value'] = $value_key;
      $wrapper['#ddbgo_date_operator'] = $info['operator'] ?? '';
      // Core #states only hides inactive inputs after JavaScript attaches. Match
      // that state in the initial HTML to avoid a fourth control wrapping the row.
      // Use the built operator value, including remembered and submitted input.
      $operator = $wrapper[$info['operator'] ?? '']['#value'] ?? $filter->operator;
      $value_count = $filter->operators()[$operator]['values'] ?? NULL;
      foreach (['value' => 1, 'min' => 2, 'max' => 2] as $part => $count) {
        if ($value_count !== NULL && $value_count !== $count && isset($wrapper[$value_key][$part]['#states']['visible'])) {
          // Inline display is intentional: core's state:visible handler toggles
          // this same wrapper. A hidden attribute or CSS class would stay hidden.
          $attributes = &$wrapper[$value_key][$part]['#wrapper_attributes'];
          $attributes['style'] = ($attributes['style'] ?? '') . ';display: none;';
          unset($attributes);
        }
      }
      unset($wrapper);
    }
  }

  /**
   * Determines whether an exposed filter contains a non-empty selection.
   */
  public static function hasSelection(array $element, mixed $input): bool {
    $values = is_array($input) ? $input : [$input];
    // Views can rebuild widgets with the active input as their #default_value.
    // Text inputs are empty only without text; option widgets retain their first
    // (unfiltered/default) choice independently of that mutable widget value.
    $empty_value = array_key_first($element['#options'] ?? []);
    $multiple = $element['#multiple'] ?? FALSE;

    foreach ($values as $value) {
      if (is_array($value)) {
        if (self::hasSelection($element, $value)) {
          return TRUE;
        }
        continue;
      }

      if ($value === '' || $value === NULL || $value === FALSE) {
        continue;
      }
      if (!$multiple && $empty_value !== NULL && (string) $value === (string) $empty_value) {
        continue;
      }
      return TRUE;
    }

    return FALSE;
  }

}
