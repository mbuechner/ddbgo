<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Plugin\Block;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Menu\MenuLinkTreeInterface;
use Drupal\Core\Menu\MenuTreeParameters;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccessPolicyProcessorInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\ddbgo_gin\Routing\BundleResolver;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Displays the DDBgo workspace menus and account links in the frontend header.
 */
#[Block(
  id: 'ddbgo_workspace_navigation',
  admin_label: new TranslatableMarkup('DDBgo workspace navigation'),
  category: new TranslatableMarkup('DDBgo'),
)]
final class DdbgoWorkspaceNavigationBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Core menu IDs and header labels in display order.
   *
   * @var array<string, string>
   */
  public const MENUS = [
    'start' => 'DDBgo',
    'kwe' => 'KWE',
    'aggregator' => 'Aggregator',
    'person' => 'Person',
    'bestand' => 'Bestand',
    'einstellungen' => 'Einstellungen',
  ];

  /**
   * Constructs a DDBgo workspace navigation block.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected readonly MenuLinkTreeInterface $menuTree,
    protected readonly AccountProxyInterface $currentUser,
    protected readonly AccessPolicyProcessorInterface $accessPolicyProcessor,
    protected readonly BundleResolver $bundleResolver,
    protected readonly RequestStack $requestStack,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('menu.link_tree'),
      $container->get('current_user'),
      $container->get('access_policy_processor'),
      $container->get(BundleResolver::class),
      $container->get('request_stack'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function blockAccess(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowed()
      ->addCacheContexts(['user.roles:authenticated']);
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $is_authenticated = $this->currentUser->isAuthenticated();
    $login_label = $this->t('Login', [], ['context' => 'DDBgo workspace navigation']);
    // PathAlias invalidates route_match when a destination changes, even
    // though the menu link and the current request path may stay the same.
    $cache = (new CacheableMetadata())
      ->addCacheContexts(['user.roles:authenticated', 'languages:language_interface'])
      ->addCacheTags(['route_match']);

    $account_links = $is_authenticated
      ? [
        'account' => [
          '#type' => 'link',
          '#title' => $this->t('My account'),
          '#url' => Url::fromRoute('entity.user.canonical', ['user' => $this->currentUser->id()]),
        ],
        'logout' => [
          '#type' => 'link',
          '#title' => $this->t('Log out'),
          '#url' => Url::fromRoute('user.logout'),
        ],
      ]
      : [
        'login' => [
          '#type' => 'link',
          '#title' => $login_label,
          '#url' => Url::fromRoute('user.login'),
          '#attributes' => [
            'aria-label' => $login_label,
            'class' => [
              'ddbgo-workspace-navigation__link',
              'ddbgo-workspace-navigation__link--account',
            ],
          ],
        ],
      ];

    $build = [
      '#theme' => 'ddbgo_workspace_navigation',
      '#items' => $is_authenticated ? $this->buildMenus($cache) : [],
      '#is_authenticated' => $is_authenticated,
      '#account_label' => $is_authenticated ? $this->currentUser->getDisplayName() : $login_label,
      '#account_links' => $account_links,
      '#attached' => [
        'library' => ['ddbgo_gin/workspace_navigation'],
      ],
    ];
    $cache->applyTo($build);
    return $build;
  }

  /**
   * Builds all levels of each permitted menu, including collapsed branches.
   */
  private function buildMenus(CacheableMetadata $cache): array {
    $cache->addCacheContexts(['route', 'url.path', 'user', 'user.permissions', 'user.roles:ddb_team'])
      ->addCacheTags(['user:' . $this->currentUser->id()]);
    $active_bundle = $this->bundleResolver->fromRoute();
    $request = $this->requestStack->getCurrentRequest();
    $current_path = rtrim($request->getBasePath() . $request->getPathInfo(), '/') ?: '/';
    $items = [];
    foreach (self::MENUS as $id => $label) {
      if (!$this->canViewMenu($id)) {
        continue;
      }

      $parameters = (new MenuTreeParameters())->excludeRoot()->onlyEnabledLinks();
      $tree = $this->menuTree->load($id, $parameters);
      $tree = $this->menuTree->transform($tree, [
        ['callable' => 'menu.default_tree_manipulators:checkAccess'],
        ['callable' => 'menu.default_tree_manipulators:generateIndexAndSort'],
      ]);
      $menu = $this->menuTree->build($tree);
      // Core omits the menu tag on empty trees. Keep both that tag and the
      // access results even when there will be no child render array.
      $cache->addCacheTags(['config:system.menu.' . $id])
        ->addCacheableDependency(CacheableMetadata::createFromRenderArray($menu));
      if (empty($menu['#items'])) {
        continue;
      }

      $menu['#theme'] = 'menu__ddbgo_gin';
      $has_current_link = $this->markCurrentLinks($menu['#items'], $current_path, $cache);
      $items[] = [
        'id' => $id,
        'label' => $label,
        'menu' => $menu,
        'active' => $active_bundle !== NULL ? $id === $active_bundle : $has_current_link,
      ];
    }
    return $items;
  }

  /**
   * Keeps settings restricted even if another role receives its menu grant.
   */
  private function canViewMenu(string $id): bool {
    if (!$this->currentUser->hasPermission("view ddbgo workspace $id")) {
      return FALSE;
    }
    if ($id !== 'einstellungen' || $this->currentUser->hasRole('ddb_team')) {
      return TRUE;
    }

    // Let Core decide who has full administrator access, including user 1
    // only when the site's access policies actually grant it.
    $permissions = $this->accessPolicyProcessor->processAccessPolicies($this->currentUser)->getItem();
    return $permissions && $permissions->isAdmin();
  }

  /**
   * Marks exact destinations before rendering, without query-string matching.
   *
   * Generated URLs retain language prefixes and aliases. The url.path cache
   * context separates different request paths that resolve to the same route.
   */
  private function markCurrentLinks(array &$items, string $current_path, CacheableMetadata $cache): bool {
    $has_current_link = FALSE;
    foreach ($items as &$item) {
      $url = $item['url'];
      $item['ddbgo_current'] = FALSE;
      $is_control = $url->isRouted() && in_array($url->getRouteName(), ['<nolink>', '<button>'], TRUE);
      if (!$url->isExternal() && !$is_control) {
        $generated = $url->toString(TRUE);
        $cache->addCacheableDependency($generated);
        $path = parse_url($generated->getGeneratedUrl(), PHP_URL_PATH);
        $item['ddbgo_current'] = (rtrim($path ?? '', '/') ?: '/') === $current_path;
      }
      $has_current_link = $this->markCurrentLinks($item['below'], $current_path, $cache)
        || $item['ddbgo_current'] || $has_current_link;
    }
    return $has_current_link;
  }

}
