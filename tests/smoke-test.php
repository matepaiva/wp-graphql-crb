<?php
/**
 * End-to-end smoke test: seeds Carbon Fields data and queries it through WPGraphQL.
 *
 * Run inside the wp-env CLI container:
 *   npm test
 * which is:
 *   wp-env run cli --env-cwd=wp-content/plugins/wp-graphql-crb wp eval-file tests/smoke-test.php
 *
 * Exits non-zero on the first failing assertion.
 */

if (!defined('WP_CLI') || !WP_CLI) {
  echo "Run this file with `wp eval-file`.\n";
  exit(1);
}

// `wp eval-file` includes this file inside a function, so use $GLOBALS explicitly.
$GLOBALS['crb_failures'] = 0;
$GLOBALS['crb_passes'] = 0;

function crb_assert_same($expected, $actual, string $label)
{
  if ($expected === $actual) {
    $GLOBALS['crb_passes']++;
    WP_CLI::log("  ok   $label");
    return;
  }
  $GLOBALS['crb_failures']++;
  WP_CLI::warning("FAIL $label\n    expected: " . var_export($expected, true) . "\n    actual:   " . var_export($actual, true));
}

function crb_query(string $query, array $variables = [])
{
  $result = graphql(['query' => $query, 'variables' => $variables]);
  $result = json_decode(wp_json_encode($result), true);

  if (!empty($result['errors'])) {
    WP_CLI::error("GraphQL errors:\n" . wp_json_encode($result['errors'], JSON_PRETTY_PRINT));
  }

  foreach ($result['extensions']['debug'] ?? [] as $debug) {
    WP_CLI::warning('GraphQL debug: ' . wp_json_encode($debug));
  }

  return $result['data'];
}

/* -------------------------------------------------------------------------
 * Environment
 * ---------------------------------------------------------------------- */

WP_CLI::log('WordPress ' . get_bloginfo('version') . ' / PHP ' . PHP_VERSION . ' / WPGraphQL ' . (defined('WPGRAPHQL_VERSION') ? WPGRAPHQL_VERSION : '?'));

if (!function_exists('graphql')) {
  WP_CLI::error('WPGraphQL is not active.');
}
if (!function_exists('carbon_set_post_meta')) {
  WP_CLI::error('Carbon Fields is not loaded (did you run `composer install`?).');
}

/* -------------------------------------------------------------------------
 * Seed data (idempotent: previous fixtures are removed first)
 * ---------------------------------------------------------------------- */

foreach (get_posts(['post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_crb_smoke_fixture']) as $old) {
  wp_delete_post($old->ID, true);
}

$mark = ['_crb_smoke_fixture' => 1];

$related_post = wp_insert_post(['post_title' => 'Related post', 'post_status' => 'publish', 'meta_input' => $mark]);
$related_page = wp_insert_post(['post_title' => 'Related page', 'post_type' => 'page', 'post_status' => 'publish', 'meta_input' => $mark]);

$attachment_ids = [];
foreach (['one', 'two'] as $name) {
  $attachment_ids[] = wp_insert_attachment([
    'post_title' => "Image $name",
    'post_mime_type' => 'image/png',
    'post_status' => 'inherit',
    'guid' => "http://example.test/$name.png",
    'meta_input' => $mark,
  ]);
}

$user_id = (int) (get_user_by('login', 'admin')->ID ?? 1);
$post_id = wp_insert_post(['post_title' => 'CRB smoke test', 'post_status' => 'publish', 'post_author' => $user_id, 'meta_input' => $mark]);

