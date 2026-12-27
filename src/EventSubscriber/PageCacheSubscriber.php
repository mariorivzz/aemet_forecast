<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast\EventSubscriber;

use Drupal\aemet_forecast\ForecastProvider;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableResponseInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Makes pages with a forecast expire for anonymous users.
 *
 * Internal Page Cache ignores max-age but honors the Expires header. Without
 * this, anonymous users could see the same forecast until a cache clear.
 */
final class PageCacheSubscriber implements EventSubscriberInterface {

  public function __construct(private readonly TimeInterface $time) {}

  /**
   * Sets the expiration of responses that contain a forecast.
   */
  public function onResponse(ResponseEvent $event): void {
    $response = $event->getResponse();
    if (!$event->isMainRequest() || !$response instanceof CacheableResponseInterface) {
      return;
    }
    $cacheability = $response->getCacheableMetadata();
    if (!in_array(ForecastProvider::CACHE_TAG, $cacheability->getCacheTags(), TRUE)) {
      return;
    }

    // Another element may set max-age 0, but Page Cache would read an Expires
    // that is not in the future as "permanent".
    $max_age = max(60, $cacheability->getCacheMaxAge());
    $response->setExpires(new \DateTimeImmutable('@' . ($this->time->getRequestTime() + $max_age)));

    // Browsers and proxies obey Cache-Control instead, so limit it as well.
    if ((int) $response->headers->getCacheControlDirective('max-age') > $max_age) {
      $response->setMaxAge($max_age);
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Run after core has collected all metadata and set its own headers.
    return [KernelEvents::RESPONSE => ['onResponse', -100]];
  }

}
