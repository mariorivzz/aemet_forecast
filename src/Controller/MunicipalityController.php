<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast\Controller;

use Drupal\aemet_forecast\MunicipalityRepository;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Suggests municipalities while someone types in the search box.
 */
final class MunicipalityController implements ContainerInjectionInterface {

  public function __construct(private readonly MunicipalityRepository $municipalities) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('aemet_forecast.municipalities'));
  }

  /**
   * Returns the suggestions for the "place" query argument.
   */
  public function suggest(Request $request): JsonResponse {
    $place = $request->query->all()['place'] ?? '';
    $suggestions = [];
    foreach ($this->municipalities->suggest(is_string($place) ? $place : '') as $municipality) {
      $suggestions[] = ['code' => $municipality->code, 'label' => $municipality->label()];
    }

    // This is not a CacheableJsonResponse on purpose: Page Cache would store an
    // entry for each typed text. Browsers can keep it, as it rarely changes.
    $response = new JsonResponse($suggestions);
    return $response->setPublic()->setMaxAge(3600);
  }

}
