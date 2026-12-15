<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Render;

use Drupal\Core\Template\Attribute;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Provides theme checks and attribute handling shared by Gin renderers.
 */
final class GinTheme {

  public function __construct(
    private readonly ThemeManagerInterface $theme,
  ) {}

  /**
   * Checks the active theme and its ancestors without caching across theme switches.
   *
   * Form rendering and AJAX can negotiate another theme in the same request.
   * Cache metadata remains the responsibility of the calling hook/render array.
   */
  public function isActive(string $name): bool {
    $theme = $this->theme->getActiveTheme();
    return $theme->getName() === $name || isset($theme->getBaseThemeExtensions()[$name]);
  }

  /**
   * Accepts either Drupal Attribute objects or unprocessed attribute arrays.
   */
  public static function attributes(mixed $attributes): Attribute {
    if ($attributes instanceof Attribute) {
      return $attributes;
    }

    return new Attribute(is_array($attributes) ? $attributes : []);
  }

}
