<?php

namespace Drupal\maestro_ai_task\Hook;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\maestro\Engine\MaestroEngine;
use Drupal\maestro_ai_task\MaestroAiTaskAPI\MaestroAiTaskAPI;

/**
 * Token hook implementations for maestro_ai_task.
 */
class MaestroAiTaskTokenHooks {

  use StringTranslationTrait;

  public function __construct(
    protected ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Implements hook_token_info_alter().
   */
  #[Hook('token_info_alter')]
  public function tokenInfoAlter(&$data): void {
    // Add the rendering token for the AI task entity.
    $existing_description = $data['tokens']['maestro']['render-entity-identifier']['description'];
    $data['tokens']['maestro']['render-entity-identifier']['description'] =
      $existing_description . ' ' .
      $this->t('Use the Render Maestro AI Task Entity for Maestro AI Task entities.');

    $data['tokens']['maestro']['render_ai_task_entity'] = [
      'name' => $this->t('Render Maestro AI Task Entity'),
      'description' =>
        $this->t('Renders a Maestro AI task entity. Example: maestro:ai_task_entity:unique_id_ai_task_entity:render_as:optional_process_id. ') .
        $this->t('"render_as" can be "text", "base_64_image_url" or have a custom written mechanism. "text" should be used for default. "optional_process_id" is only required if you need to explicitly pull from an existing process.') .
        $this->t('If you render an entity and send it to a chatbot or image processor as Base64, you will most likely exceed your AI provider\'s allowable token size.'),
    ];
  }

  /**
   * Implements hook_tokens().
   */
  #[Hook('tokens')]
  public function tokens($type, $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
    $replacements = [];

    if ($type == 'maestro' && !empty($data['maestro'])) {
      $queueID = $data['maestro']['queueID'];
      $processID = MaestroEngine::getProcessIdFromQueueId($queueID);
      $replace = '';
      foreach ($tokens as $name => $original) {
        $token_parts = explode(':', $name);
        if (count($token_parts) > 1 && $token_parts[0] == 'render_ai_task_entity') {
          $unique_id = $token_parts[1];
          $render_as = $token_parts[2];
          // Optional. If not provided, use the process ID from the queue ID.
          $processID = $token_parts[3] ?? $processID;
          $storage_entity = MaestroAiTaskAPI::getAiStorageEntityByUniqueId($unique_id, $processID);
          if ($storage_entity) {
            $entity = current($storage_entity);
            $entity_value = MaestroAiTaskAPI::getAiStorageValueByUniqueId($unique_id, $processID);
            if ($entity_value) {
              if ($render_as == 'text') {
                $replace = $entity_value;
                $replacements[$original] = $replace;
              }
              elseif ($render_as == 'base_64_image_url') {
                $file_info = MaestroAiTaskAPI::convertBase64AiStorageImageToFile($unique_id, $processID);
                if (count($file_info)) {
                  $replace = $file_info['file'];
                }
                $replacements[$original] = $replace;
              }
              else {
                // Offload to a maestro ai task hook to render the entity.
                $replace = $this->moduleHandler->invokeAll('maestro_ai_task_render_ai_entity', [$entity, $render_as, $queueID]);
                $replacements[$original] = $replace;
              }
            }
          }
        }
      }
    }
    return $replacements;
  }

}
