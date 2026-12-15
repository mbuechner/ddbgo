<?php

/**
 * @file
 * Post updates for DDBgo Gin.
 */

declare(strict_types=1);

use Drupal\ddbgo_gin\Update\BodyFieldMigration;

/**
 * Convert the page and basic block bodies to long text without summaries.
 */
function ddbgo_gin_post_update_body_text_long(): void {
  // Core's text_update_11001 must have run before loading the old field type.
  (new BodyFieldMigration())->run();
}
