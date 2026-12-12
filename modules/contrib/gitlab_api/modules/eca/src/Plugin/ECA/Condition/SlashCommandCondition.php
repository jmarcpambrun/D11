<?php

declare(strict_types=1);

namespace Drupal\eca_gitlab_api\Plugin\ECA\Condition;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\eca\Attribute\EcaCondition;
use Drupal\eca\Plugin\ECA\Condition\ConditionBase;
use Drupal\eca_gitlab_api\Service\SlashCommandParser;
use Drupal\gitlab_api\Event\GitlabCommentEvent;
use Drupal\gitlab_api\Event\GitlabEventBase;
use Drupal\gitlab_api\Event\GitlabIssueClosedEvent;
use Drupal\gitlab_api\Event\GitlabIssueCreatedEvent;
use Drupal\gitlab_api\Event\GitlabIssueReopenedEvent;
use Drupal\gitlab_api\Event\GitlabIssueUpdatedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * ECA condition that matches a slash command in a GitLab comment body.
 *
 * The vocabulary is defined per-condition (per ECA model) — no project
 * configuration required. Reads the comment body from a token-replaceable
 * text field (default `[event:body]`). On match, exposes
 * [gitlab_slash:command] and [gitlab_slash:arg:<name>] tokens.
 *
 * By default, only commands written by one of the GitLab project's
 * maintainers match, and only in new comments and new issues. Edited
 * comments and issue description changes match only when the model opts in;
 * other issue updates (labels, assignees, closing, reopening) never match.
 */
#[EcaCondition(
  id: 'eca_gitlab_api_slash_command',
  label: new TranslatableMarkup('GitLab: comment matches slash command'),
  category: new TranslatableMarkup('GitLab API'),
  description: new TranslatableMarkup('Evaluates whether a GitLab comment body contains the configured slash command. On match, exposes [gitlab_slash:command] and [gitlab_slash:arg:*] tokens.'),
  version_introduced: '3.0.0',
)]
class SlashCommandCondition extends ConditionBase {

  /**
   * The slash-command parser.
   */
  protected ?SlashCommandParser $parser = NULL;

  /**
   * The gitlab_api logger channel.
   */
  protected ?LoggerInterface $logger = NULL;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->parser = $container->get('eca_gitlab_api.slash_command_parser');
    /** @var \Drupal\Core\Logger\LoggerChannelFactoryInterface $logFactory */
    $logFactory = $container->get('logger.factory');
    $instance->logger = $logFactory->get('gitlab_api');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function parser(): SlashCommandParser {
    if (!isset($this->parser)) {
      // @phpstan-ignore-next-line
      $this->parser = \Drupal::service('eca_gitlab_api.slash_command_parser');
    }
    return $this->parser;
  }

  /**
   * {@inheritdoc}
   */
  protected function logger(): LoggerInterface {
    if (!isset($this->logger)) {
      // @phpstan-ignore-next-line
      $this->logger = \Drupal::service('logger.factory')->get('gitlab_api');
    }
    return $this->logger;
  }

