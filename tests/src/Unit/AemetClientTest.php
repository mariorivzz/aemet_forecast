<?php

declare(strict_types=1);

namespace Drupal\Tests\aemet_forecast\Unit;

use Drupal\aemet_forecast\AemetClient;
use Drupal\aemet_forecast\AemetException;
use Drupal\Core\Site\Settings;
use Drupal\Tests\UnitTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the AEMET client without real HTTP requests.
 */
#[CoversClass(AemetClient::class)]
#[Group('aemet_forecast')]
final class AemetClientTest extends UnitTestCase {

  private const string KEY = 'secret-key';

  private const string DATA_URL = 'https://opendata.aemet.es/opendata/sh/abc123';

  /**
   * Requests sent by the client.
   *
   * @var array<int, array<string, mixed>>
   */
  private array $history = [];

  /**
   * Creates a client that receives the given responses in order.
   *
   * @param list<\GuzzleHttp\Psr7\Response|\Throwable> $responses
   *   The responses.
   * @param array<string, string> $settings
   *   The Drupal settings.
   */
  private function createClient(array $responses, array $settings = ['aemet_forecast.api_key' => self::KEY]): AemetClient {
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($this->history));
    return new AemetClient(new Client(['handler' => $stack]), new Settings($settings));
  }

  /**
   * Creates the first AEMET response, which points to the data.
   */
  private static function envelope(string $url = self::DATA_URL): Response {
    return new Response(200, [], (string) json_encode(['estado' => 200, 'datos' => $url]));
  }

  /**
   * Tests both steps, with the forecast in each encoding.
   */
  #[DataProvider('encodings')]
  public function testTwoSteps(string $encoding): void {
    $json = (string) file_get_contents(__DIR__ . '/../../fixtures/daily.json');
    $body = (string) mb_convert_encoding($json, $encoding, 'UTF-8');
    $forecast = $this->createClient([self::envelope(), new Response(200, [], $body)])->getDailyForecast('05019');

    $this->assertSame('Ávila', $forecast->municipality);
    $this->assertCount(2, $this->history);
    [$first, $second] = array_column($this->history, 'request');
    $this->assertSame('https://opendata.aemet.es/opendata/api/prediccion/especifica/municipio/diaria/05019', (string) $first->getUri());
    $this->assertSame(self::KEY, $first->getHeaderLine('api_key'));
    $this->assertSame(self::DATA_URL, (string) $second->getUri());
    $this->assertFalse($second->hasHeader('api_key'));
  }

  /**
   * Provides the encodings that AEMET uses.
   *
   * @return array<string, array{string}>
   *   The test cases.
   */
  public static function encodings(): array {
    return ['documented' => ['ISO-8859-15'], 'UTF-8' => ['UTF-8']];
  }

  /**
   * Tests a forecast in ISO-8859-15 with the names in UTF-8, as AEMET sends.
   */
  public function testMixedEncodings(): void {
    $json = (string) file_get_contents(__DIR__ . '/../../fixtures/daily.json');
    $body = str_replace('Cubierto con lluvia', "Lluvia d\xE9bil", str_replace('Ávila', "\xC3\x81vila", $json));
    $this->assertFalse(mb_check_encoding($body, 'UTF-8'));

    $forecast = $this->createClient([self::envelope(), new Response(200, [], $body)])->getDailyForecast('05019');
    $this->assertSame('Ávila', $forecast->municipality);
    $this->assertSame('Ávila', $forecast->province);
    $this->assertSame('Lluvia débil', $forecast->days[1]->sky);
  }

  /**
   * Tests that every failure becomes a safe exception.
   *
   * @param list<\GuzzleHttp\Psr7\Response|\Throwable> $responses
   *   The responses.
   * @param string $message
   *   Part of the expected message.
   */
  #[DataProvider('failures')]
  public function testFailures(array $responses, string $message): void {
    try {
      $this->createClient($responses)->getDailyForecast('28079');
      $this->fail('An exception was expected.');
    }
    catch (AemetException $e) {
      $this->assertStringContainsString($message, $e->getMessage());
      $this->assertStringNotContainsString(self::KEY, $e->getMessage());
      $this->assertNull($e->getPrevious());
    }
    $this->assertCount(count($responses), $this->history);
  }

  /**
   * Provides failed responses.
   *
   * @return array<string, array{list<\GuzzleHttp\Psr7\Response|\Throwable>, string}>
   *   The test cases.
   */
  public static function failures(): array {
    $request = new Request('GET', 'https://opendata.aemet.es/', ['api_key' => self::KEY]);
    return [
      'connection' => [[new ConnectException('Failed with ' . self::KEY, $request)], 'connection to AEMET failed'],
      'invalid key' => [[new Response(401)], 'HTTP status 401'],
      'rate limit' => [[new Response(429)], 'HTTP status 429'],
      'empty body with status 200' => [[new Response(200)], 'empty or invalid body'],
      'error in the body' => [[new Response(200, [], '{"estado": 404, "descripcion": "x"}')], 'status 404'],
      'no data URL' => [[new Response(200, [], '{"estado": 200}')], 'valid data URL'],
      'another host' => [[self::envelope('https://example.com/')], 'valid data URL'],
      'lookalike host' => [[self::envelope('https://opendata.aemet.es.example.com/')], 'valid data URL'],
      'redirect with the key' => [[new Response(302, ['Location' => 'https://example.com/'])], 'HTTP status 302'],
      'redirect of the data' => [
        [self::envelope(), new Response(302, ['Location' => 'https://example.com/'])],
        'HTTP status 302',
      ],
      'expired data' => [
        [self::envelope(), new Response(200, [], '{"estado": 404, "descripcion": "datos expirados"}')],
        'status 404',
      ],
    ];
  }

  /**
   * Tests that nothing is requested without an API key.
   */
  public function testMissingKey(): void {
    try {
      $this->createClient([], [])->getDailyForecast('28079');
      $this->fail('An exception was expected.');
    }
    catch (AemetException $e) {
      $this->assertStringContainsString('not configured', $e->getMessage());
    }
    $this->assertCount(0, $this->history);
  }

}
