<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\gitlab_api\Service\SignatureVerifier;
use Drupal\gitlab_api\Service\SigningTokenResult;
use Drupal\gitlab_api\Service\SigningTokenVerifier;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Decides whether an incoming GitLab webhook request may be handled at all.
 *
 * This keeps the controller free of authentication concerns: by the time
 * WebhookController::receive() runs, the request is known to be within the
 * flood budget, to target an existing and operational project (enabled and
 * bound to an existing, enabled server), and to be authenticated.
 *
 * A request carrying a webhook-signature header for a project with signing
 * tokens is authenticated by its signature alone: an invalid signature is
 * denied without falling back to the X-Gitlab-Token. A project that requires
 * a signature denies every other request. All remaining requests are
 * authenticated by their X-Gitlab-Token.
 *
 * Every rejection is a plain 403 with no body. The distinct 429/404/401
 * responses this replaces told an unauthenticated caller whether a project
 * exists, whether it is enabled, and whether their token was the only thing
 * wrong — useful for an attacker enumerating projects, useless to GitLab,
 * which only ever retries. Every denial now returns the SAME generic reason
 * so the routed 403 is byte-for-byte identical and carries no indication of
 * which check failed; the specific cause is recorded only in the server logs.
 */
final class WebhookAccessCheck implements AccessInterface {

  private const FLOOD_LIMIT = 50;
  private const FLOOD_WINDOW_SECONDS = 60;

  /**
   * The request attribute carrying the project over to the controller.
   */
  public const PROJECT_ATTRIBUTE = 'gitlab_project';

  /**
   * The uniform reason returned with every denial.
   */
  public const DENY_REASON = 'Access denied.';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FloodInterface $flood,
    private readonly SignatureVerifier $verifier,
    private readonly SigningTokenVerifier $signingVerifier,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Checks access to the webhook endpoint.
   *
   * On success the loaded project is placed on the request so that the
   * controller does not have to load it a second time.
   */
  public function access(RouteMatchInterface $routeMatch, ?Request $request = NULL): AccessResultInterface {
    // Access checks may be run without a request (for example when checking a
    // route by name). There is nothing to authenticate then.
    if ($request === NULL) {
      $this->logger->notice('Webhook access denied: no request to authenticate.');
      return $this->deny();
    }

    $projectId = (string) $routeMatch->getParameter('project');
    $clientIp = $request->getClientIp() ?? '0.0.0.0';
    $floodKey = sprintf('gitlab_api.webhook.%s.%s', $projectId, $clientIp);

    if (!$this->flood->isAllowed($floodKey, self::FLOOD_LIMIT, self::FLOOD_WINDOW_SECONDS)) {
      $this->logger->notice('Webhook flood limit exceeded for project @p from @ip.', [
        '@p' => $projectId,
        '@ip' => $clientIp,
      ]);
      return $this->deny();
    }

    /** @var \Drupal\gitlab_api\Entity\GitlabProjectInterface|NULL $project */
    $project = $this->entityTypeManager->getStorage('gitlab_project')->load($projectId);
    if ($project === NULL) {
      $this->logger->notice('Webhook access denied: unknown project @p from @ip.', [
        '@p' => $projectId,
        '@ip' => $clientIp,
      ]);
      $this->flood->register($floodKey, self::FLOOD_WINDOW_SECONDS);
      return $this->deny();
    }
    if (!$project->isOperational()) {
      $this->logger->notice('Webhook access denied: project @p or its server is disabled or missing, from @ip.', [
        '@p' => $projectId,
        '@ip' => $clientIp,
      ]);
      $this->flood->register($floodKey, self::FLOOD_WINDOW_SECONDS);
      return $this->deny();
    }

    $signingTokens = $project->resolveWebhookSigningTokens();
    if ($signingTokens !== [] && $request->headers->has('webhook-signature')) {
      $result = $this->signingVerifier->verify($signingTokens, $request);
      if ($result !== SigningTokenResult::Valid) {
        $this->flood->register($floodKey, self::FLOOD_WINDOW_SECONDS);
        $this->logger->notice('Webhook signature rejected for project @p from @ip: @reason.', [
          '@p' => $projectId,
          '@ip' => $clientIp,
          '@reason' => $result->value,
        ]);
        return $this->deny();
      }
    }
    elseif ($project->isWebhookSignatureRequired()) {
      $this->flood->register($floodKey, self::FLOOD_WINDOW_SECONDS);
      $message = $signingTokens === []
        ? 'Webhook access denied: project @p requires a signature but has no usable signing token, request from @ip.'
        : 'Webhook access denied: project @p requires a signature, the request from @ip has none.';
      $this->logger->notice($message, [
        '@p' => $projectId,
        '@ip' => $clientIp,
      ]);
      return $this->deny();
    }
    elseif (!$this->verifier->verify($project, $request->headers->get('X-Gitlab-Token'))) {
      $this->flood->register($floodKey, self::FLOOD_WINDOW_SECONDS);
      $this->logger->notice('Webhook secret token mismatch for project @p from @ip.', [
        '@p' => $projectId,
        '@ip' => $clientIp,
      ]);
      return $this->deny();
    }

    $request->attributes->set(self::PROJECT_ATTRIBUTE, $project);

    return AccessResult::allowed()->setCacheMaxAge(0);
  }

  /**
   * Builds a rejection that is never cached and never reused.
   *
   * Every denial carries the same generic reason so the routed 403 is
   * uniform and reveals nothing about which check failed. The caller logs
   * the specific cause before denying.
   */
  private function deny(): AccessResultInterface {
    return AccessResult::forbidden(self::DENY_REASON)->setCacheMaxAge(0);
  }

}
