<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

/**
 * Gets forecasts from AEMET OpenData.
 */
interface AemetClientInterface {

  /**
   * Requests the daily forecast for a municipality.
   *
   * @param string $municipality_code
   *   The five-digit INE code, for example "28079" for Madrid.
   *
   * @return \Drupal\aemet_forecast\DailyForecast
   *   The forecast.
   *
   * @throws \Drupal\aemet_forecast\AemetException
   *   If the forecast cannot be obtained for any reason.
   */
  public function getDailyForecast(string $municipality_code): DailyForecast;

}
