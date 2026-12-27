<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Talks to AEMET OpenData over HTTP.
 *
 * AEMET answers in two steps: the first response only holds a temporary URL in
 * "datos", and the forecast itself is behind that URL.
 */
final class AemetClient implements AemetClientInterface {

  private const string HOST = 'https://opendata.aemet.es/';

  private const string DAILY_PATH = 'opendata/api/prediccion/especifica/municipio/diaria/';

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly Settings $settings,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getDailyForecast(string $municipality_code): DailyForecast {
    $api_key = $this->settings->get('aemet_forecast.api_key');
    if (!is_string($api_key) || $api_key === '') {
      throw new AemetException('The AEMET API key is not configured.');
    }

    $envelope = $this->requestJson(
      self::HOST . self::DAILY_PATH . rawurlencode($municipality_code),
      ['api_key' => $api_key],
    );

    // The URL comes from a remote response: never follow it to another host.
    $data_url = $envelope['datos'] ?? NULL;
    if (!is_string($data_url) || !str_starts_with($data_url, self::HOST)) {
      throw new AemetException('AEMET did not return a valid data URL.');
    }

    return DailyForecast::fromApi($this->requestJson($data_url));
  }

  /**
   * Requests a URL and decodes its JSON body.
   *
   * @param string $url
   *   The URL to request.
   * @param array<string, string> $headers
   *   Request headers.
   *
   * @return array<mixed>
   *   The decoded body.
   */
  private function requestJson(string $url, array $headers = []): array {
    try {
      $response = $this->httpClient->request('GET', $url, [
        'headers' => $headers,
        'http_errors' => FALSE,
        // A redirect could lead to another host and take the API key with it.
        'allow_redirects' => FALSE,
        'connect_timeout' => 3,
        'timeout' => 5,
      ]);
      $status = $response->getStatusCode();
      $body = (string) $response->getBody();
    }
    catch (GuzzleException $e) {
      // Do not chain $e: it holds the request, and with it the API key.
      throw new AemetException('The connection to AEMET failed: ' . $e::class);
    }

    if ($status !== 200) {
      throw new AemetException("AEMET answered with HTTP status $status.");
    }

    // Forecasts are ISO-8859-15 but some AEMET errors are UTF-8.
    if (!mb_check_encoding($body, 'UTF-8')) {
      $body = mb_convert_encoding($body, 'UTF-8', 'ISO-8859-15');
    }

    // An empty body with status 200 is how AEMET answers without an API key.
    $data = json_decode($body, TRUE);
    if (!is_array($data)) {
      throw new AemetException('AEMET answered with an empty or invalid body.');
    }

    // Errors can also arrive inside a response with status 200.
    $body_status = $data['estado'] ?? 200;
    if ($body_status !== 200) {
      throw new AemetException(sprintf('AEMET reported status %d in the response body.', is_scalar($body_status) ? $body_status : 0));
    }

    return $data;
  }

}
