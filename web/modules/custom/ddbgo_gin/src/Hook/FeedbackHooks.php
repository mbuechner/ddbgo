<?php

declare(strict_types=1);

namespace Drupal\ddbgo_gin\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ddbgo_gin\Render\GinTheme;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Announces validation errors and flash messages on Gin pages.
 */
final class FeedbackHooks {

  public function __construct(
    private readonly GinTheme $ginTheme,
    private readonly RequestStack $requestStack,
    private readonly MessengerInterface $messenger,
  ) {}

  /**
   * Implements hook_preprocess_html().
   *
   * A failed full-page POST must be recognizable when the document title is
   * read. Peek at the messenger without consuming the error summary. GET pages
   * after a redirect can come from Dynamic Page Cache; their individual messages
   * are instead announced from the session-specific status_messages placeholder.
   */
  #[Hook('preprocess_html')]
  public function preprocessHtml(array &$variables): void {
    $request = $this->requestStack->getCurrentRequest();
    if (!$request->isMethod('POST') || $request->isXmlHttpRequest()
      || !$this->ginTheme->isActive('gin') || !$this->messenger->messagesByType('error')) {
      return;
    }

    // Preserve the original page/site title and its escaping. Unsafe-method
    // responses are not page-cached; also keep this render metadata explicit.
    $variables['head_title'] = ['feedback' => new TranslatableMarkup('Fehler')] + $variables['head_title'];
    $variables['#cache']['max-age'] = 0;
  }

  /**
   * Implements hook_preprocess_status_messages().
   *
   * Mark only server-rendered Gin messages. This hook runs in Core's per-session
   * lazy placeholder, including cached redirect destinations. Attaching the
   * behavior here avoids putting flash-message state in the cached page. AJAX
   * responses retain Core/Gin's existing announcement and focus handling.
   */
  #[Hook('preprocess_status_messages')]
  public function preprocessStatusMessages(array &$variables): void {
    if (!$this->ginTheme->isActive('gin') || $this->requestStack->getCurrentRequest()->isXmlHttpRequest()
      || !array_filter($variables['message_list'] ?? [])) {
      return;
    }

    $variables['attributes']['data-ddbgo-page-messages'] = '';
    $variables['attributes']['tabindex'] = -1;
    $variables['#attached']['library'][] = 'ddbgo_gin/page_feedback';
  }

}
