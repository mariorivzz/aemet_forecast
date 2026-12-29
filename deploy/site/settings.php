<?php

/**
 * @file
 * Settings of the container image.
 *
 * The image is the same in every environment: what changes, and every secret,
 * comes from environment variables.
 */

declare(strict_types=1);

/**
 * Reads a required variable, or stops with a clear message in the logs.
 */
$required = static function (string $name): string {
  $value = getenv($name);
  if ($value === FALSE || $value === '') {
    throw new \RuntimeException("The environment variable $name is missing.");
  }
  return $value;
};

$databases['default']['default'] = [
  'driver' => 'mysql',
  'host' => $required('DB_HOST'),
  'port' => getenv('DB_PORT') ?: '3306',
  'database' => $required('DB_NAME'),
  'username' => $required('DB_USER'),
  'password' => $required('DB_PASSWORD'),
  'prefix' => '',
  'isolation_level' => 'READ COMMITTED',
];

$settings['hash_salt'] = $required('HASH_SALT');

// Regular expressions separated by spaces, such as "^tiempo\.example\.com$".
$settings['trusted_host_patterns'] = explode(' ', $required('TRUSTED_HOSTS'));

// Optional: without it, the site works and shows a notice.
$settings['aemet_forecast.api_key'] = getenv('AEMET_API_KEY') ?: '';

$settings['config_sync_directory'] = '../config/sync';
$settings['file_public_path'] = 'sites/default/files';
$settings['file_temp_path'] = '/tmp';
// Compiled templates belong to each container, not to the shared volume.
$settings['php_storage']['twig']['directory'] = '/tmp/php';
// The code is read-only, so Drupal does not need to protect this folder.
$settings['skip_permissions_hardening'] = TRUE;
