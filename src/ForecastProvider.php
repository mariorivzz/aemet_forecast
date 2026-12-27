<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Psr\Log\LoggerInterface;

/**
 * Gets forecasts through the cache, to stay below the AEMET request limit.
 */
final class ForecastProvider {

  /**
   * Cache tag shared by the stored data and everything rendered from it.
   */
  public const string CACHE_TAG = 'aemet_forecast';

  /**
   * Seconds that a forecast is kept.
   */
  public const int TTL = 1800;

  /**
   * Seconds that a failure is kept, so that AEMET is not asked on each visit.
   */
  public const int ERROR_TTL = 300;

  public function __construct(
    private readonly AemetClientInterface $client,
    private readonly CacheBackendInterface $cache,
    private readonly LockBackendInterface $lock,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Gets the forecast for a municipality. It never throws AEMET errors.
   */
  public function getForecast(string $municipality_code): ForecastResult {
    $cid = self::CACHE_TAG . ':' . $municipality_code;
    $cached = $this->cache->get($cid);
    if ($cached) {
      return new ForecastResult($cached->data, (int) $cached->expire);
    }

    // Only one process asks AEMET; the rest wait for its result.
    if (!$this->lock->acquire($cid)) {
      $this->lock->wait($cid, 5);
      $cached = $this->cache->get($cid);
      return $cached
        ? new ForecastResult($cached->data, (int) $cached->expire)
        : new ForecastResult(NULL, $this->time->getRequestTime() + self::ERROR_TTL);
    }

    try {
      $forecast = $this->client->getDailyForecast($municipality_code);
      $ttl = self::TTL;
    }
    catch (AemetException $e) {
      $this->logger->warning('No forecast for municipality @code: @message', [
        '@code' => $municipality_code,
        '@message' => $e->getMessage(),
      ]);
      $forecast = NULL;
      $ttl = self::ERROR_TTL;
    }

    try {
      $expires = $this->time->getRequestTime() + $ttl;
      $this->cache->set($cid, $forecast, $expires, [self::CACHE_TAG]);
    }
    finally {
      $this->lock->release($cid);
    }
    return new ForecastResult($forecast, $expires);
  }

}
