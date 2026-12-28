<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

/**
 * The daily forecast for one municipality.
 */
final readonly class DailyForecast {

  /**
   * Constructs a DailyForecast.
   *
   * @param string $municipality
   *   The municipality name.
   * @param string $province
   *   The province name.
   * @param list<\Drupal\aemet_forecast\ForecastDay> $days
   *   The forecast days, in chronological order.
   */
  public function __construct(
    public string $municipality,
    public string $province,
    public array $days,
  ) {}

  /**
   * Builds the forecast from the decoded AEMET response.
   *
   * @param array<mixed> $data
   *   The decoded response: a list with a single municipality.
   *
   * @throws \Drupal\aemet_forecast\AemetException
   *   If the response does not have the expected structure.
   */
  public static function fromApi(array $data): self {
    $name = $data[0]['nombre'] ?? NULL;
    $province = $data[0]['provincia'] ?? NULL;
    $days = $data[0]['prediccion']['dia'] ?? NULL;
    if (!is_string($name) || !is_string($province) || !is_array($days) || $days === []) {
      throw new AemetException('The AEMET forecast does not have the expected structure.');
    }
    return new self($name, $province, array_values(array_map(self::parseDay(...), $days)));
  }

  /**
   * Converts one "dia" element.
   *
   * @param mixed $day
   *   The decoded element.
   */
  private static function parseDay(mixed $day): ForecastDay {
    if (!is_array($day) || !is_string($day['fecha'] ?? NULL)) {
      throw new AemetException('The AEMET forecast has a day without a date.');
    }

    // AEMET lists periods from widest to narrowest, leaves past ones without a
    // description, and omits "periodo" for the last days.
    $sky = NULL;
    $icon = NULL;
    $period = NULL;
    foreach ($day['estadoCielo'] ?? [] as $item) {
      if (($item['descripcion'] ?? '') !== '') {
        $sky = (string) $item['descripcion'];
        $icon = self::toIcon($item['value'] ?? NULL);
        $period = $item['periodo'] ?? NULL;
        break;
      }
    }

    // Use the same period, because past ones may hold a misleading 0.
    $rain = NULL;
    foreach ($day['probPrecipitacion'] ?? [] as $item) {
      if (($item['periodo'] ?? NULL) === $period) {
        $rain = self::toInt($item['value'] ?? NULL);
        break;
      }
    }

    return new ForecastDay(
      substr($day['fecha'], 0, 10),
      $sky,
      self::toInt($day['temperatura']['maxima'] ?? NULL),
      self::toInt($day['temperatura']['minima'] ?? NULL),
      $rain,
      $icon,
    );
  }

  /**
   * Converts an AEMET sky code, such as "12" or "12n" at night, to an icon.
   */
  private static function toIcon(mixed $code): ?string {
    return match (is_scalar($code) ? rtrim((string) $code, 'n') : '') {
      '11' => 'clear',
      '12', '13', '17' => 'partly',
      '14', '15', '16' => 'cloudy',
      '23', '24', '25', '26', '43', '44', '45', '46' => 'rain',
      '33', '34', '35', '36', '71', '72', '73', '74' => 'snow',
      '51', '52', '53', '54', '61', '62', '63', '64' => 'storm',
      '81', '82', '83' => 'fog',
      default => NULL,
    };
  }

  /**
   * Converts a number, keeping "no value" different from zero.
   */
  private static function toInt(mixed $value): ?int {
    return is_numeric($value) ? (int) $value : NULL;
  }

}
