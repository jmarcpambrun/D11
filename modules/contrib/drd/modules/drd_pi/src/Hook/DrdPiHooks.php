<?php

namespace Drupal\drd_pi\Hook;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for drd_pi.
 */
class DrdPiHooks {
  use StringTranslationTrait;

  /**
   * Implements hook_entity_base_field_info().
   */
  #[Hook('entity_base_field_info')]
  public function entityBaseFieldInfo(EntityTypeInterface $entity_type): array {
    $fields = [];
    switch ($entity_type->id()) {
      /* @noinspection PhpMissingBreakStatementInspection */
      case 'drd_domain':
        $fields['pi_id_domain'] = BaseFieldDefinition::create('string')->setLabel($this->t('Platform Domain ID'))->setDescription($this->t('The ID of the Domain entity on the integrated platform.'))->setSettings([
          'max_length' => 255,
          'text_processing' => 0,
        ])->setDefaultValue('')->setReadOnly(TRUE);
        /* @noinspection PhpMissingBreakStatementInspection */
      case 'drd_core':
        $fields['pi_id_core'] = BaseFieldDefinition::create('string')->setLabel($this->t('Platform Core ID'))->setDescription($this->t('The ID of the Core entity on the integrated platform.'))->setSettings([
          'max_length' => 255,
          'text_processing' => 0,
        ])->setDefaultValue('')->setReadOnly(TRUE);
        // Intentional fall-through.
      case 'drd_host':
        $fields['pi_type'] = BaseFieldDefinition::create('string')->setLabel($this->t('Platform Type'))->setDescription($this->t('The type of the integrated platform.'))->setSettings([
          'max_length' => 255,
          'text_processing' => 0,
        ])->setDefaultValue('')->setReadOnly(TRUE);
        $fields['pi_account'] = BaseFieldDefinition::create('string')->setLabel($this->t('Platform Account'))->setDescription($this->t('The account on the integrated platform.'))->setSettings([
          'max_length' => 255,
          'text_processing' => 0,
        ])->setDefaultValue('')->setReadOnly(TRUE);
        $fields['pi_id_host'] = BaseFieldDefinition::create('string')->setLabel($this->t('Platform Host ID'))->setDescription($this->t('The ID of the Host entity on the integrated platform.'))->setSettings([
          'max_length' => 255,
          'text_processing' => 0,
        ])->setDefaultValue('')->setReadOnly(TRUE);
    }
    return $fields;
  }

}
