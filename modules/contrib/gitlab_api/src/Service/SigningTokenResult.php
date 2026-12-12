<?php

declare(strict_types=1);

namespace Drupal\gitlab_api\Service;

/**
 * The outcome of a webhook signature check, see SigningTokenVerifier.
 *
 * Each value other than Valid describes the failure for the server log.
 */
enum SigningTokenResult: string {

  case Valid = 'valid';
  case MissingHeaders = 'a webhook-id, webhook-timestamp or webhook-signature header is missing';
  case InvalidTimestamp = 'the webhook-timestamp header is not a Unix timestamp';
  case TimestampOutOfTolerance = 'the webhook-timestamp header is outside the clock tolerance';
  case NoMatchingSignature = 'no signature matches a signing token';

}
