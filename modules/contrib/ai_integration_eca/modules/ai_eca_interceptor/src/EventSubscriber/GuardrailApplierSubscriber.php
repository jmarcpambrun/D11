<?php

declare(strict_types=1);

namespace Drupal\ai_eca_interceptor\EventSubscriber;

use Drupal\ai\Event\PreGenerateResponseEvent;
use Drupal\ai\EventSubscriber\GuardrailsEventSubscriber;
use Drupal\ai\OperationType\InputInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Applies pre-generate guardrails that were attached during ECA processing.
 *
 * The core GuardrailsEventSubscriber runs at priority 10, so it always fires
 * before ECA's DynamicSubscriber, which runs the ECA actions at priority 0. If
 * an ECA action attaches a guardrail set via AttachGuardrailSetAction, the core
 * subscriber never sees that set.
 *
 * This subscriber therefore runs at priority -10 — after ECA has finished,
 * before the reroute subscriber at -100 — and delegates to the core subscriber
 * to apply exactly the sets that core has not been given.
 *
 * Guardrail results do not name the set they belong to, so they cannot tell
 * which sets core was given. Two more listeners record that directly, right
 * before (11) and right after (9) the core subscriber.
 *
 * Post-generate guardrails are unaffected because they fire on a separate
 * event (PostGenerateResponseEvent) where all guardrail sets are already
 * present on the input object.
 */
class GuardrailApplierSubscriber implements EventSubscriberInterface {

  /**
   * What the core subscriber was given, for each request in progress.
   *
   * Keyed by the event object, so nested requests and requests in other fibers
   * have their own record, and a record disappears together with its event if
   * an exception ends the request before ::applyDeferredGuardrails() runs.
   *
   * @var \WeakMap<\Drupal\ai\Event\PreGenerateResponseEvent, array{input: \Drupal\ai\OperationType\InputInterface, sets: \Drupal\ai\Guardrail\AiGuardrailSetInterface[], forced_output: \Drupal\ai\OperationType\OutputInterface|null, stopped: bool}>
   */
  private \WeakMap $records;

  /**
   * Constructs the subscriber.
   */
  public function __construct(
    protected readonly GuardrailsEventSubscriber $guardrailsSubscriber,
  ) {
    $this->records = new \WeakMap();
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      PreGenerateResponseEvent::EVENT_NAME => [
        ['recordCoreGuardrailSets', 11],
        ['recordCoreStop', 9],
        ['applyDeferredGuardrails', -10],
      ],
    ];
  }

  /**
   * Records the guardrail sets that the core subscriber is about to be given.
   *
   * This runs before core rather than after it, so that a set which another
   * listener attaches in between counts as not given. It may then run twice,
   * but it is never skipped.
   */
  public function recordCoreGuardrailSets(PreGenerateResponseEvent $event): void {
    $input = $event->getInput();
    if (!$input instanceof InputInterface) {
      return;
    }
    $this->records[$event] = [
      'input' => $input,
      'sets' => $input->getGuardrailSets(),
      'forced_output' => $event->getForcedOutputObject(),
      'stopped' => FALSE,
    ];
  }

  /**
   * Records whether the core subscriber has stopped the request.
   *
   * Core stops a request by forcing an output. Outputs forced earlier, or later
   * by an ECA action, do not come from a guardrail and are still guarded.
   */
  public function recordCoreStop(PreGenerateResponseEvent $event): void {
    $record = $this->records[$event] ?? NULL;
    if ($record !== NULL && $event->getForcedOutputObject() !== $record['forced_output']) {
      $record['stopped'] = TRUE;
      $this->records[$event] = $record;
    }
  }

  /**
   * Applies the pre-generate guardrails of the sets core has not been given.
   */
  public function applyDeferredGuardrails(PreGenerateResponseEvent $event): void {
    $record = $this->records[$event] ?? NULL;
    unset($this->records[$event]);
    $input = $event->getInput();
    if (!$input instanceof InputInterface || ($record !== NULL && $record['stopped'])) {
      return;
    }
    $sets = $input->getGuardrailSets();
    // If a listener has replaced the input, core has not checked this one.
    $applied = $record !== NULL && $record['input'] === $input ? $record['sets'] : [];
    $pending = array_diff_key($sets, $applied);
    if ($pending === []) {
      return;
    }
    // Core applies every set on the input, so expose only the pending ones to
    // it. The post-generate guardrails need all sets again afterwards.
    $input->setGuardrailSets($pending);
    try {
      $this->guardrailsSubscriber->applyOperationPreGenerateGuardrails($event);
    }
    finally {
      $input->setGuardrailSets($sets);
    }
  }

}
