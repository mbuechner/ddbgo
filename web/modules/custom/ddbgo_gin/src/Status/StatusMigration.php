<?php

namespace Drupal\ddbgo_gin\Status;

use Drupal\Core\State\StateInterface;
use Drupal\Core\Update\UpdateHookRegistry;

/**
 * Detects databases that still need the migration in DDBgo v11.1.0.
 */
final class StatusMigration {

  public const UPDATE = 11002;

  public function __construct(
    private readonly StateInterface $state,
    private readonly UpdateHookRegistry $updates,
  ) {}

  /**
   * The schema version advances before the import and reindexing finish.
   */
  public function isPending(): bool {
    return $this->updates->getInstalledVersion('ddbgo_gin') < self::UPDATE
      || $this->state->get('ddbgo_gin.status_migrating', FALSE);
  }

}
