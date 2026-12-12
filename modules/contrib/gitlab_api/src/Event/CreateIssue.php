<?php

namespace Drupal\gitlab_api\Event;

use Drupal\Component\EventDispatcher\Event;
use Drupal\webform\WebformSubmissionInterface;

/**
 * Dispatches after the Webform handler created a new issue.
 *
 * @package Drupal\gitlab_api\Event
 */
class CreateIssue extends Event {
  /**
   * The webform submission entity.
   *
   * @var \Drupal\webform\WebformSubmissionInterface
   */
  protected WebformSubmissionInterface $webformSubmission;

  /**
   * The created issue from the GitLab API.
   *
   * @var array
   */
  protected array $issue;

  /**
   * CreateIssue Event constructor.
   *
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The webform submission entity.
   * @param array $issue
   *   The created issue from the GitLab API.
   */
  public function __construct(WebformSubmissionInterface $webform_submission, array $issue) {
    $this->webformSubmission = $webform_submission;
    $this->issue = $issue;
  }

  /**
   * Gets the webform submission entity.
   *
   * @return \Drupal\webform\WebformSubmissionInterface
   *   The webform submission entity.
   */
  public function getWebformSubmission(): WebformSubmissionInterface {
    return $this->webformSubmission;
  }

  /**
   * Gets the created issue from the GitLab API.
   *
   * @return array
   *   The created issue from the GitLab API.
   */
  public function getIssue(): array {
    return $this->issue;
  }

}
