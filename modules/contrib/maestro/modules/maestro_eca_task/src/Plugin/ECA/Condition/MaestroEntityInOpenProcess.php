<?php

declare(strict_types=1);

namespace Drupal\maestro_eca_task\Plugin\ECA\Condition;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\eca\Attribute\EcaCondition;
use Drupal\eca\Plugin\ECA\Condition\ConditionBase;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Whether an entity is part of an open Maestro process.
 *
 * A process counts as open until it is completed or aborted. The entity can
 * be found two ways, and either or both can be used:
 * - in the process's entity identifiers, by entity type and ID, optionally
 *   only under one unique ID;
 * - in a process variable that holds the entity's ID. Unlike the identifiers,
 *   a variable can be set the moment a process starts, before any task has
 *   run, for example by the tool that starts the process.
 *
 * With both, "or" matches when either finds an open process, "and" only when
 * both find the same open process. Without either, the condition is FALSE.
 *
 * Negated, it can keep an entity's saves from starting a process for an
 * entity that already has one under way.
 */
#[EcaCondition(
  id: 'maestro_entity_in_open_process',
  label: new TranslatableMarkup('Maestro: entity is in an open process'),
  context_definitions: [
    'entity' => new ContextDefinition(
      data_type: 'entity',
      label: new TranslatableMarkup('Entity'),
    ),
  ],
  description: new TranslatableMarkup('Checks whether the entity is part of a Maestro process that is still open, through the process entity identifiers, a process variable holding its ID, or both.'),
  version_introduced: '1.0.0',
)]
class MaestroEntityInOpenProcess extends ConditionBase {

  /**
   * The database connection.
   */
  protected Connection $database;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $plugin = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $plugin->database = $container->get('database');
    return $plugin;
  }

  /**
   * {@inheritdoc}
   */
  public function evaluate(): bool {
    $entity = $this->getValueFromContext('entity');
    if (!$entity instanceof EntityInterface || $entity->id() === NULL) {
      return $this->negationCheck(FALSE);
    }

    $found = [];
    if (!empty($this->configuration['check_identifiers'])) {
      $found[] = $this->processesByIdentifier($entity);
    }
    $variable = trim((string) $this->tokenService->replaceClear($this->configuration['variable'] ?? ''));
    if ($variable !== '') {
      $found[] = $this->processesByVariable($variable, (string) $entity->id());
    }

    if (!$found) {
      $result = FALSE;
    }
    elseif (count($found) === 1 || ($this->configuration['combine'] ?? 'or') === 'or') {
      $result = (bool) array_filter($found);
    }
    else {
      $result = (bool) array_intersect(...$found);
    }
    return $this->negationCheck($result);
  }

  /**
   * Finds open processes that track the entity as an entity identifier.
   *
   * @return int[]
   *   The process IDs.
   */
  protected function processesByIdentifier(EntityInterface $entity): array {
    $query = $this->openProcesses('maestro_entity_identifiers', 'ei');
    $query->condition('ei.entity_type', $entity->getEntityTypeId())
      ->condition('ei.entity_id', (string) $entity->id());
    $unique_id = trim((string) $this->tokenService->replaceClear($this->configuration['unique_id'] ?? ''));
    if ($unique_id !== '') {
      $query->condition('ei.unique_id', $unique_id);
    }
    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   * Finds open processes whose variable holds the entity's ID.
   *
   * @return int[]
   *   The process IDs.
   */
  protected function processesByVariable(string $variable, string $id): array {
    $query = $this->openProcesses('maestro_process_variables', 'v');
    $query->condition('v.variable_name', $variable)
      ->condition('v.variable_value', $id);
    return array_map('intval', $query->execute()->fetchCol());
  }

  /**
   * Starts a query of a per-process table, limited to open processes.
   *
   * @return \Drupal\Core\Database\Query\SelectInterface
   *   The query, selecting the distinct process IDs.
   */
  protected function openProcesses(string $table, string $alias) {
    $query = $this->database->select($table, $alias);
    $query->innerJoin('maestro_process', 'p', "[p].[process_id] = [$alias].[process_id]");
    $query->condition('p.complete', 0);
    $template = $this->configuration['template'] ?? '';
    if ($template !== '') {
      $query->condition('p.template_id', $template);
    }
    $query->addField('p', 'process_id');
    return $query->distinct();
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'template' => '',
      'check_identifiers' => TRUE,
      'unique_id' => '',
      'variable' => '',
      'combine' => 'or',
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $templates = ['' => $this->t('- Any template -')];
    foreach (\Drupal::entityTypeManager()->getStorage('maestro_template')->loadMultiple() as $template) {
      $templates[$template->id()] = $template->label();
    }
    $form['template'] = [
      '#type' => 'select',
      '#title' => $this->t('Template'),
      '#description' => $this->t('Only count processes of this template.'),
      '#options' => $templates,
      '#default_value' => $this->configuration['template'],
      '#weight' => -50,
    ];
    $form['check_identifiers'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Look in the process entity identifiers'),
      '#description' => $this->t('Matches a process that tracks this entity, by entity type and ID.'),
      '#default_value' => $this->configuration['check_identifiers'],
      '#weight' => -40,
    ];
    $form['unique_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Entity identifier unique ID'),
      '#description' => $this->t('Optional. Only match the entity when it is tracked under this unique ID, for example "content". Supports tokens.'),
      '#default_value' => $this->configuration['unique_id'],
      '#weight' => -35,
    ];
    $form['variable'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Process variable holding the entity ID'),
      '#description' => $this->t('Optional. Matches a process whose variable of this name holds the entity ID. The variable holds only an ID, so choose a template to avoid matching an entity of another type with the same ID. Supports tokens.'),
      '#default_value' => $this->configuration['variable'],
      '#weight' => -30,
    ];
    $form['combine'] = [
      '#type' => 'select',
      '#title' => $this->t('When both are used'),
      '#options' => [
        'or' => $this->t('OR: either finds an open process'),
        'and' => $this->t('AND: both find the same open process'),
      ],
      '#default_value' => $this->configuration['combine'],
      '#weight' => -25,
    ];
    return parent::buildConfigurationForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $this->configuration['template'] = (string) $form_state->getValue('template');
    $this->configuration['check_identifiers'] = (bool) $form_state->getValue('check_identifiers');
    $this->configuration['unique_id'] = trim((string) $form_state->getValue('unique_id'));
    $this->configuration['variable'] = trim((string) $form_state->getValue('variable'));
    $this->configuration['combine'] = $form_state->getValue('combine') === 'and' ? 'and' : 'or';
    parent::submitConfigurationForm($form, $form_state);
  }

}
