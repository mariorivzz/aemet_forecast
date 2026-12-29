<?php

declare(strict_types=1);

namespace Drupal\Tests\aemet_forecast\Kernel;

use Drupal\aemet_forecast\DailyForecast;
use Drupal\aemet_forecast\Controller\MunicipalityController;
use Drupal\aemet_forecast\ForecastProvider;
use Drupal\Core\Form\FormState;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\PageCache\RequestPolicyInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\block\Traits\BlockCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Tests the provider, the block and the page cache inside Drupal.
 */
#[Group('aemet_forecast')]
#[RunTestsInSeparateProcesses]
final class AemetForecastTest extends KernelTestBase {

  use BlockCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'block', 'page_cache', 'dynamic_page_cache', 'aemet_forecast'];

  /**
   * A client that counts its calls.
   */
  private TestAemetClient $client;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['system']);
    $this->installEntitySchema('user');
    $this->container->get('theme_installer')->install(['stark']);
    $this->config('system.theme')->set('default', 'stark')->save();

    $this->client = new TestAemetClient();
    $this->container->set('aemet_forecast.client', $this->client);
  }

  /**
   * Tests that successes and failures are both cached.
   */
  #[TestWith([FALSE, ForecastProvider::TTL])]
  #[TestWith([TRUE, ForecastProvider::ERROR_TTL])]
  public function testProviderCachesResult(bool $fails, int $ttl): void {
    $this->client->fails = $fails;
    $provider = $this->container->get('aemet_forecast.provider');

    $first = $provider->getForecast('05019');
    $second = $provider->getForecast('05019');

    $this->assertSame($fails, $first->forecast === NULL);
    $this->assertEquals($first, $second);
    $this->assertSame($this->container->get('datetime.time')->getRequestTime() + $ttl, $first->expires);
    $this->assertSame(1, $this->client->calls);

    $provider->getForecast('28079');
    $this->assertSame(2, $this->client->calls, 'Each municipality has its own cache entry.');
  }

  /**
   * Tests that a second process does not ask AEMET at the same time.
   */
  public function testLockPreventsParallelRequests(): void {
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->method('acquire')->willReturn(FALSE);
    $lock->expects($this->once())->method('wait');
    $this->container->set('lock', $lock);

    $result = $this->container->get('aemet_forecast.provider')->getForecast('05019');
    $this->assertNull($result->forecast);
    $this->assertSame(0, $this->client->calls);
    // The other process may be about to succeed, so this is not kept for long.
    $this->assertSame($this->container->get('datetime.time')->getRequestTime() + ForecastProvider::WAIT_TTL, $result->expires);
  }

  /**
   * Tests a forecast stored between the cache check and the lock.
   */
  public function testCacheIsCheckedAgainAfterLocking(): void {
    $expires = $this->container->get('datetime.time')->getRequestTime() + 100;
    $lock = $this->createMock(LockBackendInterface::class);
    $lock->expects($this->once())->method('acquire')->willReturnCallback(function (string $cid) use ($expires): bool {
      $this->container->get('cache.default')->set($cid, new DailyForecast('Madrid', 'Madrid', []), $expires);
      return TRUE;
    });
    $lock->expects($this->once())->method('release');
    $this->container->set('lock', $lock);

    $result = $this->container->get('aemet_forecast.provider')->getForecast('28079');
    $this->assertSame('Madrid', $result->forecast?->municipality);
    $this->assertSame($expires, $result->expires);
    $this->assertSame(0, $this->client->calls);
  }

  /**
   * Tests the accessible markup of the block.
   */
  public function testBlockMarkup(): void {
    $build = $this->container->get('plugin.manager.block')
      ->createInstance('aemet_forecast_daily', ['municipality_code' => '05019'])
      ->build();
    $this->setRawContent((string) $this->container->get('renderer')->renderInIsolation($build));
    $this->assertSame(ForecastProvider::TTL, $build['#cache']['max-age']);

    $this->assertCount(5, $this->cssSelect('thead th[scope="col"]'));
    $this->assertCount(1, $this->cssSelect('tbody tr'), 'Past days are not shown.');
    $this->assertCount(1, $this->cssSelect('tbody th[scope="row"] time[datetime="2099-06-15"]'));
    $region = $this->cssSelect('[role="region"][tabindex="0"]')[0];
    $this->assertSame((string) $region['aria-labelledby'], (string) $this->cssSelect('caption')[0]['id']);
    $this->assertCount(2, $this->cssSelect('table span[lang="es"]'), 'Spanish texts declare their language.');
    $this->assertCount(2, $this->cssSelect('.aemet-forecast__next--rain p[lang="es"]'), 'The summary shows the nearest day.');
    $this->assertCount(2, $this->cssSelect('svg[aria-hidden="true"]'), 'Icons are hidden from assistive technology.');
    $this->assertText('30 °C');
    $this->assertText('0 %');
    $this->assertText('No data');
    $this->assertText('© AEMET');
    $this->assertRaw('Cielo &lt;b&gt;raro&lt;/b&gt;');
  }

  /**
   * Simulates a visit to a URL.
   */
  private function pushRequest(string $url): void {
    $request = Request::create($url);
    $request->setSession(new Session(new MockArraySessionStorage()));
    $this->container->get('request_stack')->push($request);
  }

  /**
   * Tests which municipality is shown for each URL.
   */
  #[TestWith(['', '05019', NULL])]
  #[TestWith(['?place=41001', '41091', NULL])]
  #[TestWith(['?place=la+coru%C3%B1a', '15030', NULL])]
  #[TestWith(['?municipality=41091', '41091', NULL])]
  #[TestWith(['?place=moya', '05019', 'There are several municipalities'])]
  #[TestWith(['?place=%3Cb%3Exyz', '05019', 'No municipality was found for “&lt;b&gt;xyz”'])]
  #[TestWith(['?municipality=99999', '05019', NULL])]
  #[TestWith(['?place[]=x&municipality[]=y', '05019', NULL])]
  public function testSearch(string $query, string $code, ?string $message): void {
    $this->pushRequest('/' . $query);
    $build = $this->container->get('plugin.manager.block')
      ->createInstance('aemet_forecast_daily', ['municipality_code' => '05019'])
      ->build();
    $this->setRawContent((string) $this->container->get('renderer')->renderInIsolation($build));

    $this->assertSame($code, $this->client->lastCode);
    $this->assertContains('url.query_args:place', $build['#cache']['contexts']);
    $this->assertCount(1, $this->cssSelect('form[role="search"] input[name="place"]'));
    $this->assertCount($message === NULL ? 0 : 1, $this->cssSelect('[data-aemet-forecast-message]'));
    if ($message !== NULL) {
      $this->assertRaw($message);
    }
    if ($code === '15030') {
      $this->assertSame('A Coruña', (string) $this->cssSelect('.aemet-forecast__place')[0]);
    }
    if ($query === '?place=moya') {
      $this->assertCount(1, $this->cssSelect('a[href="?municipality=16135"]'));
    }
  }

  /**
   * Tests that the search can be disabled.
   */
  public function testSearchDisabled(): void {
    $this->pushRequest('/?municipality=41091');
    $build = $this->container->get('plugin.manager.block')
      ->createInstance('aemet_forecast_daily', ['municipality_code' => '05019', 'show_search' => FALSE])
      ->build();
    $this->setRawContent((string) $this->container->get('renderer')->renderInIsolation($build));
    $this->assertSame('05019', $this->client->lastCode);
    $this->assertCount(0, $this->cssSelect('form'));
  }

  /**
   * Tests that searches cannot use up the AEMET request limit.
   */
  public function testSearchLimit(): void {
    $provider = $this->container->get('aemet_forecast.provider');
    for ($i = 0; $i < ForecastProvider::SEARCH_LIMIT; $i++) {
      $this->assertNotNull($provider->getForecast("2800$i", TRUE)->forecast);
    }
    $blocked = $provider->getForecast('41091', TRUE);
    $this->assertNull($blocked->forecast);
    $this->assertSame($this->container->get('datetime.time')->getRequestTime() + ForecastProvider::WAIT_TTL, $blocked->expires);
    $this->assertSame(ForecastProvider::SEARCH_LIMIT, $this->client->calls);

    $this->assertNotNull($provider->getForecast('28000', TRUE)->forecast, 'Stored forecasts are not limited.');
    $this->assertNotNull($provider->getForecast('05019')->forecast, 'The municipality of the site is not limited.');
  }

  /**
   * Tests the suggestions.
   */
  public function testSuggestions(): void {
    $controller = MunicipalityController::create($this->container);
    $response = $controller->suggest(Request::create('/?place=sevil'));
    $this->assertSame(['code' => '41091', 'label' => 'Sevilla (Sevilla)'], json_decode((string) $response->getContent(), TRUE)[0]);
    $this->assertSame('[]', $controller->suggest(Request::create('/?place[]=x'))->getContent());
  }

  /**
   * Tests that the Spanish translation is found and used.
   */
  public function testSpanishTranslation(): void {
    $this->enableModules(['language', 'locale', 'file']);
    $projects = ['aemet_forecast' => ['info' => []]];
    $this->container->get('module_handler')->alter('locale_translation_projects', $projects);
    $file = strtr($projects['aemet_forecast']['info']['interface translation server pattern'], [
      '%project' => 'aemet_forecast',
      '%language' => 'es',
    ]);
    $this->assertFileExists($this->root . '/' . $file);
    $this->assertStringContainsString('msgstr "Prob. de lluvia"', (string) file_get_contents($this->root . '/' . $file));
  }

  /**
   * Tests the validation of the municipality code.
   */
  #[TestWith(['28079', FALSE])]
  #[TestWith(['2807', TRUE])]
  #[TestWith(['28a79', TRUE])]
  public function testBlockValidation(string $code, bool $has_errors): void {
    $block = $this->container->get('plugin.manager.block')->createInstance('aemet_forecast_daily');
    $form_state = (new FormState())->setValue('municipality_code', $code);
    $block->blockValidate([], $form_state);
    $this->assertSame($has_errors, $form_state->hasAnyErrors());
  }

  /**
   * Tests that anonymous pages expire even though Page Cache ignores max-age.
   */
  #[TestWith([FALSE, ForecastProvider::TTL])]
  #[TestWith([TRUE, ForecastProvider::ERROR_TTL])]
  public function testAnonymousPageExpires(bool $fails, int $ttl): void {
    $this->client->fails = $fails;
    // Page Cache is disabled on the command line, where tests run.
    $policy = $this->createStub(RequestPolicyInterface::class);
    $policy->method('check')->willReturn(RequestPolicyInterface::ALLOW);
    $this->container->set('page_cache_request_policy', $policy);
    $this->config('system.performance')->set('cache.page.max_age', 86400)->save();
    $this->placeBlock('aemet_forecast_daily', ['municipality_code' => '05019', 'region' => 'content']);

    $kernel = $this->container->get('http_kernel');
    $response = $kernel->handle(Request::create('/user/login'));
    $this->assertStringContainsString($fails ? 'not available right now' : '© AEMET', (string) $response->getContent());
    $this->assertSame('MISS', $response->headers->get('X-Drupal-Cache'));
    $this->assertSame((string) $ttl, $response->headers->getCacheControlDirective('max-age'));

    $entry = $this->container->get('cache.page')->get('http://localhost/user/login:');
    $this->assertNotFalse($entry);
    $this->assertEqualsWithDelta(time() + $ttl, $entry->expire, 30);

    $this->assertSame('HIT', $kernel->handle(Request::create('/user/login'))->headers->get('X-Drupal-Cache'));
    $this->assertSame(1, $this->client->calls);
  }

  /**
   * Tests that uninstalling the module removes its blocks.
   */
  public function testUninstall(): void {
    $this->installSchema('user', ['users_data']);
    $this->placeBlock('aemet_forecast_daily', ['id' => 'forecast', 'municipality_code' => '05019']);
    $this->assertFalse($this->config('block.block.forecast')->isNew());

    $this->container->get('module_installer')->uninstall(['aemet_forecast']);

    $this->assertTrue($this->config('block.block.forecast')->isNew());
    $this->assertFalse(\Drupal::moduleHandler()->moduleExists('aemet_forecast'));
  }

}
