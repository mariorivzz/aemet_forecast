<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

/**
 * Any failure while getting a forecast from AEMET.
 *
 * Messages are logged, so they must never include the API key, request headers
 * or text copied from an HTTP client exception.
 */
final class AemetException extends \RuntimeException {}
