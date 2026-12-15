<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ddbgo_gin\Status\RecordStatus;
use Drupal\ddbgo_gin\Status\StatusMigration;
use Drupal\node\NodeInterface;

/**
 * Reports the build version and protects unfinished status migrations.
 */
final class StatusHooks {

  public function __construct(
    private readonly ModuleExtensionList $moduleList,
    private readonly StatusMigration $migration,
    private readonly StateInterface $state,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   */
  #[Hook('runtime_requirements')]
  public function runtimeRequirements(): array {
    if ($this->migration->isPending()) {
      return $this->migrationError();
    }

    return [
      'ddbgo_gin' => [
        'title' => new TranslatableMarkup('DDBgo {{version}}'),
        'value' => new TranslatableMarkup('Git Tag: <a href="https://github.com/mbuechner/ddbgo/releases/tag/{{version}}">{{version}}</a>; Git Commit: <a href="https://github.com/mbuechner/ddbgo/commit/{{commitid}}">{{commitid}}</a>'),
        'description' => new TranslatableMarkup('DDBgo is installed correctly (%module).', [
          '%module' => $this->moduleList->getPath('ddbgo_gin'),
        ]),
        'severity' => RequirementSeverity::Info,
      ],
    ];
  }

  /**
   * Implements hook_update_requirements().
   */
  #[Hook('update_requirements')]
  public function updateRequirements(): array {
    return $this->migration->isPending() ? $this->migrationError() : [];
  }

  /**
   * Points operators to the last release with the migration commands.
   */
  private function migrationError(): array {
    return [
      'ddbgo_gin' => [
        'title' => new TranslatableMarkup('DDBgo status migration'),
        'value' => new TranslatableMarkup('Incomplete'),
        'description' => new TranslatableMarkup('Complete the status migration with DDBgo v11.1.0 before upgrading. See STATUS-MIGRATION.md in that release.'),
        'severity' => RequirementSeverity::Error,
      ],
    ];
  }

  /**
   * Implements hook_node_presave() and hook_node_predelete().
   *
   * Respect the write lock on backups taken during the v11.1.0 migration.
   */
  #[Hook('node_presave')]
  #[Hook('node_predelete')]
  public function protectNodeWrites(NodeInterface $node): void {
    if (in_array($node->bundle(), RecordStatus::BUNDLES, TRUE)
      && $this->state->get('ddbgo_gin.status_migrating')) {
      throw new \RuntimeException('Node writes are blocked. Complete the status migration with DDBgo v11.1.0.');
    }
  }

}
