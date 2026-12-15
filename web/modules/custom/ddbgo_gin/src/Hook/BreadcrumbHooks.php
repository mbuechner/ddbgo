<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Breadcrumb\Breadcrumb;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\custom_breadcrumbs\BreadcrumbBuilder;
use Drupal\node\NodeInterface;

/**
 * Adjusts the configured breadcrumb trail for node operations.
 */
final class BreadcrumbHooks {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PathMatcherInterface $pathMatcher,
  ) {}

  /**
   * Implements hook_system_breadcrumb_alter().
   *
   * Custom Breadcrumbs owns the hierarchy and labels through exported config.
   * Entity rules are shared by view/edit/delete, so replace their last (unlinked)
   * node title on edit/delete with a view link and an unlinked action. The module
   * does not check configured parent links for access; do that here and retain
   * every access result's cache metadata. No navigation history is consulted.
   */
  #[Hook('system_breadcrumb_alter')]
  public function systemBreadcrumbAlter(Breadcrumb &$breadcrumb, RouteMatchInterface $route_match, array $context): void {
    if (!($context['builder'] instanceof BreadcrumbBuilder)) {
      return;
    }

    // Breadcrumb::setLinks() cannot replace an already populated trail. A new
    // object inherits all cache tags, contexts and max-age from the builder.
    $result = (new Breadcrumb())->addCacheableDependency($breadcrumb);
    $result->addCacheTags($this->entityTypeManager->getDefinition('custom_breadcrumbs')->getListCacheTags());
    if ($this->pathMatcher->isFrontPage()) {
      $breadcrumb = $result;
      return;
    }

    $links = $breadcrumb->getLinks();
    $node = $route_match->getParameter('node');
    $actions = [
      'entity.node.edit_form' => new TranslatableMarkup('Edit'),
      'entity.node.delete_form' => new TranslatableMarkup('Delete'),
    ];
    if ($node instanceof NodeInterface && $links && isset($actions[$route_match->getRouteName()])) {
      $last = end($links)->getUrl();
      // Only replace the explicit current-page entry, never a configured parent.
      if ($last->isRouted() && in_array($last->getRouteName(), ['<none>', '<nolink>'], TRUE)) {
        array_pop($links);
        $links[] = $node->toLink();
        $links[] = Link::createFromRoute($actions[$route_match->getRouteName()], '<nolink>');
        $result->addCacheableDependency($node);
      }
    }

    foreach ($links as $link) {
      $access = $link->getUrl()->access(NULL, TRUE);
      $result->addCacheableDependency($access);
      if ($access->isAllowed()) {
        $result->addLink($link);
      }
    }
    $breadcrumb = $result;
  }

}
