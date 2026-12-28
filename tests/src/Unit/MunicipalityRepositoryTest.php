<?php

declare(strict_types=1);

namespace Drupal\Tests\aemet_forecast\Unit;

use Drupal\aemet_forecast\Municipality;
use Drupal\aemet_forecast\MunicipalityRepository;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Tests the search with the real data of the module.
 */
#[CoversClass(MunicipalityRepository::class)]
#[Group('aemet_forecast')]
final class MunicipalityRepositoryTest extends UnitTestCase {

  /**
   * Tests texts that refer to a known set of municipalities.
   *
   * @param string $place
   *   The searched text.
   * @param list<string> $codes
   *   The expected INE codes, in order.
   */
  #[TestWith(['28001', ['28079']])]
  #[TestWith([' 41001 ', ['41091']])]
  #[TestWith(['Madrid', ['28079']])]
  #[TestWith(['CORUÑA', ['15030']])]
  #[TestWith(['la coruna', ['15030']])]
  #[TestWith(['A Coruña', ['15030']])]
  #[TestWith(['alacant', ['03014']])]
  #[TestWith(["l'hospitalet de llobregat", ['08101']])]
  #[TestWith(['pinoso', ['03105']])]
  #[TestWith(['moya', ['35013', '16135']])]
  #[TestWith(['00000', []])]
  #[TestWith(['280', []])]
  #[TestWith(['a', []])]
  #[TestWith(['', []])]
  #[TestWith(['.*', []])]
  #[TestWith(['xyzxyz', []])]
  public function testFind(string $place, array $codes): void {
    $found = (new MunicipalityRepository())->find($place);
    $this->assertSame($codes, array_map(static fn(Municipality $m): string => $m->code, $found));
  }

  /**
   * Tests that suggestions are limited and sorted.
   */
  public function testSuggest(): void {
    $names = array_map(
      static fn(Municipality $m): string => $m->label(),
      (new MunicipalityRepository())->suggest('san', 5),
    );
    $this->assertCount(5, $names);
    $this->assertSame('Santa Cruz de Tenerife (Santa Cruz de Tenerife)', $names[0]);
  }

  /**
   * Tests the lookup by INE code.
   */
  public function testGet(): void {
    $repository = new MunicipalityRepository();
    $this->assertEquals(new Municipality('15030', 'A Coruña', 'A Coruña'), $repository->get('15030'));
    $this->assertNull($repository->get('99999'));
    $this->assertNull($repository->get(''));
  }

}
