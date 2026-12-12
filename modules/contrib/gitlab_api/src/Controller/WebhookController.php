<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Controller;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\Merge;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\gitlab_api\Entity\GitlabProjectInterface;
use Drupal\gitlab_api\Event\GitlabCommentEvent;
use Drupal\gitlab_api\Event\GitlabIssueClosedEvent;
use Drupal\gitlab_api\Event\GitlabIssueCreatedEvent;
use Drupal\gitlab_api\Event\GitlabIssueReopenedEvent;
use Drupal\gitlab_api\Event\GitlabIssueUpdatedEvent;
use Drupal\gitlab_api\Event\GitlabMrEvent;
use Drupal\gitlab_api\Event\GitlabPipelineEvent;
use Drupal\gitlab_api\Event\GitlabPushEvent;
use Drupal\gitlab_api\Event\GitlabTagPushEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Public POST endpoint for GitLab webhooks.
 *
 * Everything that decides whether a request may be handled at all — the flood
 * limit, the project lookup and the X-Gitlab-Token check — lives in
 * \Drupal\gitlab_api\Access\WebhookAccessCheck and has already passed by the
 * time we get here. That check also hands us the project it loaded, so this
 * controller never loads it again.
 *
 * Synchronous flow: coarse event filter → confidential event opt-in → JSON
 * decode → atomic idempotency insert → dispatch the matching Symfony event →
 * return 200. ECA listens directly on the events; there is no queue.
 *
 * Events of confidential issues, of comments on them and of internal comments
 * on any issue or merge request are only dispatched when the project opts in.
 * They are dispatched as the regular issue and comment events, marked
 * confidential. A body that is not a JSON object is logged and dropped.
 * Neither is recorded as seen, so a later delivery of the same event can
 * still be processed.
 *
 * Idempotency: the delivery ID is the first non-empty header of
 * DELIVERY_ID_HEADERS, or the request body when none is sent. GitLab keeps
 * webhook-id (and the legacy Idempotency-Key it equals) stable across retries
 * and "Resend Request". X-Gitlab-Event-UUID is only a fallback for older
 * GitLab versions, because recursive webhooks share it. The stored event_id
 * is the sha256 hash of the project and that ID.
 *
 * A listener that throws is logged and its event_id released again, so a
 * resend from GitLab gets processed. The response is still 200: GitLab
 * disables a webhook after repeated 4xx/5xx responses, and a site-side
 * listener bug must not switch off delivery for the whole project.
 *
 * Budget: GitLab cancels the request after ~10 s by default. Heavy or slow
 * actions (LLM calls, etc.) should be deferred from inside the ECA model
 * (e.g. via the Advanced Queue module) rather than blocking this controller.
 */
final class WebhookController implements ContainerInjectionInterface {

  /**
   * White listed X-Gitlab-Event values; everything else 200-drops silently.
   */
  private const ACCEPTED_EVENTS = [
    'Push Hook',
    'Tag Push Hook',
    'Note Hook',
    'Issue Hook',
    'Merge Request Hook',
    'Pipeline Hook',
    'Confidential Issue Hook',
    'Confidential Note Hook',
  ];

  /**
   * X-Gitlab-Event values only dispatched for projects that opt in.
   */
  private const CONFIDENTIAL_EVENTS = [
    'Confidential Issue Hook',
    'Confidential Note Hook',
  ];

  /**
   * Headers that identify a delivery, in order of preference.
   */
  private const DELIVERY_ID_HEADERS = [
    'webhook-id',
    'Idempotency-Key',
    'X-Gitlab-Event-UUID',
  ];

  public function __construct(
    private readonly Connection $database,
    private readonly EventDispatcherInterface $dispatcher,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    /** @var \Drupal\Core\Logger\LoggerChannelFactoryInterface $logFactory */
    $logFactory = $container->get('logger.factory');

    return new self(
      $container->get('database'),
      $container->get('event_dispatcher'),
      $logFactory->get('gitlab_api'),
    );
  }

