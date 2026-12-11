<?php
/**
 * Test fixtures for wp-graphql-crb (loaded as a mu-plugin by wp-env only).
 *
 * Registers one container of every supported type so the smoke test can
 * query them through WPGraphQL.
 */

use Carbon_Fields\Container\Container;
use Carbon_Fields\Field\Field;
use WpGraphQLCrb\Container as GraphQLContainer;

// wp-env loads this file as a mu-plugin and the PHPUnit bootstrap requires it too.
if (defined('WP_GRAPHQL_CRB_FIXTURES_LOADED')) {
  return;
}
define('WP_GRAPHQL_CRB_FIXTURES_LOADED', true);

add_action('after_setup_theme', function () {
  if (class_exists('\\Carbon_Fields\\Carbon_Fields')) {
    \Carbon_Fields\Carbon_Fields::boot();
  }
}, 20);

add_action('carbon_fields_register_fields', function () {
  if (!class_exists(GraphQLContainer::class)) {
    return;
  }

  GraphQLContainer::register(
    Container::make('post_meta', 'CRB Test Post Meta')
      ->where('post_type', '=', 'post')
      ->add_fields([
        Field::make('text', 'crb_text'),
        Field::make('text', 'crb_number')->set_attribute('type', 'number'),
        Field::make('rich_text', 'crb_rich_text'),
        Field::make('checkbox', 'crb_checkbox'),
        Field::make('select', 'crb_select')->set_options(['a' => 'Option A', 'b' => 'Option B']),
        Field::make('multiselect', 'crb_multiselect')->set_options(['a' => 'Option A', 'b' => 'Option B']),
        Field::make('set', 'crb_set')->set_options(['x' => 'X', 'y' => 'Y']),
        Field::make('map', 'crb_map'),
        Field::make('image', 'crb_image'),
        Field::make('image', 'crb_image_url')->set_value_type('url'),
        Field::make('media_gallery', 'crb_gallery'),
        Field::make('association', 'crb_related')->set_types([
          ['type' => 'post', 'post_type' => 'post'],
          ['type' => 'post', 'post_type' => 'page'],
        ]),
        Field::make('separator', 'crb_separator'),
        Field::make('html', 'crb_html')->set_html('<p>Admin-only markup</p>'),
        // Other scalar-valued field types (all resolve as String).
        Field::make('textarea', 'crb_textarea'),
        Field::make('date', 'crb_date'),
        Field::make('date_time', 'crb_date_time'),
        Field::make('time', 'crb_time'),
        Field::make('color', 'crb_color'),
        Field::make('file', 'crb_file'),
        Field::make('file', 'crb_file_url')->set_value_type('url'),
        Field::make('oembed', 'crb_oembed'),
        Field::make('radio', 'crb_radio')->set_options(['left' => 'Left', 'right' => 'Right']),
        Field::make('radio_image', 'crb_radio_image')->set_options(['one' => 'https://example.test/one.png', 'two' => 'https://example.test/two.png']),
        Field::make('hidden', 'crb_hidden'),
        Field::make('sidebar', 'crb_sidebar'),
        Field::make('complex', 'crb_sections')
          ->add_fields('hero', [
            Field::make('text', 'title'),
            Field::make('image', 'background'),
          ])
          ->add_fields('gallery', [
            Field::make('complex', 'slides')->add_fields([
              Field::make('text', 'caption'),
            ]),
          ]),
      ])
  );

  GraphQLContainer::register(
    Container::make('term_meta', 'CRB Test Term Meta')
      ->where('term_taxonomy', '=', 'category')
      ->add_fields([
        Field::make('text', 'crb_term_color'),
      ])
  );

  GraphQLContainer::register(
    Container::make('user_meta', 'CRB Test User Meta')
      ->add_fields([
        Field::make('text', 'crb_user_twitter'),
      ])
  );

  GraphQLContainer::register(
    Container::make('comment_meta', 'CRB Test Comment Meta')
      ->add_fields([
        Field::make('text', 'crb_comment_rating'),
      ])
  );

  GraphQLContainer::register(
    Container::make('theme_options', 'CRB Test Theme Options')
      ->add_fields([
        Field::make('text', 'crb_site_tagline'),
        Field::make('header_scripts', 'crb_header_scripts'),
        Field::make('footer_scripts', 'crb_footer_scripts'),
        Field::make('complex', 'crb_social_links')->add_fields([
          Field::make('text', 'network'),
          Field::make('text', 'url'),
        ]),
      ])
  );
});
