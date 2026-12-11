<?php
/**
 * WordPress test-suite configuration for wp-env.
 *
 * wp-env's own wp-tests-config.php points at the development site's database,
 * and the WordPress test suite drops every table of the database it runs on.
 * This file uses a separate database (created on demand) so `npm test` never
 * wipes the development site that the HTTP end-to-end tests run against.
 */

$db_host = getenv('WORDPRESS_DB_HOST') ?: 'mysql';
$db_user = getenv('WORDPRESS_DB_USER') ?: 'root';
$db_password = getenv('WORDPRESS_DB_PASSWORD') ?: 'password';
$db_name = getenv('WP_TESTS_DB_NAME') ?: 'wordpress_phpunit';

define('DB_NAME', $db_name);
define('DB_USER', $db_user);
define('DB_PASSWORD', $db_password);
define('DB_HOST', $db_host);
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

$table_prefix = 'wptests_';

define('ABSPATH', getenv('WP_TESTS_ABSPATH') ?: '/var/www/html/');
define('WP_DEFAULT_THEME', 'default');
define('WP_TESTS_DOMAIN', 'example.org');
define('WP_TESTS_EMAIL', 'admin@example.org');
define('WP_TESTS_TITLE', 'Test Blog');
define('WP_PHP_BINARY', 'php');
define('WPLANG', '');
define('WP_DEBUG', true);
define('GRAPHQL_DEBUG', true);

// Create the test database if it does not exist yet.
$host_parts = explode(':', $db_host, 2);
mysqli_report(MYSQLI_REPORT_OFF);
$mysqli = @new mysqli($host_parts[0], $db_user, $db_password, '', isset($host_parts[1]) ? (int) $host_parts[1] : 3306);
if ($mysqli->connect_errno) {
  fwrite(STDERR, "Cannot connect to MySQL at {$db_host}: {$mysqli->connect_error}\n");
  exit(1);
}
$mysqli->query('CREATE DATABASE IF NOT EXISTS `' . $mysqli->real_escape_string($db_name) . '`');
$mysqli->close();
unset($host_parts, $mysqli, $db_host, $db_user, $db_password, $db_name);
