<?php

declare(strict_types=1);

namespace Drupal\ai_agents\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ai_agents\AiAgentInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Enables and disables AI agents from the agent list.
 */
final class AiAgentStatusController extends ControllerBase {

  /**
   * Enables an AI agent.
   *
   * @param \Drupal\ai_agents\AiAgentInterface $ai_agent
   *   The AI agent.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect to the agent list.
   */
  public function enable(AiAgentInterface $ai_agent): RedirectResponse {
    $ai_agent->enable()->save();
    $this->messenger()->addStatus($this->t('The AI agent %label is enabled.', ['%label' => $ai_agent->label()]));
    return $this->redirect('entity.ai_agent.collection');
  }

  /**
   * Disables an AI agent.
   *
   * @param \Drupal\ai_agents\AiAgentInterface $ai_agent
   *   The AI agent.
   *
   * @return \Symfony\Component\HttpFoundation\RedirectResponse
   *   A redirect to the agent list.
   */
  public function disable(AiAgentInterface $ai_agent): RedirectResponse {
    $ai_agent->disable()->save();
    $this->messenger()->addStatus($this->t('The AI agent %label is disabled.', ['%label' => $ai_agent->label()]));
    return $this->redirect('entity.ai_agent.collection');
  }

}
