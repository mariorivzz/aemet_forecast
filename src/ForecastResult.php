<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

/**
 * A forecast, or its absence, and the moment until which it is valid.
 */
final readonly class ForecastResult {

  public function __construct(
    public ?DailyForecast $forecast,
    public int $expires,
  ) {}

}
