<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

/**
 * A municipality that AEMET has a forecast for.
 */
final readonly class Municipality {

  public function __construct(
    public string $code,
    public string $name,
    public string $province,
  ) {}

  /**
   * Gets the name with the province, because some names are repeated.
   */
  public function label(): string {
    return "$this->name ($this->province)";
  }

}
