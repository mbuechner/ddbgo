<?php

/**
 * @file
 * Workspace regression for a fresh, disposable SQLite site (see README).
 *
 * Creates test roles, menus, links and a node. Use separate installations
 * with and without the legacy toolbar. No site configuration is imported.
 */

declare(strict_types=1);

use Drupal\Core\Cache\Cache;
use Drupal\Core\Session\UserSession;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\path_alias\Entity\PathAlias;
use Drupal\system\Entity\Menu;
use Drupal\user\Entity\Role;
use Symfony\Component\HttpFoundation\Request;

if (PHP_SAPI !== 'cli' || getenv('DDBGO_WORKSPACE_TEST') !== '1'
  || Drupal::database()->driver() !== 'sqlite' || Drupal::config('system.site')->get('name') !== 'NavProbe') {
  throw new RuntimeException('Run only on a disposable NavProbe SQLite test site.');
}

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
  if (!$ok) {
    throw new RuntimeException($message);
  }
  $checks++;
};

$menus = [
  'start' => 'DDBgo',
  'kwe' => 'KWE',
  'aggregator' => 'Aggregator',
  'person' => 'Person',
  'bestand' => 'Bestand',
  'einstellungen' => 'Einstellungen',
];
$check(!Menu::loadMultiple(array_keys($menus)) && !Role::load('ddb_team'), 'Use a fresh test database.');
$permissions = Drupal::service('user.permissions')->getPermissions();
foreach ($menus as $id => $label) {
  $check(($permissions["view ddbgo workspace $id"]['provider'] ?? NULL) === 'ddbgo_gin', "Permission for $id");
  Menu::create(['id' => $id, 'label' => "Source $id"])->save();
}

$settings = 'view ddbgo workspace einstellungen';
$role = static function (string $id, array $grants, bool $admin = FALSE): void {
  Role::create(['id' => $id, 'label' => $id, 'is_admin' => $admin])->grantPermissions($grants)->save();
};
$role('limited', ['view ddbgo workspace start', 'view ddbgo workspace person']);
$role('ddb_team_login_admin', ['administer users', $settings]);
$role('ddb_team', [$settings]);
$role('nav_admin', [], TRUE);
$authenticated = Role::load('authenticated');
$authenticated->grantPermission('access content')->save();

NodeType::create(['type' => 'nav_page', 'name' => 'Navigation test'])->save();
$node = Node::create(['type' => 'nav_page', 'title' => 'Private', 'status' => 0, 'uid' => 1]);
$node->save();
$link = static function (string $menu, string $title, string $uri, array $options = []): MenuLinkContent {
  $link = MenuLinkContent::create($options + [
    'title' => $title,
    'link' => ['uri' => $uri],
    'menu_name' => $menu,
  ]);
  $link->save();
  return $link;
};
$link('start', 'External', 'https://example.invalid/user');
$parent = $link('start', 'First', 'https://example.invalid/start', ['weight' => -5]);
$link('start', 'Current', 'route:user.page', ['parent' => $parent->getPluginId()]);
$restricted = $link('start', 'Restricted child', 'route:system.admin', ['parent' => $parent->getPluginId()]);
$link('start', 'Hidden branch', 'https://example.invalid/branch', ['parent' => $restricted->getPluginId()]);
$link('kwe', 'Disabled', 'route:user.page', ['enabled' => FALSE]);
$link('kwe', 'KWE list', 'https://example.invalid/kwe');
$link('aggregator', 'Aggregator list', 'https://example.invalid/aggregator');
$link('person', 'Private page', 'entity:node/' . $node->id());
$link('einstellungen', 'Settings link', 'https://example.invalid/settings');

$plugin = Drupal::service('plugin.manager.block')->createInstance('ddbgo_workspace_navigation');
$render = static function (int $uid, array $roles, array $expected, string $path = '/user/?q=1') use ($plugin, $check, $menus): array {
  $account = new UserSession(['uid' => $uid, 'roles' => $roles, 'name' => "Tester $uid"]);
  $switcher = Drupal::service('account_switcher');
  $switcher->switchTo($account);
  Drupal::requestStack()->push(Request::create('http://localhost' . $path));
  try {
    $check($plugin->access($account), 'Account controls are always available.');
    $build = $plugin->build();
    $labels = array_column($build['#items'], 'label', 'id');
    $check($labels === array_intersect_key($menus, array_flip($expected)), "Menus for $uid: " . implode(', ', $labels));
    $check($build['#attached']['library'] === ['ddbgo_gin/workspace_navigation'], 'Only the workspace library is attached.');
    $cache = $build['#cache'];
    $check(!str_contains(implode(' ', $cache['tags']), 'toolbar_menu'), 'No legacy cache tags.');
    $check($cache['max-age'] === Cache::PERMANENT, 'The fixture is cacheable.');

    // Use the same render cache keys for every account and path.
    $build['#cache']['keys'] = ['ddbgo_gin', 'workspace_test'];
    $lookup = $build;
    $required = Drupal::getContainer()->getParameter('renderer.config')['required_cache_contexts'];
    $lookup['#cache']['contexts'] = Cache::mergeContexts($cache['contexts'], $required);
    $html = (string) Drupal::service('renderer')->renderRoot($build);
    $check(Drupal::service('render_cache')->get($lookup) !== FALSE, "Render cache hit for $uid");
    $check((string) Drupal::service('renderer')->renderRoot($lookup) === $html, 'Repeat render with a warm cache.');
    foreach (array_keys($menus) as $id) {
      $check(str_contains($html, 'aria-controls="ddbgo-workspace-navigation-' . $id . '"') === isset($labels[$id]), "Button visibility for $id");
    }
    $check(!str_contains($html, 'Disabled') && !str_contains($html, 'toolbar-menu'), 'No disabled links or toolbar markup.');
    if ($uid) {
      $check(str_contains($html, "Tester $uid") && str_contains($html, 'href="/user/' . $uid . '"') && str_contains($html, '/user/logout'), 'Personal account and logout.');
      $check(!array_diff(['user', 'user.permissions', 'user.roles:ddb_team', 'route', 'url.path'], $cache['contexts']), 'Account, role and active path contexts.');
      $check(in_array("user:$uid", $cache['tags'], TRUE), 'Name changes invalidate account markup.');
    }
    else {
      $check(str_contains($html, '/user/login') && !str_contains($html, '<button'), 'Anonymous login link only.');
    }
    return [$html, $cache];
  }
  finally {
    Drupal::requestStack()->pop();
    $switcher->switchBack();
  }
};

