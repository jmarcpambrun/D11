<?php

declare(strict_types=1);

namespace Drupal\ai_agents\Exception;

use Drupal\ai\Exception\AiExceptionInterface;

/**
 * Thrown when a disabled AI agent is asked to run.
 */
class AgentDisabledException extends \Exception implements AiExceptionInterface {
}
