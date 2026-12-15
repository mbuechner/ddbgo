<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Registers Gin asset overrides and translation project settings.
 */
final class ModuleHooks {

  public function __construct(
    private readonly ModuleExtensionList $moduleList,
  ) {}

  /**
   * Implements hook_library_info_alter().
   *
   * Attach shared widget corrections wherever their contrib libraries are used,
   * including AJAX forms and forms rendered with other themes.
   */
  #[Hook('library_info_alter')]
  public function libraryInfoAlter(array &$libraries, string $extension): void {
    if ($extension === 'core' && isset($libraries['drupal.collapse'])) {
      // Native details/summary already exposes its expanded state. Core's
      // compatibility script would reintroduce invalid aria-expanded on click.
      // Keep the separate summary-text and details behaviors in this library.
      unset($libraries['drupal.collapse']['js']['misc/details-aria.js']);
    }
    if ($extension === 'gin') {
      $module_path = '/' . $this->moduleList->getPath('ddbgo_gin');
      if (isset($libraries['scrollsync']['js']['js/libs/scrollsync.js'])) {
        // Our table templates use valid data-syncscroll instead of name.
        $options = $libraries['scrollsync']['js']['js/libs/scrollsync.js'];
        unset($libraries['scrollsync']['js']['js/libs/scrollsync.js']);
        $options['minified'] = FALSE;
        $libraries['scrollsync']['js'][$module_path . '/js/ddbgo_gin.scrollsync.js'] = $options;
        $libraries['scrollsync']['dependencies'][] = 'core/drupal';
      }
      if (isset($libraries['more_actions'])) {
        // Load after Gin's implementation and replace only its focus helper.
        $libraries['more_actions']['js'][$module_path . '/js/ddbgo_gin.focus-helpers.js'] = [];
      }
    }
    if ($extension === 'field_group' && isset($libraries['tab_validation']['js']['js/field_group.tab_validation.js'])) {
      // FieldGroup's nested-details validation still reads aria-expanded.
      // Use the native open state so invalid fields can be revealed on mobile.
      $module_path = '/' . $this->moduleList->getPath('ddbgo_gin');
      $options = $libraries['tab_validation']['js']['js/field_group.tab_validation.js'];
      unset($libraries['tab_validation']['js']['js/field_group.tab_validation.js']);
      $libraries['tab_validation']['js'][$module_path . '/js/ddbgo_gin.tab-validation.js'] = $options;
      $libraries['tab_validation']['dependencies'][] = 'core/drupal';
      $libraries['tab_validation']['dependencies'][] = 'core/once';
    }
    if ($extension === 'field_group' && isset($libraries['element.horizontal_tabs'])) {
      // Field Group's original script has weight -1; load our small extension
      // after it, before Drupal attaches behaviors. Native details need no extra
      // script to reveal browser-search matches; only inactive tabs are adapted.
      $module_path = '/' . $this->moduleList->getPath('ddbgo_gin');
      $libraries['element.horizontal_tabs']['js'][$module_path . '/js/ddbgo_gin.searchable-tabs.js'] = [];
      $libraries['element.horizontal_tabs']['css']['component'][$module_path . '/css/ddbgo_gin.searchable-tabs.css'] = [];
    }
    if ($extension === 'unique_field_ajax' && isset($libraries['unique_event'])) {
      $libraries['unique_event']['dependencies'][] = 'ddbgo_gin/unique_field_submit';
    }
    if ($extension === 'tagify' && isset($libraries['default'])) {
      $libraries['default']['dependencies'][] = 'ddbgo_gin/tagify_keyboard';
    }
    if ($extension === 'select2' && isset($libraries['select2'])) {
      $libraries['select2']['dependencies'][] = 'ddbgo_gin/select2_accessibility';
    }
    if ($extension === 'core' && isset($libraries['drupal.tabledrag'])) {
      $libraries['drupal.tabledrag']['dependencies'][] = 'ddbgo_gin/tabledrag_focus';
    }
    if ($extension === 'flag' && isset($libraries['flag.link_ajax'])) {
      $libraries['flag.link_ajax']['dependencies'][] = 'ddbgo_gin/bookmark_feedback';
    }
  }

  /**
   * Implements hook_locale_translation_projects_alter().
   *
   * @param array $projects
   *   Project data used by locale translation update checks.
   */
  #[Hook('locale_translation_projects_alter')]
  public function localeTranslationProjectsAlter(array &$projects): void {
    unset($projects['ddbgo_gin']);
  }

}