$render(0, ['anonymous'], []);
$render(2, ['authenticated'], []);
[$limited, $cache] = $render(3, ['authenticated', 'limited'], ['start']);
$check(in_array('config:system.menu.person', $cache['tags'], TRUE) && in_array('node:' . $node->id(), $cache['tags'], TRUE), 'Access dependencies survive a fully denied tree.');
$check(!str_contains($limited, 'Restricted child') && !str_contains($limited, 'Hidden branch') && !str_contains($limited, 'Private page'), 'Filter inaccessible links and their descendants.');
$check(str_contains($limited, 'First') && strpos($limited, 'First') < strpos($limited, 'External'), 'Sort by weight.');
$check(str_contains($limited, 'title="First"'), 'Top-level links retain their title attributes.');
$check(substr_count($limited, 'aria-current="page"') === 1 && str_contains($limited, 'aria-current="true"'), 'Only the internal nested link and its section are active.');

$regular = ['start', 'kwe', 'aggregator', 'person', 'bestand'];
$authenticated->grantPermissions(array_map(static fn ($id) => "view ddbgo workspace $id", $regular))->save();
[, $cache] = $render(2, ['authenticated'], ['start', 'kwe', 'aggregator']);
$check(in_array('config:system.menu.bestand', $cache['tags'], TRUE), 'An empty menu can gain its first link.');
$link('bestand', 'New entry', 'https://example.invalid/bestand');
$visible = ['start', 'kwe', 'aggregator', 'bestand'];
$render(2, ['authenticated'], $visible);
$node->setPublished()->save();
// Simulate the next request without clearing Drupal's render cache.
Drupal::entityTypeManager()->getAccessControlHandler('node')->resetCache();
$render(2, ['authenticated'], $regular);
$render(6, ['authenticated', 'ddb_team_login_admin'], $regular);
[$editor] = $render(4, ['authenticated', 'ddb_team'], array_keys($menus));
$check(!str_contains($editor, 'Restricted child'), 'Editor menu rights do not grant route access.');
[$admin] = $render(5, ['authenticated', 'nav_admin'], array_keys($menus));
$check(str_contains($admin, 'Restricted child') && str_contains($admin, 'Hidden branch'), 'A non-UID-1 administrator can access the entire branch.');
[$other] = $render(2, ['authenticated'], $regular, '/search/kwe');
$check(str_contains($other, 'item--kwe has-active-link') && !str_contains($other, 'aria-current="page"'), 'A bundle can be active without an exact link.');
$alias = PathAlias::create(['path' => '/node/' . $node->id(), 'alias' => '/profile']);
$alias->save();
[$profile] = $render(2, ['authenticated'], $regular, '/profile/?page=1');
$check(str_contains($profile, 'item--person has-active-link') && str_contains($profile, 'aria-current="page"'), 'Alias, trailing slash and query string.');
$alias->setAlias('/profile-new')->save();
[$changed] = $render(2, ['authenticated'], $regular, '/profile/?page=1');
$check(str_contains($changed, 'href="/profile-new"') && !str_contains($changed, 'aria-current="page"'), 'An alias change invalidates the cached destination and active state.');
$render(0, ['anonymous'], []);
Role::load('ddb_team')->revokePermission($settings)->save();
$render(4, ['authenticated', 'ddb_team'], $regular);
$authenticated->revokePermission('view ddbgo workspace kwe')->save();
$render(2, ['authenticated'], ['start', 'aggregator', 'person', 'bestand']);

$unrelated = ['administration' => [], 'toolbar_menu_other' => [], 'user' => []];
$tabs = $unrelated;
foreach (array_keys($menus) as $id) {
  $tabs['toolbar_menu_' . $id] = [];
}
Drupal::moduleHandler()->invoke('ddbgo_gin', 'toolbar_alter', [&$tabs]);
$check($tabs === $unrelated, 'Only duplicate workspace tabs are removed.');

echo "PASS: $checks navigation checks on Drupal " . Drupal::VERSION . ".\n";
