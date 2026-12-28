<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast\Plugin\Block;

use Drupal\aemet_forecast\DailyForecast;
use Drupal\aemet_forecast\ForecastProvider;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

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
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected ForecastProvider $forecastProvider,
    protected DateFormatterInterface $dateFormatter,
    protected TimeInterface $time,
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
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['municipality_code' => ''];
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
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $result = $this->forecastProvider->getForecast($this->configuration['municipality_code']);
    $days = $result->forecast ? $this->buildDays($result->forecast) : [];

    if ($result->forecast && $days) {
      $build = [
        '#theme' => 'aemet_forecast',
        '#municipality' => $result->forecast->municipality,
        '#province' => $result->forecast->province,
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
