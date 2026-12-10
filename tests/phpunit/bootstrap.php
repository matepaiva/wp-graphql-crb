<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (shipped by wp-env at
 * /wordpress-phpunit), WPGraphQL, Carbon Fields, this plugin and the fixtures.
 */

$plugin_dir = dirname(__DIR__, 2);
$tests_dir = getenv('WP_TESTS_DIR') ?: '/wordpress-phpunit';

if (!file_exists($tests_dir . '/includes/functions.php')) {
  fwrite(STDERR, "WordPress test suite not found in {$tests_dir}. Run the tests inside wp-env: `npm test`.\n");
  exit(1);
}

define('WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php');
define('WP_TESTS_PHPUNIT_POLYFILLS_PATH', $plugin_dir . '/vendor/yoast/phpunit-polyfills');

require_once $plugin_dir . '/vendor/autoload.php';
require_once $tests_dir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', function () use ($plugin_dir) {
  require_once WP_PLUGIN_DIR . '/wp-graphql/wp-graphql.php';
  require_once $plugin_dir . '/wp-graphql-crb.php';
  // Loaded automatically by wp-env as a mu-plugin; required explicitly so the
  // suite also works when the mu-plugins mapping is absent.
  require_once $plugin_dir . '/tests/mu-plugins/wp-graphql-crb-fixtures.php';
});

require $tests_dir . '/includes/bootstrap.php';

