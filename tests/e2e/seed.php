<?php
/**
 * Seeds the development site for the HTTP end-to-end tests and prints the
 * fixture IDs as one `E2E_FIXTURES=<json>` line.
 *
 * Run with: wp-env run cli --env-cwd=wp-content/plugins/wp-graphql-crb wp eval-file tests/e2e/seed.php
 * Idempotent: fixtures from a previous run are deleted first.
 */

if (!defined('WP_CLI')) {
  exit(1);
}

// Pretty permalinks, so the endpoint is /graphql.
update_option('permalink_structure', '/%postname%/');
flush_rewrite_rules(true);

foreach (get_posts(['post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_crb_e2e_fixture']) as $old) {
  wp_delete_post($old->ID, true);
}

$admin = get_user_by('login', 'crb-e2e-admin');
if (!$admin) {
  $admin_id = wp_insert_user([
    'user_login' => 'crb-e2e-admin',
    'user_email' => 'crb-e2e-admin@example.test',
    'user_pass' => wp_generate_password(32),
    'role' => 'administrator',
  ]);
  $admin = get_user_by('id', $admin_id);
}

foreach (WP_Application_Passwords::get_user_application_passwords($admin->ID) as $item) {
  WP_Application_Passwords::delete_application_password($admin->ID, $item['uuid']);
}
[$app_password] = WP_Application_Passwords::create_new_application_password($admin->ID, ['name' => 'wp-graphql-crb e2e']);

$mark = ['_crb_e2e_fixture' => 1];
$published = wp_insert_post(['post_title' => 'E2E published', 'post_status' => 'publish', 'post_author' => $admin->ID, 'meta_input' => $mark]);
$protected = wp_insert_post(['post_title' => 'E2E protected', 'post_status' => 'publish', 'post_password' => 'hunter2', 'post_author' => $admin->ID, 'meta_input' => $mark]);
$draft = wp_insert_post(['post_title' => 'E2E draft', 'post_status' => 'draft', 'post_author' => $admin->ID, 'meta_input' => $mark]);

carbon_set_post_meta($published, 'crb_text', 'public value');
carbon_set_post_meta($published, 'crb_map', ['value' => '-23.62,-45.41', 'lat' => -23.62, 'lng' => -45.41, 'zoom' => 12, 'address' => 'Caraguatatuba, SP']);
carbon_set_post_meta($protected, 'crb_text', 'protected secret');
carbon_set_post_meta($draft, 'crb_text', 'draft secret');

$notoptions = wp_cache_get('notoptions', 'options');
if (!is_array($notoptions)) {
  wp_cache_set('notoptions', [], 'options');
}
carbon_set_theme_option('crb_site_tagline', 'Served over HTTP');

echo 'E2E_FIXTURES=' . wp_json_encode([
  'published' => $published,
  'protected' => $protected,
  'draft' => $draft,
  'adminLogin' => $admin->user_login,
  'appPassword' => $app_password,
]) . "\n";
