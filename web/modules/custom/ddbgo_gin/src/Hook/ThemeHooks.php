<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\ddbgo_gin\Render\GinTheme;

/**
 * Registers templates and selects them for the current theme.
 */
final class ThemeHooks {

  public function __construct(
    private readonly GinTheme $ginTheme,
    private readonly ModuleExtensionList $moduleList,
  ) {}

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    $hooks = [
      'block__ddbgo_linked_content_view' => [
        'base hook' => 'block',
        'template' => 'block--ddbgo-linked-content-view',
      ],
      'block__ddbgo_gin_site_branding' => [
        'base hook' => 'block',
        'template' => 'block--ddbgo-gin-site-branding',
      ],
      'pager__ddbgo_gin' => [
        'base hook' => 'pager',
        'template' => 'pager--ddbgo-gin',
      ],
      'ddbgo_date_filter' => [
        'render element' => 'element',
        'template' => 'ddbgo-date-filter',
      ],
      'ddbgo_footer' => [
        'variables' => ['content' => []],
        'template' => 'ddbgo-footer',
      ],
      'ddbgo_workspace_navigation' => [
        'variables' => [
          'items' => [],
          'is_authenticated' => FALSE,
          'account_label' => NULL,
          'account_links' => [],
        ],
        'template' => 'ddbgo-workspace-navigation',
      ],
    ];

