<?php
/**
 * Plugin Name:       WPGraphQL for Carbon Fields
 * Plugin URI:        https://github.com/matepaiva/wp-graphql-crb
 * Description:       Exposes Carbon Fields containers to WPGraphQL queries.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Matheus Paiva
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       wp-graphql-crb
 *
 * This file is only needed when the package is installed as a WordPress
 * plugin. When it is installed as a Composer library, Composer's autoloader
 * loads the classes and this file is not used.
 */

if (!defined('ABSPATH')) {
  exit;
}

// Standalone plugin install with its own `composer install` (e.g. Carbon Fields bundled).
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
  require_once __DIR__ . '/vendor/autoload.php';
}

add_action('after_setup_theme', 'wp_graphql_crb_boot_plugin');
function wp_graphql_crb_boot_plugin() {
  if (class_exists('WpGraphQLCrb\\Container', false)) {
    return;
  }

  require_once __DIR__ . '/src/Container.php';
  require_once __DIR__ . '/src/Field.php';
  require_once __DIR__ . '/src/MetaResolver.php';
}
