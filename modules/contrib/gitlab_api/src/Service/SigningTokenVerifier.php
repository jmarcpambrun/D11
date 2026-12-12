<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Service;

use Drupal\Component\Datetime\TimeInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Verifies webhook signatures made with GitLab signing tokens.
 *
 * GitLab follows the Standard Webhooks scheme. The signed content is
 * "{webhook-id}.{webhook-timestamp}.{raw body}", the HMAC-SHA256 key is the
 * signing token without its "whsec_" prefix, base64-decoded. The
 * webhook-signature header holds space-separated "v1,{base64 HMAC}" entries.
 *
 * @see https://docs.gitlab.com/user/project/integrations/webhooks/#signing-tokens
 * @see https://www.standardwebhooks.com/
 */
final class SigningTokenVerifier {

  /**
   * Maximum difference in seconds between the timestamp and the server clock.
   *
   * It applies in both directions and limits how long a captured request can
   * be replayed.
   */
  public const TIMESTAMP_TOLERANCE = 300;

  private const TOKEN_PREFIX = 'whsec_';
  private const SIGNATURE_VERSION = 'v1';

  public function __construct(
    private readonly TimeInterface $time,
  ) {}

  /**
   * Verifies the signature headers of a request.
   *
   * @param string[] $tokens
   *   The signing tokens, with or without the "whsec_" prefix. The request is
   *   valid when any "v1" signature entry matches any of them.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The webhook request.
   *
   * @return \Drupal\gitlab_api\Service\SigningTokenResult
   *   Valid, or the reason the request failed verification.
   */
  public function verify(array $tokens, Request $request): SigningTokenResult {
    $id = (string) $request->headers->get('webhook-id');
    $timestamp = (string) $request->headers->get('webhook-timestamp');
    if ($id === '' || $timestamp === '' || !$request->headers->has('webhook-signature')) {
      return SigningTokenResult::MissingHeaders;
    }
    if (!ctype_digit($timestamp)) {
      return SigningTokenResult::InvalidTimestamp;
    }
    if (abs($this->time->getCurrentTime() - (int) $timestamp) > self::TIMESTAMP_TOLERANCE) {
      return SigningTokenResult::TimestampOutOfTolerance;
    }

    $signatures = [];
    foreach (explode(' ', (string) $request->headers->get('webhook-signature')) as $entry) {
      [$version, $signature] = explode(',', $entry, 2) + [1 => ''];
      if ($version === self::SIGNATURE_VERSION && $signature !== '') {
        $signatures[] = $signature;
      }
    }
    if ($signatures === []) {
      return SigningTokenResult::NoMatchingSignature;
    }

    $content = $id . '.' . $timestamp . '.' . $request->getContent();
    foreach ($tokens as $token) {
      $token = trim($token);
      if (str_starts_with($token, self::TOKEN_PREFIX)) {
        $token = substr($token, strlen(self::TOKEN_PREFIX));
      }
      $key = base64_decode($token, TRUE);
      if ($key === FALSE || $key === '') {
        continue;
      }
      $expected = base64_encode(hash_hmac('sha256', $content, $key, TRUE));
      foreach ($signatures as $signature) {
        if (hash_equals($expected, $signature)) {
          return SigningTokenResult::Valid;
        }
      }
    }
    return SigningTokenResult::NoMatchingSignature;
  }

}
