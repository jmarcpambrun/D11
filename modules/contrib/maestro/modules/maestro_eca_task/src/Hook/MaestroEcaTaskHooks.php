<?php

namespace Drupal\maestro_eca_task\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hook implementations for maestro_eca_task.
 */
class MaestroEcaTaskHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help($route_name, RouteMatchInterface $route_match) {
    switch ($route_name) {
      case 'help.page.maestro_eca_task':
        $output = '';
        $output .= '<h3>' . $this->t('About') . '</h3>';
        $output .= '<p>' . $this->t('A Maestro Task is made available which creates an ECA Custom entity-aware event when executed.') . '<br>';
        $output .= $this->t('You can pass an entity referenced in the Maestro Entity Identifiers into the ECA event and carry out ECA-based actions on it.') . '</p>';
        $output .= '<p>' . $this->t('An ECA Action is made available that allows you to spawn a Maestro Process from your ECA model.') . '<br>';
        $output .= $this->t('The ECA Action also provides the ability to set a token which can store the created Process ID for potential use in ECA.') . '</p>';
        $output .= '<p>' . $this->t('Two examples are installed with the module: An example Maestro Template and an ECA BPMN.iO model.') . '<br>';
        $output .= $this->t('The example flow uses the "article" content type to show how a simple flow can kick off an ECA model, passing the article into the ECA Event. ') . '<br>';
        $output .= $this->t('<em>Both examples are removed on uninstall of the module.</em>') . '<br>';

        $output .= $this->t('The ECA model will attempt to publish the node and will spawn the "Simple Parallel to Serial" Maestro workflow to demonstrate') . '<br>';
        $output .= $this->t('how to spawn a Maestro Process and pass the article back into Maestro. The ECA BPMN.iO model is disabled by default.') . '</p>';

        $output .= '<h3>' . $this->t('Documentation') . '</h3>';
        $output .= '<p>' . $this->t('<a href="https://www.drupal.org/docs/contributed-modules/maestro">Find all the Maestro documentation here.</a>') . '</p>';
        return $output;
    }
  }

}