  /**
   * Logs why an evaluation did not match, at debug level.
   *
   * Every webhook event evaluates the condition, so these entries are only
   * useful while debugging a model.
   */
  private function logDebug(string $message, array $context = []): void {
    $this->logger()->debug('SlashCommandCondition: ' . $message, $context);
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'body' => '[event:body]',
      'command' => '',
      'args' => '',
      'only_maintainers' => TRUE,
      'match_edited' => FALSE,
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form['body'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Comment body'),
      '#description' => $this->t('The text to scan for the slash command. Defaults to <code>[event:body]</code>.'),
      '#default_value' => $this->configuration['body'],
      '#required' => TRUE,
      '#eca_token_replacement' => TRUE,
      '#weight' => -30,
    ];

    $form['command'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Slash command'),
      '#description' => $this->t('Command name to match (e.g. <code>triage</code>, <code>ai:needsWork</code>, <code>priority::high</code>, <code>needs-review</code>). The condition matches when a line in the body starts with <code>/&lt;command&gt;</code>. Allowed characters: letters, digits, <code>_</code>, <code>:</code>, <code>-</code>; must start with a letter, digit, or underscore.'),
      '#default_value' => $this->configuration['command'],
      '#required' => TRUE,
      '#weight' => -20,
    ];

    $form['args'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Arguments'),
      '#description' => $this->t('Comma-separated argument names in positional order (e.g. <code>priority, deadline</code>). Prefix a name with <code>*</code> to make it required (e.g. <code>*priority</code>). Leave empty if the command takes no arguments. Each value is exposed as <code>[gitlab_slash:arg:&lt;name&gt;]</code>.'),
      '#default_value' => $this->configuration['args'],
      '#weight' => -10,
    ];

    $form['only_maintainers'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Only project maintainers'),
      '#description' => $this->t('Match only when the comment author (on issue events, the user who created or edited the issue) is listed under "Maintainer usernames" of the GitLab project. With no maintainers listed, the condition never matches.'),
      '#default_value' => $this->configuration['only_maintainers'],
      '#weight' => -5,
    ];

    $form['match_edited'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Also match edited comments'),
      '#description' => $this->t('By default, only new comments and new issues match. When checked, an edited comment also matches, and so does an issue update that changes the description. With "Only project maintainers" checked, an edited comment only matches when its author edited it. A command that is still in the edited text runs again.'),
      '#default_value' => $this->configuration['match_edited'],
      '#weight' => -4,
    ];

    return parent::buildConfigurationForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $this->configuration['body'] = (string) $form_state->getValue('body');
    $this->configuration['command'] = (string) $form_state->getValue('command');
    $this->configuration['args'] = (string) $form_state->getValue('args');
    $this->configuration['only_maintainers'] = (bool) $form_state->getValue('only_maintainers');
    $this->configuration['match_edited'] = (bool) $form_state->getValue('match_edited');
    parent::submitConfigurationForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function evaluate(): bool {
    $command = trim((string) ($this->configuration['command'] ?? ''));
    $argsRaw = (string) ($this->configuration['args'] ?? '');

    if ($command === '') {
      return $this->negationCheck(FALSE);
    }

    $event = isset($this->event) && $this->event instanceof GitlabEventBase ? $this->event : NULL;
    if (!$this->mayCarryNewCommand($event)) {
      $this->logDebug('ignored; the event is neither a new comment or issue nor an accepted edit');
      return $this->negationCheck(FALSE);
    }

    $body = (string) $this->tokenService->replace($this->configuration['body'] ?? '');
    $argsSpec = $this->parseArgs($argsRaw);
    $vocab = [$command => ['label' => '', 'args' => $argsSpec]];
    $match = $this->parser()->parse($body, $vocab);

    if ($match === NULL || $match->command !== $command) {
      return $this->negationCheck(FALSE);
    }

    if ($this->configuration['only_maintainers'] && !$this->authorIsMaintainer($event, $command)) {
      return $this->negationCheck(FALSE);
    }

    $this->tokenService->addTokenData('gitlab_slash:command', $match->command);
    foreach ($match->args as $name => $value) {
      $this->tokenService->addTokenData('gitlab_slash:arg:' . $name, $value);
    }

    return $this->negationCheck(TRUE);
  }

  /**
   * Decides whether the event may carry a command that should run.
   *
   * New comments and new issues do. Edited comments and issue updates that
   * change the description only do when "Also match edited comments" is on.
   * With "Only project maintainers" on, a comment edit must also be made by
   * the comment's author, because the payload names the author, not the
   * editor. Other issue updates never do. Other events are not restricted.
   */
  private function mayCarryNewCommand(?GitlabEventBase $event): bool {
    if ($event === NULL) {
      return TRUE;
    }
    $payload = $event->getPayload();
    $attributes = is_array($payload['object_attributes'] ?? NULL) ? $payload['object_attributes'] : [];
    $matchEdited = (bool) $this->configuration['match_edited'];

    if ($event instanceof GitlabCommentEvent) {
      // Older GitLab versions send no action, and no edits either.
      $action = (string) ($attributes['action'] ?? 'create');
      if ($action === 'create') {
        return TRUE;
      }
      if ($action !== 'update' || !$matchEdited) {
        return FALSE;
      }
      if (!$this->configuration['only_maintainers']) {
        return TRUE;
      }
      $editor = (string) ($attributes['updated_by_id'] ?? '');
      return $editor !== '' && $editor === (string) ($attributes['author_id'] ?? '');
    }
    if ($event instanceof GitlabIssueCreatedEvent) {
      return TRUE;
    }
    if ($event instanceof GitlabIssueUpdatedEvent) {
      return $matchEdited && isset($payload['changes']['description']);
    }
    return !($event instanceof GitlabIssueClosedEvent || $event instanceof GitlabIssueReopenedEvent);
  }

  /**
   * Checks whether the event's author is one of the project's maintainers.
   *
   * Usernames compare case-insensitively, ignoring a leading "@".
   */
  private function authorIsMaintainer(?GitlabEventBase $event, string $command): bool {
    $context = ['@c' => $command];
    if ($event === NULL) {
      $this->logger()->warning('Slash command /@c ignored: "Only project maintainers" is on, but the event is not a GitLab webhook event.', $context);
      return FALSE;
    }
    $context['@p'] = $event->getProjectId();

    $maintainers = [];
    foreach ($event->getProject()->getMaintainers() as $maintainer) {
      $maintainer = $this->normalizeUsername((string) $maintainer);
      if ($maintainer !== '') {
        $maintainers[$maintainer] = TRUE;
      }
    }
    if ($maintainers === []) {
      $this->logger()->warning('Slash command /@c ignored: "Only project maintainers" is on, but GitLab project @p has no maintainer usernames.', $context);
      return FALSE;
    }

    $payload = $event->getPayload();
    $user = is_array($payload['user'] ?? NULL) ? $payload['user'] : [];
    $author = $this->normalizeUsername((string) ($user['username'] ?? $payload['user_username'] ?? ''));
    if ($author === '') {
      $this->logger()->warning('Slash command /@c ignored: "Only project maintainers" is on, but the event of GitLab project @p names no user.', $context);
      return FALSE;
    }
    if (!isset($maintainers[$author])) {
      $this->logDebug('ignored /@c; @u is not a maintainer of GitLab project @p', $context + ['@u' => $author]);
      return FALSE;
    }
    return TRUE;
  }

  /**
   * Normalizes a GitLab username for comparison.
   */
  private function normalizeUsername(string $username): string {
    return strtolower(ltrim(trim($username), '@'));
  }

  /**
   * Parses the textual args spec into a positional list.
   *
   * @return list<array{name: string, required: bool}>
   *   One entry per declared argument, in positional order.
   */
  private function parseArgs(string $raw): array {
    $out = [];
    foreach (explode(',', $raw) as $token) {
      $token = trim($token);
      if ($token === '') {
        continue;
      }
      $required = FALSE;
      if (str_starts_with($token, '*')) {
        $required = TRUE;
        $token = ltrim($token, '*');
        $token = trim($token);
      }
      if ($token === '') {
        continue;
      }
      $out[] = ['name' => $token, 'required' => $required];
    }
    return $out;
  }

}
