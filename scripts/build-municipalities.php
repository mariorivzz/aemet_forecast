<?php

/**
 * @file
 * Builds data/municipalities.csv from the official sources.
 *
 * It needs two files, in this order:
 * - MASTER.json: "maestro/municipios" from AEMET OpenData, as downloaded.
 * - TRAM.txt: the TRAM file inside the electoral street directory of INE, from
 *   https://www.ine.es/prodyser/callejero/ on the web.
 *
 * Each line has the INE code, the name, the province and the postal codes. The
 * lines are sorted by population, from highest to lowest.
 */

declare(strict_types=1);

$arguments = $_SERVER['argv'] ?? [];
if (PHP_SAPI !== 'cli' || count($arguments) !== 3) {
  exit("Usage: php scripts/build-municipalities.php MASTER.json TRAM.txt\n");
}
[, $master_file, $tram_file] = $arguments;

$provinces = [
  'Araba/Álava', 'Albacete', 'Alicante', 'Almería', 'Ávila', 'Badajoz',
  'Illes Balears', 'Barcelona', 'Burgos', 'Cáceres', 'Cádiz', 'Castellón',
  'Ciudad Real', 'Córdoba', 'A Coruña', 'Cuenca', 'Girona', 'Granada',
  'Guadalajara', 'Gipuzkoa', 'Huelva', 'Huesca', 'Jaén', 'León', 'Lleida',
  'La Rioja', 'Lugo', 'Madrid', 'Málaga', 'Murcia', 'Navarra', 'Ourense',
  'Asturias', 'Palencia', 'Las Palmas', 'Pontevedra', 'Salamanca',
  'Santa Cruz de Tenerife', 'Cantabria', 'Segovia', 'Sevilla', 'Soria',
  'Tarragona', 'Teruel', 'Toledo', 'Valencia', 'Valladolid', 'Bizkaia',
  'Zamora', 'Zaragoza', 'Ceuta', 'Melilla',
];

// Fixed-width lines: 0-4 is the INE code and 42-46, the postal code.
$postal_codes = [];
foreach (new SplFileObject($tram_file) as $line) {
  $postal_code = substr((string) $line, 42, 5);
  // The source has some codes of provinces that do not exist.
  if (preg_match('/^(0[1-9]|[1-4]\d|5[0-2])\d{3}$/D', $postal_code)) {
    $postal_codes[substr((string) $line, 0, 5)][$postal_code] = $postal_code;
  }
}

$master = mb_convert_encoding((string) file_get_contents($master_file), 'UTF-8', 'ISO-8859-15');
$municipalities = json_decode($master, TRUE, 512, JSON_THROW_ON_ERROR);
usort(
  $municipalities,
  static fn(array $a, array $b): int => (int) $b['num_hab'] <=> (int) $a['num_hab'] ?: $a['id'] <=> $b['id'],
);

$lines = '';
foreach ($municipalities as $municipality) {
  $code = substr($municipality['id'], 2);
  // Put the article first in each language: "Coruña, A" is "A Coruña", and
  // "Pinós, el/Pinoso" is "El Pinós/Pinoso".
  $parts = [];
  foreach (explode('/', trim($municipality['nombre'])) as $part) {
    if (preg_match("/^(.+), (l'|\\p{L}{1,3})$/iu", $part, $matches)) {
      $part = ucfirst($matches[2]) . (str_ends_with($matches[2], "'") ? '' : ' ') . $matches[1];
    }
    $parts[] = $part;
  }
  $name = implode('/', $parts);
  $codes = $postal_codes[$code] ?? [];
  sort($codes);
  $lines .= implode(';', [$code, $name, $provinces[(int) substr($code, 0, 2) - 1], implode(' ', $codes)]) . "\n";
}
file_put_contents(__DIR__ . '/../data/municipalities.csv', $lines);
