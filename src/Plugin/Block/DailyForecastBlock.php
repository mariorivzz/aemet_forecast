<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast\Plugin\Block;

use Drupal\aemet_forecast\DailyForecast;
use Drupal\aemet_forecast\ForecastProvider;
use Drupal\aemet_forecast\MunicipalityRepository;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Shows the daily forecast for a municipality.
 */
#[Block(
  id: 'aemet_forecast_daily',
  admin_label: new TranslatableMarkup('AEMET daily forecast'),
  category: new TranslatableMarkup('Weather'),
)]
final class DailyForecastBlock extends BlockBase implements ContainerFactoryPluginInterface {

  private const string TIMEZONE = 'Europe/Madrid';

  /**
   * Constructs a DailyForecastBlock.
   *
   * @param array<string, mixed> $configuration
   *   The block configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\aemet_forecast\ForecastProvider $forecastProvider
   *   The forecast provider.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\aemet_forecast\MunicipalityRepository $municipalities
   *   The municipalities that can be searched.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected ForecastProvider $forecastProvider,
    protected DateFormatterInterface $dateFormatter,
    protected TimeInterface $time,
    protected MunicipalityRepository $municipalities,
    protected RequestStack $requestStack,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('aemet_forecast.provider'),
      $container->get('date.formatter'),
      $container->get('datetime.time'),
      $container->get('aemet_forecast.municipalities'),
      $container->get('request_stack'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['municipality_code' => '', 'show_search' => TRUE];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['municipality_code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Municipality code'),
      '#description' => $this->t('Five-digit INE code: two for the province and three for the municipality. For example, 28079 for Madrid.'),
      '#default_value' => $this->configuration['municipality_code'],
      '#required' => TRUE,
      '#maxlength' => 5,
      '#size' => 5,
    ];
    $form['show_search'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Let visitors search for another municipality'),
      '#default_value' => $this->configuration['show_search'],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    if (!preg_match('/^\d{5}$/D', (string) $form_state->getValue('municipality_code'))) {
      $form_state->setErrorByName('municipality_code', $this->t('The municipality code must have exactly five digits, for example 28079.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['municipality_code'] = $form_state->getValue('municipality_code');
    $this->configuration['show_search'] = (bool) $form_state->getValue('show_search');
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    if (!$this->configuration['show_search']) {
      return $this->buildForecast($this->configuration['municipality_code']);
    }

    // Without a valid search, show the municipality chosen by the site.
    $code = $this->configuration['municipality_code'];
    $message = [];
    $place = trim(mb_substr($this->getQueryArgument('place'), 0, 100));
    if ($place !== '') {
      $found = $this->municipalities->find($place);
      if (count($found) === 1) {
        $code = $found[0]->code;
      }
      else {
        $message = $this->buildMessage($place, $found);
      }
    }
    else {
      $code = $this->municipalities->get($this->getQueryArgument('municipality'))->code ?? $code;
    }

    return [
      '#type' => 'container',
      '#attributes' => ['data-aemet-forecast' => TRUE],
      '#attached' => ['library' => ['aemet_forecast/search']],
      '#cache' => ['contexts' => ['url.query_args:place', 'url.query_args:municipality']],
      'search' => [
        '#theme' => 'aemet_forecast_search',
        '#place' => $place,
        '#input_id' => Html::getUniqueId('aemet-forecast-place'),
        '#suggestions_url' => Url::fromRoute('aemet_forecast.municipalities')->toString(),
      ],
      'result' => [
        '#type' => 'container',
        '#attributes' => ['data-aemet-forecast-result' => TRUE],
        'message' => $message,
        'forecast' => $this->buildForecast($code),
      ],
    ];
  }

  /**
   * Gets a text from the URL. Anything else, such as an array, is ignored.
   */
  private function getQueryArgument(string $name): string {
    $value = $this->requestStack->getCurrentRequest()?->query->all()[$name] ?? '';
    return is_string($value) ? $value : '';
  }

  /**
   * Explains why a search did not lead to a single municipality.
   *
   * @param string $place
   *   The searched text.
   * @param list<\Drupal\aemet_forecast\Municipality> $found
   *   The municipalities to choose from, if any.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function buildMessage(string $place, array $found): array {
    $items = [];
    foreach ($found as $municipality) {
      $url = Url::fromRoute('<none>', [], [
        'query' => ['municipality' => $municipality->code],
        'attributes' => ['lang' => 'es'],
      ]);
      $items[] = Link::fromTextAndUrl($municipality->label(), $url);
    }
    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['aemet-forecast-search__message'],
        'data-aemet-forecast-message' => TRUE,
      ],
      'text' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $items
          ? $this->t('There are several municipalities for “@place”. Choose one:', ['@place' => $place])
          : $this->t('No municipality was found for “@place”. Check the name or the postal code.', ['@place' => $place]),
      ],
      'items' => $items ? ['#theme' => 'item_list', '#items' => $items] : [],
    ];
  }

  /**
   * Builds the forecast of a municipality, or a notice if there is none.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function buildForecast(string $code): array {
    $result = $this->forecastProvider->getForecast($code, $code !== $this->configuration['municipality_code']);
    $days = $result->forecast ? $this->buildDays($result->forecast) : [];

    if ($result->forecast && $days) {
      // AEMET writes "Coruña, A"; the data of the module, "A Coruña".
      $municipality = $this->municipalities->get($code);
      $build = [
        '#theme' => 'aemet_forecast',
        '#municipality' => $municipality->name ?? $result->forecast->municipality,
        '#province' => $municipality->province ?? $result->forecast->province,
        '#days' => $days,
        '#caption_id' => Html::getUniqueId('aemet-forecast-caption'),
        '#attached' => ['library' => ['aemet_forecast/forecast']],
      ];
    }
    else {
      $build = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('The weather forecast is not available right now. Please try again later.'),
      ];
    }

    // Use the time that the data has left, not a full period: otherwise the
    // block could outlive its data. Never 0, which Page Cache does not honor.
    $build['#cache'] = [
      'max-age' => max(1, $result->expires - $this->time->getRequestTime()),
      'tags' => [ForecastProvider::CACHE_TAG],
    ];
    return $build;
  }

  /**
   * Prepares the days for the template, without the ones already past.
   *
   * @return list<array<string, mixed>>
   *   The template variables of each day.
   */
  private function buildDays(DailyForecast $forecast): array {
    $timezone = new \DateTimeZone(self::TIMEZONE);
    $today = (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($timezone)->format('Y-m-d');

    // Translatable because the order and the words around it change.
    $format = (string) $this->t('l j F', [], ['context' => 'PHP date format']);

    $days = [];
    foreach ($forecast->days as $day) {
      if ($day->date < $today) {
        continue;
      }
      $timestamp = (new \DateTimeImmutable($day->date, $timezone))->getTimestamp();
      $days[] = [
        'date' => $day->date,
        'label' => $this->dateFormatter->format($timestamp, 'custom', $format, self::TIMEZONE),
        'sky' => $day->sky,
        'icon' => $day->icon,
        'maximum' => $day->maximum,
        'minimum' => $day->minimum,
        'rain' => $day->rainProbability,
      ];
    }
    return $days;
  }

}
