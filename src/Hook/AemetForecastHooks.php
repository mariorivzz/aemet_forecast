<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast\Hook;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for aemet_forecast.
 */
final class AemetForecastHooks {

  public function __construct(private readonly ModuleExtensionList $moduleList) {}

  /**
   * Implements hook_theme().
   *
   * @return array<string, array<string, mixed>>
   *   The theme hooks.
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'aemet_forecast' => [
        'variables' => [
          'municipality' => '',
          'province' => '',
          'days' => [],
          'caption_id' => '',
        ],
      ],
      'aemet_forecast_search' => [
        'variables' => [
          'place' => '',
          'input_id' => '',
          'suggestions_url' => '',
        ],
      ],
    ];
  }

  /**
   * Implements hook_locale_translation_projects_alter().
   *
   * The .info.yml file could only hold a fixed path, but the module may be in
   * modules/contrib or in modules/custom.
   *
   * @param array<string, array<string, mixed>> $projects
   *   The projects with interface translations.
   */
  #[Hook('locale_translation_projects_alter')]
  public function localeTranslationProjectsAlter(array &$projects): void {
    if (isset($projects['aemet_forecast'])) {
      $projects['aemet_forecast']['info']['interface translation server pattern'] = $this->moduleList->getPath('aemet_forecast') . '/translations/%project.%language.po';
    }
  }

}
