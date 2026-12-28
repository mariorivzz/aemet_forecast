<?php

declare(strict_types=1);

namespace Drupal\Tests\aemet_forecast\Kernel;

use Drupal\aemet_forecast\AemetClientInterface;
use Drupal\aemet_forecast\AemetException;
use Drupal\aemet_forecast\DailyForecast;
use Drupal\aemet_forecast\ForecastDay;

/**
 * A client that counts its calls and can fail on demand.
 */
final class TestAemetClient implements AemetClientInterface {

  /**
   * Number of calls.
   */
  public int $calls = 0;

  /**
   * Whether to fail.
   */
  public bool $fails = FALSE;

  /**
   * The last requested municipality.
   */
  public string $lastCode = '';

  /**
   * {@inheritdoc}
   */
  public function getDailyForecast(string $municipality_code): DailyForecast {
    $this->calls++;
    $this->lastCode = $municipality_code;
    if ($this->fails) {
      throw new AemetException('Test failure.');
    }
    return new DailyForecast('Ávila', 'Ávila', [
      new ForecastDay('2001-01-01', 'Pasado', 1, 1, 1),
      new ForecastDay('2099-06-15', 'Cielo <b>raro</b>', 30, NULL, 0, 'rain'),
    ]);
  }

}