    // Explicit suggestions let module templates override Gin without changing
    // the installed theme. Keep Gin's preprocessors through the base hooks.
    foreach (['form_element', 'fieldset', 'details', 'datetime_wrapper', 'menu', 'flag', 'views_view_table', 'table'] as $hook) {
      $hooks[$hook . '__ddbgo_gin'] = [
        'base hook' => $hook,
        'template' => str_replace('_', '-', $hook) . '--ddbgo-gin',
      ];
    }
    $hooks['ddbgo_page_actions'] = [
      'variables' => ['tasks' => [], 'bookmark' => []],
      'template' => 'ddbgo-page-actions',
    ];
    foreach (['ddbgo_record_status', 'ddbgo_record_status_plain'] as $hook) {
      $hooks[$hook] = [
        'variables' => ['status' => 'unknown', 'label' => 'Keine Angabe'],
        'template' => str_replace('_', '-', $hook),
      ];
    }
    $hooks['input__ddbgo_gin_paragraph_add'] = [
      'base hook' => 'input',
      'template' => 'input--ddbgo-gin-paragraph-add',
    ];
    return $hooks;
  }

  /**
   * Implements hook_theme_suggestions_alter().
   *
   * Use accessible form wrappers only with Gin. Workspace menus opt in through
   * their render array, so administration menus keep their own templates.
   */
  #[Hook('theme_suggestions_alter')]
  public function themeSuggestionsAlter(array &$suggestions, array $variables, string $hook): void {
    if (!$this->ginTheme->isActive('gin')) {
      return;
    }
    // A native button lets long Paragraphs add-action labels wrap on mobile.
    // Keep the render element and its submit/AJAX attributes unchanged.
    if ($hook === 'input' && ($variables['element']['#type'] ?? '') === 'submit'
      && in_array('field-add-more-submit', $variables['element']['#attributes']['class'] ?? [], TRUE)) {
      $suggestions[] = 'input__ddbgo_gin_paragraph_add';
    }
    if (in_array($hook, ['form_element', 'fieldset', 'details', 'datetime_wrapper', 'views_view_table'], TRUE)
      // Preserve specialized tables such as Core's table__simple.
      || ($hook === 'table' && ($variables['theme_hook_original'] ?? 'table') === 'table')
      || ($hook === 'menu' && ($variables['theme_hook_original'] ?? '') === 'menu__ddbgo_gin')
      || ($hook === 'flag' && ($variables['flag'] ?? NULL)?->id() === 'bookmark')) {
      $suggestions[] = $hook . '__ddbgo_gin';
    }
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for block templates.
   */
  #[Hook('theme_suggestions_block_alter')]
  public function themeSuggestionsBlockAlter(array &$suggestions, array $variables): void {
    $plugin_id = $variables['elements']['#plugin_id'] ?? NULL;
    if ($plugin_id === 'system_branding_block' && $this->ginTheme->isActive('gin_frontend')) {
      $suggestions[] = 'block__ddbgo_gin_site_branding';
    }
    $linked_content_views = [
      'views_block:aggregator-block_1',
      'views_block:kwe-block',
      'views_block:person-person_aggregator',
      'views_block:person-person_bestand',
      'views_block:person-person_kwe',
    ];

    if (is_string($plugin_id) && in_array($plugin_id, $linked_content_views, TRUE)) {
      $suggestions[] = 'block__ddbgo_linked_content_view';
    }
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for page templates.
   */
  #[Hook('theme_suggestions_page_alter')]
  public function themeSuggestionsPageAlter(array &$suggestions): void {
    if ($this->ginTheme->isActive('gin_frontend')) {
      $suggestions[] = 'page__gin_frontend';
    }
  }

  /**
   * Implements hook_theme_suggestions_HOOK_alter() for pagers.
   */
  #[Hook('theme_suggestions_pager_alter')]
  public function themeSuggestionsPagerAlter(array &$suggestions): void {
    if ($this->ginTheme->isActive('gin')) {
      $suggestions[] = 'pager__ddbgo_gin';
    }
  }

  /**
   * Implements hook_theme_registry_alter().
   *
   * Gin provides route-specific page templates (for example page--node) that
   * otherwise take precedence over Gin Frontend's page template and omit its
   * branding and navigation regions.
   */
  #[Hook('theme_registry_alter')]
  public function themeRegistryAlter(array &$theme_registry): void {
    if (isset($theme_registry['page__user__login'])) {
      // Keep Gin Login's preprocessors/layout; correct only the home-link markup.
      $theme_registry['page__user__login']['template'] = 'page--ddbgo-gin-login';
      $theme_registry['page__user__login']['path'] = $this->moduleList->getPath('ddbgo_gin') . '/templates';
    }
    if (isset($theme_registry['page'])) {
      $theme_registry['page__gin_frontend'] = $theme_registry['page'];

      if ($this->ginTheme->isActive('gin_frontend')) {
        $theme_registry['page__gin_frontend']['template'] = 'page--gin-frontend';
        $theme_registry['page__gin_frontend']['path'] = $this->moduleList->getPath('ddbgo_gin') . '/templates';
      }

      // Gin ships a dedicated page--node-add template which bypasses Gin
      // Frontend's chrome. Point that exact suggestion at the active frontend
      // page implementation as well.
      if ($this->ginTheme->isActive('gin_frontend') && isset($theme_registry['page__node_add'])) {
        $theme_registry['page__node_add'] = $theme_registry['page__gin_frontend'];
      }
    }

    // Keep the configured hierarchy in Gin Frontend. Gin's admin preprocessor
    // replaces Home, discards node ancestors and appends its own operation label.
    // The frontend preprocessor then rewrites Home again. Neither is needed here;
    // Core preprocessing and Gin's template, styling and focus states remain.
    // Inspect each registry entry: a registry can be built for a non-active theme,
    // and breadcrumb suggestions have already inherited their preprocessors.
    foreach ($theme_registry as $hook => &$definition) {
      // Drupal keys preprocessors by module and hook, even for class methods.
      // Metatag replaces head_title rather than extending it. Run the feedback
      // prefix after all normal title processing, including HTML suggestions,
      // so an error on an existing record's edit form keeps its indication.
      if (($hook === 'html' || str_starts_with($hook, 'html__'))
        && in_array('ddbgo_gin_preprocess_html', $definition['preprocess functions'] ?? [], TRUE)) {
        $definition['preprocess functions'] = array_values(array_filter(
          $definition['preprocess functions'],
          static fn ($callback): bool => $callback !== 'ddbgo_gin_preprocess_html',
        ));
        $definition['preprocess functions'][] = 'ddbgo_gin_preprocess_html';
      }

      if (($hook === 'breadcrumb' || str_starts_with($hook, 'breadcrumb__'))
        && in_array('gin_frontend_preprocess_breadcrumb', $definition['preprocess functions'] ?? [], TRUE)) {
        $definition['preprocess functions'] = array_values(array_filter(
          $definition['preprocess functions'],
          static fn ($callback): bool => !in_array($callback, ['gin_preprocess_breadcrumb', 'gin_frontend_preprocess_breadcrumb'], TRUE),
        ));
      }
    }
  }

}
