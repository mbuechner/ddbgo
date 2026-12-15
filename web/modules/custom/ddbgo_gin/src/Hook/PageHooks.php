<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\ddbgo_gin\Plugin\Block\DdbgoWorkspaceNavigationBlock;
use Drupal\ddbgo_gin\Render\GinTheme;
use Drupal\ddbgo_gin\Routing\BundleResolver;
use Drupal\node\NodeInterface;

/**
 * Builds page assets, navigation, titles and footer content.
 */
final class PageHooks {

  public function __construct(
    private readonly GinTheme $ginTheme,
    private readonly RouteMatchInterface $routeMatch,
    private readonly AccountProxyInterface $currentUser,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly BundleResolver $bundleResolver,
  ) {}

  /**
   * Implements hook_page_attachments().
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    if ($this->ginTheme->isActive('gin_frontend')) {
      $attachments['#attached']['library'][] = 'ddbgo_gin/frontend_layout';
    }

    if (!$this->ginTheme->isActive('gin')) {
      return;
    }

    $attachments['#attached']['library'][] = 'ddbgo_gin/theme_components';

    // Carry a section between this record's view/edit pages in either Gin theme.
    // The server supplies URL destinations; the browser adds the selected tab
    // fragment. No per-user tab state enters Drupal's render cache.
    $route = $this->routeMatch;
    $node = $route->getParameter('node');
    $cache = CacheableMetadata::createFromRenderArray($attachments);
    // Vary even when no library is attached: applicability depends on the route
    // and theme, and cached settings must not point to another record's URLs.
    $cache->addCacheContexts(['route', 'theme']);
    if ($node instanceof NodeInterface
      && in_array($node->bundle(), ['kwe', 'bestand', 'aggregator'], TRUE)
      && in_array($route->getRouteName(), ['entity.node.canonical', 'entity.node.edit_form'], TRUE)) {
      $attachments['#attached']['library'][] = 'ddbgo_gin/node_tabs';
      foreach (['canonical', 'edit-form'] as $relation) {
        // Resolve aliases/language prefixes through Drupal and bubble the URL's
        // cache metadata. JS only updates matching links that already exist;
        // the settings neither render an edit link nor grant editing access.
        $url = $node->toUrl($relation)->toString(TRUE);
        $attachments['#attached']['drupalSettings']['ddbgoNodeTabs']['links'][] = $url->getGeneratedUrl();
        $cache->addCacheableDependency($url);
      }
      $cache->addCacheableDependency($node);
    }
    $cache->applyTo($attachments);

    if (!$this->currentUser->hasPermission('access toolbar')) {
      return;
    }

    $attachments['#attached']['library'][] = 'ddbgo_gin/toolbar_icons';
  }

  /**
   * Implements hook_page_bottom().
   *
   * Gin Frontend renders the configured footer block in its native footer region.
   * Gin (including Gin Login) has no such region. Render that same block after
   * the page there, retaining its visibility, menu access checks and cache tags.
   */
  #[Hook('page_bottom')]
  public function pageBottom(array &$page_bottom): void {
    if (!$this->ginTheme->isActive('gin') || $this->ginTheme->isActive('gin_frontend')) {
      return;
    }

    $block_id = 'gin_frontend_footer';
    $page_bottom['ddbgo_footer'] = [
      '#cache' => [
        'contexts' => ['theme'],
        'tags' => ['config:block.block.' . $block_id],
      ],
    ];
    $entity_type_manager = $this->entityTypeManager;
    $block = $entity_type_manager->getStorage('block')->load($block_id);
    if ($block) {
      $page_bottom['ddbgo_footer'] += [
        '#theme' => 'ddbgo_footer',
        '#content' => $entity_type_manager->getViewBuilder('block')->view($block),
        '#access' => $block->access('view', NULL, TRUE),
        '#attached' => ['library' => ['ddbgo_gin/footer']],
      ];
    }
  }

  /**
   * Implements hook_preprocess_block().
   */
  #[Hook('preprocess_block')]
  public function preprocessBlock(array &$variables): void {
    if ($this->ginTheme->isActive('gin')
      && ($variables['elements']['#plugin_id'] ?? '') === 'system_menu_block:footer') {
      $variables['attributes']['class'][] = 'ddbgo-footer-menu';
      $variables['#attached']['library'][] = 'ddbgo_gin/footer';
    }
  }

  /**
   * Implements hook_toolbar_alter().
   *
   * During the transition, suppress only the six duplicate toolbar tabs.
   * The header works independently of whether these keys are present.
   */
  #[Hook('toolbar_alter')]
  public function toolbarAlter(array &$items): void {
    foreach (array_keys(DdbgoWorkspaceNavigationBlock::MENUS) as $id) {
      unset($items['toolbar_menu_' . $id]);
    }
  }

  /**
   * Implements hook_preprocess_page_title().
   */
  #[Hook('preprocess_page_title')]
  public function preprocessPageTitle(array &$variables): void {
    $bundle = $this->bundleResolver->fromRoute();

    if ($bundle !== NULL && in_array($bundle, ['kwe', 'bestand', 'person', 'aggregator'], TRUE)) {
      $attributes = GinTheme::attributes($variables['title_attributes'] ?? []);
      $attributes->addClass([
        'page-title--ddbgo-type',
        'page-title--ddbgo-type-' . $bundle,
      ]);
      $variables['title_attributes'] = $attributes;
    }
  }

}
