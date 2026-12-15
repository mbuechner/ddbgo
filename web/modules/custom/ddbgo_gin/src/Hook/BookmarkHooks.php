<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RedirectDestinationInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\block\BlockRepositoryInterface;
use Drupal\ddbgo_gin\Render\GinTheme;
use Drupal\flag\FlagServiceInterface;
use Drupal\node\NodeInterface;

/**
 * Renders bookmark actions in the header and in bookmark lists.
 */
final class BookmarkHooks {

  public function __construct(
    private readonly GinTheme $ginTheme,
    private readonly RouteMatchInterface $routeMatch,
    private readonly BlockRepositoryInterface $blockRepository,
    private readonly FlagServiceInterface $flagService,
    private readonly RedirectDestinationInterface $destination,
  ) {}

  /**
   * Finds the visible primary tab block that can host the current node's bookmark.
   *
   * Check the block placement/access instead of assuming a configured block ID.
   * Bubble these dependencies even when no block is visible so cached node links
   * also update when administrators change the header or its visibility rules.
   */
  private function bookmarkHeaderBlock(CacheableMetadata $cache): ?string {
    $cache->addCacheContexts(['route', 'theme'])->addCacheTags(['config:block_list']);
    if (!$this->ginTheme->isActive('gin_frontend')
      || $this->routeMatch->getRouteName() !== 'entity.node.canonical'
      || !$this->routeMatch->getParameter('node') instanceof NodeInterface) {
      return NULL;
    }
    $region_cache = [];
    $regions = $this->blockRepository->getVisibleBlocksPerRegion($region_cache);
    if (isset($region_cache['header'])) {
      $cache->addCacheableDependency($region_cache['header']);
    }
    foreach ($regions['header'] ?? [] as $id => $block) {
      $cache->addCacheableDependency($block);
      if ($block->getPluginId() === 'local_tasks_block' && $block->getPlugin()->getConfiguration()['primary']) {
        return $id;
      }
    }
    return NULL;
  }

  /**
   * Implements hook_preprocess_page().
   *
   * Render the bookmark beside the tabs without moving DOM nodes after load.
   * Flag's link builder retains access checks, AJAX behavior and user cache data.
   */
  #[Hook('preprocess_page')]
  public function preprocessPage(array &$variables): void {
    $cache = CacheableMetadata::createFromRenderArray($variables);
    $block_id = $this->bookmarkHeaderBlock($cache);
    $cache->applyTo($variables);
    if ($block_id === NULL || !isset($variables['page']['header'][$block_id])) {
      return;
    }
    $node = $this->routeMatch->getParameter('node');
    $flags = $this->flagService->getAllFlags('node', $node->bundle());
    $flag = $flags['bookmark'] ?? NULL;
    $cache->addCacheTags(['config:flag.flag.bookmark'])->applyTo($variables);
    if ($flag === NULL || !$flag->status() || !in_array('full', $flag->get('flagTypeConfig')['show_in_links'] ?? [], TRUE)) {
      return;
    }
    // Keep Flag's lazy placeholder: the personal flag state must not be baked
    // into the cached page alongside the otherwise shared local tasks.
    $bookmark = [
      '#lazy_builder' => ['flag.link_builder:build', ['node', $node->id(), 'bookmark', 'ddbgo_page_actions']],
      '#create_placeholder' => TRUE,
    ];
    $variables['page']['header'][$block_id] = [
      '#theme' => 'ddbgo_page_actions',
      '#tasks' => $variables['page']['header'][$block_id],
      '#bookmark' => $bookmark,
    ];
  }

  /**
   * Implements hook_preprocess_HOOK() for flag links.
   *
   * Confirm removal from the bookmark list. Flag links on record pages retain
   * their existing immediate AJAX behavior for both adding and removing.
   */
  #[Hook('preprocess_flag')]
  public function preprocessFlag(array &$variables): void {
    // Flag's entity-field lazy builder omits the view mode and uses "default".
    // Both that field and the full-view link are replaced by the header action.
    // Keep the distinct "ddbgo_page_actions" mode visible, including AJAX updates.
    if (($variables['flag'] ?? NULL)?->id() === 'bookmark' && in_array($variables['view_mode'] ?? NULL, ['full', 'default'], TRUE)
      && in_array('full', $variables['flag']->get('flagTypeConfig')['show_in_links'] ?? [], TRUE)) {
      $cache = CacheableMetadata::createFromRenderArray($variables);
      $variables['ddbgo_bookmark_in_header'] = $this->bookmarkHeaderBlock($cache) !== NULL
        && ($variables['flaggable'] ?? NULL)?->id() === $this->routeMatch->getParameter('node')?->id();
      $cache->applyTo($variables);
    }

    if (
      $this->routeMatch->getRouteName() !== 'view.flag_bookmark.page'
      || ($variables['action'] ?? NULL) !== 'unflag'
      || ($variables['flag'] ?? NULL)?->id() !== 'bookmark'
    ) {
      return;
    }

    $flagging = $this->flagService->getFlagging($variables['flag'], $variables['flaggable']);
    $url = Url::fromRoute('ddbgo_gin.bookmark_remove_confirm', [
      'flagging' => $flagging?->id() ?? 0,
    ], ['query' => $this->destination->getAsArray()])->toString(TRUE);
    $url->applyTo($variables);
    CacheableMetadata::createFromRenderArray($variables)
      ->addCacheableDependency($flagging)
      ->addCacheContexts(['user', 'url'])
      ->applyTo($variables);

    $attributes = GinTheme::attributes($variables['attributes'] ?? []);
    $attributes->setAttribute('href', $url->getGeneratedUrl());
    $attributes->removeClass('use-ajax');
    $variables['attributes'] = $attributes;
  }

}
