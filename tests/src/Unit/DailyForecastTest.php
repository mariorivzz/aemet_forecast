<?php

declare(strict_types=1);

namespace Drupal\Tests\aemet_forecast\Unit;

use Drupal\aemet_forecast\AemetException;
use Drupal\aemet_forecast\DailyForecast;
use Drupal\aemet_forecast\ForecastDay;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests the conversion of AEMET data into objects.
 */
#[CoversClass(DailyForecast::class)]
#[Group('aemet_forecast')]
final class DailyForecastTest extends UnitTestCase {

  /**
   * Tests the values taken from a complete response.
   */
  public function testFromApi(): void {
    $json = (string) file_get_contents(__DIR__ . '/../../fixtures/daily.json');
    $forecast = DailyForecast::fromApi(json_decode($json, TRUE));

    $this->assertSame('Ávila', $forecast->municipality);
    $this->assertEquals([
      // Past periods are empty: the first one with a description is used, and
      // its own rain probability instead of the 0 of the past periods.
      new ForecastDay('2026-12-27', 'Nubes altas', 9, 0, 35, 'partly'),
      // With several periods, the widest one wins.
      new ForecastDay('2026-12-28', 'Cubierto con lluvia', 7, -3, 80, 'rain'),
      // The last days have no period, and an empty value is not zero.
      new ForecastDay('2027-01-02', 'Poco nuboso', NULL, 2, 5, 'partly'),
    ], $forecast->days);
  }

  /**
   * Tests the icon of each kind of sky code.
   */
  #[TestWith(['11n', 'clear'])]
  #[TestWith(['15', 'cloudy'])]
  #[TestWith(['46', 'rain'])]
  #[TestWith(['71', 'snow'])]
  #[TestWith(['62n', 'storm'])]
  #[TestWith(['81', 'fog'])]
  #[TestWith(['99', NULL])]
  public function testIcon(string $code, ?string $icon): void {
    $forecast = DailyForecast::fromApi([
      [
        'nombre' => 'Ávila',
        'provincia' => 'Ávila',
        'prediccion' => [
          'dia' => [
            [
              'fecha' => '2026-12-27T00:00:00',
              'estadoCielo' => [['value' => $code, 'descripcion' => 'Cielo']],
            ],
          ],
        ],
      ],
    ]);
    $this->assertSame($icon, $forecast->days[0]->icon);
  }

  /**
   * Tests that unexpected structures are rejected.
   *
   * @param array<mixed> $data
   *   The decoded response.
   */
  #[DataProvider('invalidData')]
  public function testInvalidStructure(array $data): void {
    $this->expectException(AemetException::class);
    DailyForecast::fromApi($data);
  }

  /**
   * Provides responses with an unexpected structure.
   *
   * @return array<string, array{array<mixed>}>
   *   The test cases.
   */
  public static function invalidData(): array {
    $wrap = static fn(array $days): array => [
      ['nombre' => 'Ávila', 'provincia' => 'Ávila', 'prediccion' => ['dia' => $days]],
    ];
    return [
      'empty' => [[]],
      'no days' => [$wrap([])],
      'day without date' => [$wrap([['temperatura' => ['maxima' => 1]]])],
      'day is not an object' => [$wrap(['x'])],
    ];
  }

}