carbon_set_post_meta($post_id, 'crb_text', 'Hello GraphQL');
carbon_set_post_meta($post_id, 'crb_number', '42.5');
carbon_set_post_meta($post_id, 'crb_rich_text', 'Rich *text*');
carbon_set_post_meta($post_id, 'crb_checkbox', true);
carbon_set_post_meta($post_id, 'crb_select', 'b');
carbon_set_post_meta($post_id, 'crb_multiselect', ['a', 'b']);
carbon_set_post_meta($post_id, 'crb_set', ['y']);
carbon_set_post_meta($post_id, 'crb_map', [
  'value' => '-23.62,-45.41',
  'lat' => -23.62,
  'lng' => -45.41,
  'zoom' => 12,
  'address' => 'Caraguatatuba, SP',
]);
carbon_set_post_meta($post_id, 'crb_image', $attachment_ids[0]);
carbon_set_post_meta($post_id, 'crb_image_url', 'http://example.test/one.png');
carbon_set_post_meta($post_id, 'crb_gallery', $attachment_ids);
carbon_set_post_meta($post_id, 'crb_related', [
  ['type' => 'post', 'subtype' => 'post', 'id' => $related_post, 'value' => "post:post:$related_post"],
  ['type' => 'post', 'subtype' => 'page', 'id' => $related_page, 'value' => "post:page:$related_page"],
]);
carbon_set_post_meta($post_id, 'crb_sections', [
  ['_type' => 'hero', 'title' => 'Welcome', 'background' => $attachment_ids[1]],
  ['_type' => 'gallery', 'slides' => [['caption' => 'First'], ['caption' => 'Second']]],
]);

// Empty post: every field unset, must resolve without errors.
$empty_post_id = wp_insert_post(['post_title' => 'CRB empty', 'post_status' => 'publish', 'meta_input' => $mark]);

$category_id = (int) get_option('default_category');
carbon_set_term_meta($category_id, 'crb_term_color', '#ff6600');

$user_id = (int) (get_user_by('login', 'admin')->ID ?? 1);
carbon_set_user_meta($user_id, 'crb_user_twitter', '@crb');

$comment_id = wp_insert_comment([
  'comment_post_ID' => $post_id,
  'comment_content' => 'Nice post',
  'comment_approved' => 1,
  'user_id' => $user_id,
]);
carbon_set_comment_meta($comment_id, 'crb_comment_rating', '5');

carbon_set_theme_option('crb_site_tagline', 'Headless all the things');
carbon_set_theme_option('crb_social_links', [
  ['network' => 'github', 'url' => 'https://github.com/matepaiva/wp-graphql-crb'],
]);

/* -------------------------------------------------------------------------
 * post_meta
 * ---------------------------------------------------------------------- */

WP_CLI::log('post_meta');

$data = crb_query('query ($id: ID!) {
  post(id: $id, idType: DATABASE_ID) {
    crbText
    crbNumber
    crbRichText
    crbCheckbox
    crbSelect { id value label }
    crbMultiselect { value label }
    crbSet { id value label }
    crbMap { value lat lng zoom address }
    crbImage { databaseId }
    crbImageUrl
    crbGallery { databaseId }
    crbRelated {
      __typename
      ... on Post { databaseId }
      ... on Page { databaseId }
    }
    crbSections {
      _type
      title
      background { databaseId }
      slides { caption }
    }
  }
}', ['id' => $post_id]);

$post = $data['post'];
crb_assert_same('Hello GraphQL', $post['crbText'], 'text');
crb_assert_same(42.5, $post['crbNumber'], 'number text field resolves as Float');
crb_assert_same(true, strpos($post['crbRichText'], 'Rich') !== false && strpos($post['crbRichText'], '<p>') !== false, 'rich_text runs through the_content');
crb_assert_same(true, $post['crbCheckbox'], 'checkbox');
crb_assert_same(['id' => 'b', 'value' => 'b', 'label' => 'Option B'], $post['crbSelect'], 'select');
crb_assert_same([['value' => 'a', 'label' => 'Option A'], ['value' => 'b', 'label' => 'Option B']], $post['crbMultiselect'], 'multiselect');
crb_assert_same([['id' => 'x', 'value' => false, 'label' => 'X'], ['id' => 'y', 'value' => true, 'label' => 'Y']], $post['crbSet'], 'set');
crb_assert_same(['value' => '-23.62,-45.41', 'lat' => -23.62, 'lng' => -45.41, 'zoom' => 12, 'address' => 'Caraguatatuba, SP'], $post['crbMap'], 'map (#15)');
crb_assert_same($attachment_ids[0], $post['crbImage']['databaseId'] ?? null, 'image resolves to MediaItem');
crb_assert_same('http://example.test/one.png', $post['crbImageUrl'], 'image with value_type url resolves to String');
crb_assert_same($attachment_ids, array_column($post['crbGallery'], 'databaseId'), 'media_gallery');
crb_assert_same(
  [['__typename' => 'Post', 'databaseId' => $related_post], ['__typename' => 'Page', 'databaseId' => $related_page]],
  $post['crbRelated'],
  'association with multiple post types (union)'
);
crb_assert_same('hero', $post['crbSections'][0]['_type'], 'complex: _type of first group');
crb_assert_same('Welcome', $post['crbSections'][0]['title'], 'complex: text in group');
crb_assert_same($attachment_ids[1], $post['crbSections'][0]['background']['databaseId'] ?? null, 'complex: image in group');
crb_assert_same('gallery', $post['crbSections'][1]['_type'], 'complex: _type of second group');
crb_assert_same([['caption' => 'First'], ['caption' => 'Second']], $post['crbSections'][1]['slides'], 'complex: nested complex');
crb_assert_same(null, $post['crbSections'][1]['title'], 'complex: field from another group is null');

