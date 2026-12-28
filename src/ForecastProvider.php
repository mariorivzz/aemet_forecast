<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Flood\FloodInterface;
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

  /**
   * Seconds that the notice is kept if another process is still asking AEMET.
   */
  public const int WAIT_TTL = 60;

  /**
   * Forecasts per minute that searches can request from AEMET, in total.
   *
   * AEMET allows 40 requests per minute and each forecast needs two. The rest
   * is kept for the municipalities chosen by the site.
   */
  public const int SEARCH_LIMIT = 15;

  public function __construct(
    private readonly AemetClientInterface $client,
    private readonly CacheBackendInterface $cache,
    private readonly LockBackendInterface $lock,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
    private readonly FloodInterface $flood,
  ) {}

  /**
   * Gets the forecast for a municipality. It never throws AEMET errors.
   *
   * @param string $municipality_code
   *   The five-digit INE code.
   * @param bool $is_search
   *   Whether a visitor chose the municipality. If so, the request to AEMET
   *   counts towards SEARCH_LIMIT.
   */
  public function getForecast(string $municipality_code, bool $is_search = FALSE): ForecastResult {
    $cid = self::CACHE_TAG . ':' . $municipality_code;
    $result = $this->getCached($cid);
    if ($result) {
      return $result;
    }

    if ($is_search) {
      // The limit is for everyone together, because AEMET counts by API key.
      $event = self::CACHE_TAG . '.search';
      if (!$this->flood->isAllowed($event, self::SEARCH_LIMIT, 60, 'all')) {
        return new ForecastResult(NULL, $this->time->getRequestTime() + self::WAIT_TTL);
      }
      $this->flood->register($event, 60, 'all');
    }

    // Only one process asks AEMET; the rest wait for its result.
    if (!$this->lock->acquire($cid)) {
      $this->lock->wait($cid, 5);
      return $this->getCached($cid)
        ?? new ForecastResult(NULL, $this->time->getRequestTime() + self::WAIT_TTL);
    }

    try {
      // Another process may have stored it just before this one got the lock.
      return $this->getCached($cid) ?? $this->fetch($municipality_code, $cid);
    }
    finally {
      $this->lock->release($cid);
    }
  }

  /**
   * Reads a stored forecast or failure.
   */
  private function getCached(string $cid): ?ForecastResult {
    $cached = $this->cache->get($cid);
    return $cached ? new ForecastResult($cached->data, (int) $cached->expire) : NULL;
  }

  /**
   * Asks AEMET and stores the forecast or the failure.
   */
  private function fetch(string $municipality_code, string $cid): ForecastResult {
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

    $expires = $this->time->getRequestTime() + $ttl;
    $this->cache->set($cid, $forecast, $expires, [self::CACHE_TAG]);
    return new ForecastResult($forecast, $expires);
  }

}
