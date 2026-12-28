<?php

declare(strict_types=1);

namespace Drupal\aemet_forecast;

/**
 * Finds municipalities by name, postal code or INE code.
 *
 * The data is a file of the module, sorted by population. See
 * scripts/build-municipalities.php.
 */
final class MunicipalityRepository {

  private const string FILE = __DIR__ . '/../data/municipalities.csv';

  /**
   * Letters of Spanish, Catalan, Galician and Basque without their marks.
   */
  private const array LETTERS = [
    'á' => 'a',
    'à' => 'a',
    'é' => 'e',
    'è' => 'e',
    'í' => 'i',
    'ï' => 'i',
    'ó' => 'o',
    'ò' => 'o',
    'ú' => 'u',
    'ü' => 'u',
    'ñ' => 'n',
    'ç' => 'c',
  ];

  /**
   * Gets a municipality by its INE code.
   */
  public function get(string $code): ?Municipality {
    foreach ($this->rows() as [$row_code, $name, $province]) {
      if ($row_code === $code) {
        return new Municipality($row_code, $name, $province);
      }
    }
    return NULL;
  }

  /**
   * Suggests municipalities for an incomplete name or a postal code.
   *
   * @return list<\Drupal\aemet_forecast\Municipality>
   *   The best matches first and, among equals, the most populated ones.
   */
  public function suggest(string $place, int $limit = 8): array {
    return array_slice(array_merge(...$this->match($place)), 0, $limit);
  }

  /**
   * Finds the municipalities that a complete text refers to.
   *
   * @return list<\Drupal\aemet_forecast\Municipality>
   *   Only the exact matches or, without them, the suggestions.
   */
  public function find(string $place): array {
    [$exact] = $this->match($place);
    return $exact ?: $this->suggest($place);
  }

  /**
   * Groups the matches by quality.
   *
   * @return array{list<\Drupal\aemet_forecast\Municipality>, list<\Drupal\aemet_forecast\Municipality>, list<\Drupal\aemet_forecast\Municipality>}
   *   The exact matches, the names that start with the text, and the names
   *   with another word that starts with it.
   */
  private function match(string $place): array {
    $matches = [[], [], []];
    $place = self::normalize($place);
    $is_postal_code = preg_match('/^\d{5}$/D', $place) === 1;
    if (!$is_postal_code && (strlen($place) < 2 || ctype_digit($place))) {
      return $matches;
    }

    foreach ($this->rows() as [$code, $name, $province, $postal_codes]) {
      $quality = $is_postal_code
        ? (str_contains($postal_codes, $place) ? 0 : NULL)
        : self::compare($place, $name);
      if ($quality !== NULL) {
        $matches[$quality][] = new Municipality($code, $name, $province);
      }
    }
    return $matches;
  }

  /**
   * Compares a normalized text with a name.
   *
   * @return int<0, 2>|null
   *   The position of its group in match(), or NULL if they do not match.
   */
  private static function compare(string $place, string $name): ?int {
    $best = NULL;
    // Official names can be bilingual, such as "Alicante/Alacant".
    foreach (explode('/', $name) as $part) {
      $part = self::normalize($part);
      $quality = match (TRUE) {
        $part === $place => 0,
        str_starts_with($part, $place) => 1,
        str_contains($part, " $place") => 2,
        default => NULL,
      };
      if ($quality !== NULL && ($best === NULL || $quality < $best)) {
        $best = $quality;
      }
    }
    return $best;
  }

  /**
   * Removes case, accents, punctuation and the initial article.
   *
   * People write "coruña", "la coruña" or "A Coruña" for the same place.
   */
  private static function normalize(string $text): string {
    $text = strtr(mb_strtolower($text), self::LETTERS);
    $text = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    return (string) preg_replace('/^(?:el|la|los|las|els|les|l|a|o|as|os|es|sa|ses) (?=.)/', '', $text);
  }

  /**
   * Reads the data file.
   *
   * @return \Generator<int, array{string, string, string, string}>
   *   INE code, name, province and postal codes separated by spaces.
   */
  private function rows(): \Generator {
    foreach (new \SplFileObject(self::FILE) as $line) {
      $row = explode(';', rtrim((string) $line));
      if (count($row) === 4) {
        yield $row;
      }
    }
  }

}
