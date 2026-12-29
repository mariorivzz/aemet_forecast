<?php

/**
 * @file
 * Configures the demo site. "ddev setup" runs it once, after installing Drupal.
 */

declare(strict_types=1);

use Drupal\block\Entity\Block;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;

$config = \Drupal::configFactory();
$config->getEditable('system.theme')->set('default', 'cielo')->save();
$config->getEditable('system.date')
  ->set('timezone.default', 'Europe/Madrid')
  ->set('country.default', 'ES')
  ->set('first_day', 1)
  ->save();

// The front page only needs a title: the block provides the content.
if (!NodeType::load('page')) {
  NodeType::create(['type' => 'page', 'name' => 'Página básica', 'display_submitted' => FALSE])->save();
}
$node = Node::create([
  'type' => 'page',
  'title' => 'Predicción para los próximos días',
  'uid' => 1,
  'status' => 1,
  'promote' => 0,
]);
$node->save();
$config->getEditable('system.site')->set('page.front', '/node/' . $node->id())->save();

// Installing a theme copies the blocks of the previous one. Start from zero.
$storage = \Drupal::entityTypeManager()->getStorage('block');
$storage->delete($storage->loadByProperties(['theme' => 'cielo']));

// Plugin, region, label and settings of each block, in order.
$blocks = [
  'branding' => [
    'system_branding_block',
    'header',
    'Nombre del sitio',
    ['use_site_logo' => FALSE, 'use_site_name' => TRUE, 'use_site_slogan' => FALSE],
  ],
  'account_menu' => ['system_menu_block:account', 'menu', 'Menú de usuario', ['level' => 1, 'depth' => 1]],
  'messages' => ['system_messages_block', 'highlighted', 'Mensajes', []],
  'page_title' => ['page_title_block', 'content', 'Título de la página', []],
  'tabs' => ['local_tasks_block', 'content', 'Pestañas', ['primary' => TRUE, 'secondary' => FALSE]],
  'forecast' => [
    'aemet_forecast_daily',
    'content',
    'Predicción diaria de AEMET',
    ['municipality_code' => '28079', 'show_search' => TRUE],
  ],
  'content' => ['system_main_block', 'content', 'Contenido principal', []],
];
$front_page_only = ['request_path' => ['id' => 'request_path', 'negate' => FALSE, 'pages' => '<front>']];
$weight = 0;
foreach ($blocks as $id => [$plugin, $region, $label, $settings]) {
  Block::create([
    'id' => "cielo_$id",
    'plugin' => $plugin,
    'theme' => 'cielo',
    'region' => $region,
    'weight' => $weight++,
    'settings' => $settings + ['label' => $label, 'label_display' => '0'],
    'visibility' => $id === 'forecast' ? $front_page_only : [],
  ])->save();
}