  /**
   * Handles an authenticated webhook request.
   *
   * The project comes from the route access check, which loaded it while
   * verifying the request and put it on the request attributes. The argument
   * name has to stay in sync with WebhookAccessCheck::PROJECT_ATTRIBUTE —
   * that is how Drupal matches a request attribute to a controller argument.
   */
  public function receive(GitlabProjectInterface $gitlab_project, Request $request): Response {
    $project = (string) $gitlab_project->id();
    $eventType = (string) $request->headers->get('X-Gitlab-Event', '');
    $body = (string) $request->getContent();

    if (!in_array($eventType, self::ACCEPTED_EVENTS, TRUE)) {
      return new Response('', 200);
    }

    $confidential = in_array($eventType, self::CONFIDENTIAL_EVENTS, TRUE);
    if ($confidential && !$gitlab_project->dispatchesConfidentialEvents()) {
      $this->logger->debug('Skipped @t for @p: the project does not dispatch confidential events.', [
        '@t' => $eventType,
        '@p' => $project,
      ]);
      return new Response('', 200);
    }

    $payload = json_decode($body, TRUE);
    if (!is_array($payload)) {
      $this->logger->warning('Ignored @t for @p: the request body is not a JSON object.', [
        '@t' => $eventType,
        '@p' => $project,
      ]);
      return new Response('', 200);
    }

    $deliveryId = '';
    foreach (self::DELIVERY_ID_HEADERS as $header) {
      $deliveryId = (string) $request->headers->get($header, '');
      if ($deliveryId !== '') {
        break;
      }
    }

    $eventId = $deliveryId !== ''
      ? hash('sha256', $project . ':' . $deliveryId)
      : hash('sha256', $project . ':body:' . $body);

    // Atomic idempotency insert. STATUS_INSERT only on a genuine insert; any
    // other result means we've already processed this event_id.
    $insertResult = $this->database->merge('gitlab_seen_event')
      ->key('event_id', $eventId)
      ->insertFields(['event_id' => $eventId, 'seen_at' => time()])
      ->execute();
    if ($insertResult !== Merge::STATUS_INSERT) {
      return new Response('', 200);
    }

    $event = $this->buildEvent($eventType, $gitlab_project, $payload, $confidential);
    if ($event === NULL) {
      return new Response('', 200);
    }

    $eventShort = (new \ReflectionClass($event))->getShortName();
    $this->logger->info('Dispatching @t (@class) for @p (event @e).', [
      '@t' => $eventType,
      '@class' => $eventShort,
      '@p' => $project,
      '@e' => $eventId,
    ]);

    $start = microtime(TRUE);
    try {
      $this->dispatcher->dispatch($event);
    }
    catch (\Throwable $e) {
      $this->logger->error('Webhook dispatch failure for event @e: @msg at @file:@line<pre>@trace</pre>', [
        '@e' => $eventId,
        '@msg' => $e->getMessage(),
        '@file' => $e->getFile(),
        '@line' => $e->getLine(),
        '@trace' => $e->getTraceAsString(),
      ]);
      // Release the event so a redelivery is processed again, and answer 200
      // so the failure does not count toward GitLab disabling the webhook.
      $this->database->delete('gitlab_seen_event')
        ->condition('event_id', $eventId)
        ->execute();
      return new Response('', 200);
    }

    $duration = (int) ((microtime(TRUE) - $start) * 1000);
    $this->logger->info('Dispatched @t for @p (event @e) in @ms ms.', [
      '@t' => $eventType,
      '@p' => $project,
      '@e' => $eventId,
      '@ms' => $duration,
    ]);

    return new Response('', 200);
  }

  /**
   * Picks the right Symfony event class for a given X-Gitlab-Event header.
   *
   * The confidential variants of the issue and comment webhooks map to the
   * same event classes as the regular ones. "Confidential Note Hook" also
   * covers internal comments on any issue or merge request.
   */
  private function buildEvent(string $eventType, GitlabProjectInterface $project, array $payload, bool $confidential): ?object {
    return match ($eventType) {
      'Push Hook' => new GitlabPushEvent($project, $payload),
      'Tag Push Hook' => new GitlabTagPushEvent($project, $payload),
      'Note Hook', 'Confidential Note Hook' => new GitlabCommentEvent($project, $payload, $confidential),
      'Merge Request Hook' => new GitlabMrEvent($project, $payload),
      'Pipeline Hook' => new GitlabPipelineEvent($project, $payload),
      'Issue Hook', 'Confidential Issue Hook' => $this->buildIssueEvent($project, $payload, $confidential),
      default => NULL,
    };
  }

  /**
   * Issue Hook splits into Created/Updated/Closed/Reopened by action.
   */
  private function buildIssueEvent(GitlabProjectInterface $project, array $payload, bool $confidential): object {
    $action = (string) ($payload['object_attributes']['action'] ?? 'update');
    return match ($action) {
      'open' => new GitlabIssueCreatedEvent($project, $payload, $confidential),
      'close' => new GitlabIssueClosedEvent($project, $payload, $confidential),
      'reopen' => new GitlabIssueReopenedEvent($project, $payload, $confidential),
      default => new GitlabIssueUpdatedEvent($project, $payload, $confidential),
    };
  }

}
