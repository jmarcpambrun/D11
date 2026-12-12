<?php

namespace Drupal\maestro_webform\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\maestro\Engine\MaestroEngine;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Token hook implementations for maestro_webform.
 */
class MaestroWebformTokenHooks {

  use StringTranslationTrait;

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected RequestStack $requestStack,
  ) {}

  /**
   * Implements hook_token_info().
   *
   * Declares the 'maestro-webform' token type a global type with no
   * 'needs-data' requirement so it appears in the Webform element editor token
   * browser.
   *
   * Tokens resolve entity identifier field values by reading the Maestro
   * sitewide token from the current request URL, so no $data context is
   * needed at render time.
   *
   * Token format: [maestro-webform:entity-field:unique_id:field_name]
   *   entity-field fixed token name (literal, always present)
   *   unique_id    the Entity Identifier machine name configured on the task
   *   field_name   the node field machine name or webform submission element
   *                key
   */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    $type = [
      'name' => $this->t('Maestro (Webform task)'),
      'description' => $this->t('Tokens resolved from Maestro entity identifiers when a webform is rendered via a Maestro task URL. These tokens read the sitewide Maestro token from the URL query string - no extra context required. Use format: [maestro-webform:entity-field:unique_id:field_name].'),
      // No 'needs-data': context is derived from the request URL at runtime.
    ];

    $tokens['entity-field'] = [
      'name' => $this->t('Entity Identifier field value'),
      'description' => $this->t('Returns a field value from the entity tracked by a Maestro entity identifier. Format: [maestro-webform:entity-field:unique_id:field_name] - replace unique_id with the identifier machine name configured on the Maestro task, and field_name with the node field or webform element key (e.g. title, field_first_name). Example: [maestro-webform:entity-field:new_article:title].'),
      'dynamic' => TRUE,
    ];

    return [
      'types' => ['maestro-webform' => $type],
      'tokens' => ['maestro-webform' => $tokens],
    ];
  }

  /**
   * Implements hook_tokens().
   *
   * Resolves 'maestro-webform' tokens and, as a fallback, the legacy
   * 'maestro:entity-identifier:unique_id:field_name' format (which still works
   * in notification context via core maestro.module but is also handled here
   * for the webform task URL context when $data['maestro'] is absent).
   *
   * In both cases the queue/process context is derived from the Maestro
   * sitewide token query parameter on the current request URL.
   */
  #[Hook('tokens')]
  public function tokens($type, $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
    $replacements = [];

    $handles_maestro_webform = ($type === 'maestro-webform');
    // Also handle the 'maestro' type when core maestro.module has no context
    // set.
    $handles_maestro_fallback = ($type === 'maestro' && empty($data['maestro']));

    if (!$handles_maestro_webform && !$handles_maestro_fallback) {
      return $replacements;
    }

    $sitewideToken = $this->configFactory->get('maestro.settings')->get('maestro_sitewide_token');
    if (empty($sitewideToken)) {
      return $replacements;
    }

    $tokenValue = $this->requestStack->getCurrentRequest()->query->get($sitewideToken, '');
    if (empty($tokenValue)) {
      return $replacements;
    }

    // Vary cache per unique maestro task URL so each task's entity values are
    // rendered and cached independently.
    $bubbleable_metadata->addCacheContexts(['url.query_args:' . $sitewideToken]);

    $queueID = MaestroEngine::getQueueIdFromToken($tokenValue);
    if (!$queueID) {
      return $replacements;
    }

    $processID = MaestroEngine::getProcessIdFromQueueId($queueID);
    if (!$processID) {
      return $replacements;
    }

    foreach ($tokens as $name => $original) {
      $parts = explode(':', $name);

      if ($handles_maestro_webform) {
        // Primary format shown in the token browser:
        // [maestro-webform:entity-field:unique_id:field_name]
        // parts[0]=entity-field  parts[1]=unique_id  parts[2]=field_name.
        if (count($parts) === 3 && $parts[0] === 'entity-field') {
          $value = _maestro_webform_resolve_entity_field($processID, $parts[1], $parts[2]);
          if ($value !== NULL) {
            $replacements[$original] = $value;
          }
        }
        // Short-hand (typed directly, not via browser):
        // [maestro-webform:unique_id:field_name].
        elseif (count($parts) === 2 && $parts[0] !== 'entity-field') {
          $value = _maestro_webform_resolve_entity_field($processID, $parts[0], $parts[1]);
          if ($value !== NULL) {
            $replacements[$original] = $value;
          }
        }
      }
      elseif ($handles_maestro_fallback) {
        // Legacy fallback: [maestro:entity-identifier:unique_id:field_name].
        if (count($parts) === 3 && $parts[0] === 'entity-identifier') {
          $value = _maestro_webform_resolve_entity_field($processID, $parts[1], $parts[2]);
          if ($value !== NULL) {
            $replacements[$original] = $value;
          }
        }
      }
    }

    return $replacements;
  }

}
