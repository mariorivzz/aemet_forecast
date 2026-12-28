<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

/**
 * The forecast for one day. NULL means that AEMET gave no value.
 */
final readonly class ForecastDay {

  public function __construct(
    public string $date,
    public ?string $sky,
    public ?int $maximum,
    public ?int $minimum,
    public ?int $rainProbability,
    public ?string $icon = NULL,
  ) {}

}