$data = crb_query('query ($id: ID!) {
  post(id: $id, idType: DATABASE_ID) {
    crbText crbNumber crbCheckbox
    crbSelect { value } crbMultiselect { value } crbSet { value }
    crbMap { lat } crbImage { databaseId } crbGallery { databaseId }
    crbRelated { __typename } crbSections { _type }
  }
}', ['id' => $empty_post_id]);

$empty = $data['post'];
// An unset map field returns Carbon Fields' default position, like carbon_get_post_meta().
$default_map = carbon_get_post_meta($empty_post_id, 'crb_map');
crb_assert_same((float) $default_map['lat'], $empty['crbMap']['lat'] ?? null, 'empty map mirrors carbon_get_post_meta() default');
crb_assert_same(null, $empty['crbImage'], 'empty image is null');
crb_assert_same(null, $empty['crbNumber'], 'empty number is null');
crb_assert_same([], $empty['crbGallery'], 'empty gallery is []');
crb_assert_same([], $empty['crbRelated'], 'empty association is []');
crb_assert_same([], $empty['crbSections'], 'empty complex is []');

/* -------------------------------------------------------------------------
 * term_meta, user_meta, comment_meta
 * ---------------------------------------------------------------------- */

WP_CLI::log('term_meta / user_meta / comment_meta');

$data = crb_query('query ($cat: ID!, $user: ID!, $comment: ID!) {
  category(id: $cat, idType: DATABASE_ID) { crbTermColor }
  user(id: $user, idType: DATABASE_ID) { crbUserTwitter }
  comment(id: $comment, idType: DATABASE_ID) { crbCommentRating }
}', ['cat' => $category_id, 'user' => $user_id, 'comment' => $comment_id]);

crb_assert_same('#ff6600', $data['category']['crbTermColor'], 'term_meta');
crb_assert_same('@crb', $data['user']['crbUserTwitter'] ?? null, 'user_meta');
crb_assert_same('5', $data['comment']['crbCommentRating'], 'comment_meta');

/* -------------------------------------------------------------------------
 * theme_options
 * ---------------------------------------------------------------------- */

WP_CLI::log('theme_options');

$data = crb_query('{
  crbThemeOptions {
    crbSiteTagline
    crbSocialLinks { network url }
  }
}');

crb_assert_same('Headless all the things', $data['crbThemeOptions']['crbSiteTagline'], 'theme option text');
crb_assert_same([['network' => 'github', 'url' => 'https://github.com/matepaiva/wp-graphql-crb']], $data['crbThemeOptions']['crbSocialLinks'], 'theme option complex');

/* ---------------------------------------------------------------------- */

if ($GLOBALS['crb_failures'] > 0) {
  WP_CLI::error("{$GLOBALS['crb_failures']} assertion(s) failed, {$GLOBALS['crb_passes']} passed.");
}

WP_CLI::success("All {$GLOBALS['crb_passes']} assertions passed.");
