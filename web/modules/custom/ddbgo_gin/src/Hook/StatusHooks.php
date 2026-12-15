<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Component\Render\FormattableMarkup;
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
        'title' => new TranslatableMarkup('DDBgo'),
        'value' => $this->buildInfo(),
        'description' => new TranslatableMarkup('DDBgo is installed correctly (%module).', [
          '%module' => $this->moduleList->getPath('ddbgo_gin'),
        ]),
        'severity' => RequirementSeverity::Info,
      ],
    ];
  }

  /**
   * Reads the image metadata only when the status report is requested.
   */
  private function buildInfo(): TranslatableMarkup {
    $repository = $this->repositoryUrl();
    $tag = trim((string) getenv('APP_VERSION'));
    $branch = trim((string) getenv('APP_BRANCH'));
    $commit = trim((string) getenv('APP_COMMIT'));

    $ref = NULL;
    if ($tag !== '' && $tag !== 'unknown') {
      $ref = new TranslatableMarkup('Release @tag', [
        '@tag' => $this->buildLink($repository, 'releases/tag/' . rawurlencode($tag), $tag),
      ]);
    }
    elseif ($branch !== '') {
      $ref = new TranslatableMarkup('Branch @branch', ['@branch' => $branch]);
    }

    if (preg_match('/^[0-9a-f]{7,40}$/i', $commit)) {
      $revision = new TranslatableMarkup('Commit @sha', [
        '@sha' => $this->buildLink($repository, 'commit/' . $commit, substr($commit, 0, 12)),
      ]);
      return $ref ? new TranslatableMarkup('@ref · @revision', ['@ref' => $ref, '@revision' => $revision]) : $revision;
    }

    return $ref ?? new TranslatableMarkup('No build information available');
  }

  /**
   * Accepts a repository web URL without credentials, query or fragment.
   */
  private function repositoryUrl(): ?string {
    $url = rtrim(trim((string) getenv('APP_REPOSITORY')), '/');
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($parts['scheme'] ?? '', ['https', 'http'], TRUE)
      || empty($parts['path']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
      return NULL;
    }
    return $url;
  }

  /**
   * Keeps the ref readable when the repository URL is unavailable.
   */
  private function buildLink(?string $repository, string $path, string $label): string|FormattableMarkup {
    if ($repository === NULL) {
      return $label;
    }
    return new FormattableMarkup('<a href=":url">@label</a>', [
      ':url' => $repository . '/' . $path,
      '@label' => $label,
    ]);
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
