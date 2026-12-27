<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Hook implementations for aemet_forecast.
 */
final class AemetForecastHooks {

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
    ];
  }

}
