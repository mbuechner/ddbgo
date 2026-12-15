<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Routing;

use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;
use Drupal\node\NodeTypeInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Identifies the node type for page titles and workspace navigation.
 */
final class BundleResolver {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Resolves a DDBgo bundle name from route and View identifiers.
   */
  public static function normalizeIdentifier(string $identifier): ?string {
    $normalized = strtolower(trim($identifier));
    // Every run of separators (including underscores) becomes one underscore.
    $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized);
    $normalized = trim($normalized, '_');

    if ($normalized === '') {
      return NULL;
    }

    foreach (['kwe', 'bestand', 'person', 'aggregator'] as $bundle_name) {
      if (str_contains($normalized, $bundle_name)) {
        return $bundle_name;
      }
    }

    return NULL;
  }

  /**
   * Determines the workspace for content, edit forms and search displays.
   */
  public function fromRoute(): ?string {
    $route_match = $this->routeMatch;

    $node = $route_match->getParameter('node');
    if ($node instanceof NodeInterface) {
      return $node->bundle();
    }

    $node_type = $route_match->getParameter('node_type');
    if ($node_type instanceof NodeTypeInterface) {
      return $node_type->id();
    }

    $path = $this->requestStack->getCurrentRequest()->getPathInfo();
    if (is_string($path) && $path !== '') {
      $normalized_path = rtrim(strtolower($path), '/');
      $path_map = [
        '/search/kwe' => 'kwe',
        '/search/bestand' => 'bestand',
        '/search/person' => 'person',
        '/search/aggregator' => 'aggregator',
        '/search/personen' => 'person',
        '/admin/kwe' => 'kwe',
        '/admin/bestand' => 'bestand',
        '/admin/person' => 'person',
        '/admin/aggregator' => 'aggregator',
      ];

      if (isset($path_map[$normalized_path])) {
        return $path_map[$normalized_path];
      }
    }

    $view_id = $route_match->getParameter('view_id');
    if (is_string($view_id) && $view_id !== '') {
      $bundle = self::normalizeIdentifier($view_id);
      if ($bundle !== NULL) {
        return $bundle;
      }
    }

    $route_name = $route_match->getRouteName();
    if (is_string($route_name)) {
      foreach (explode('.', $route_name) as $route_part) {
        $bundle = self::normalizeIdentifier($route_part);
        if ($bundle !== NULL) {
          return $bundle;
        }
      }
    }

    return NULL;
  }

}
