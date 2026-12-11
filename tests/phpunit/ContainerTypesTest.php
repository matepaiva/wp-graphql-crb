<?php

namespace WpGraphQLCrb\Tests;

/**
 * term_meta, user_meta, comment_meta and theme_options containers.
 */
class ContainerTypesTest extends TestCase
{
  public function test_term_meta_is_added_to_the_taxonomy_type()
  {
    $category_id = self::factory()->category->create();
    carbon_set_term_meta($category_id, 'crb_term_color', '#ff6600');

    $data = $this->query('query ($id: ID!) { category(id: $id, idType: DATABASE_ID) { crbTermColor } }', ['id' => $category_id]);

    $this->assertSame('#ff6600', $data['category']['crbTermColor']);
  }

  public function test_user_meta_is_added_to_the_user_type()
  {
    $user_id = self::factory()->user->create(['role' => 'author']);
    // Users are only public to visitors once they have published content.
    $this->createPost(['post_author' => $user_id]);
    carbon_set_user_meta($user_id, 'crb_user_twitter', '@crb');

    $data = $this->query('query ($id: ID!) { user(id: $id, idType: DATABASE_ID) { crbUserTwitter } }', ['id' => $user_id]);

    $this->assertSame('@crb', $data['user']['crbUserTwitter']);
  }

  public function test_comment_meta_is_added_to_the_comment_type()
  {
    $post_id = $this->createPost();
    $comment_id = self::factory()->comment->create(['comment_post_ID' => $post_id, 'comment_approved' => 1]);
    carbon_set_comment_meta($comment_id, 'crb_comment_rating', '5');

    $data = $this->query('query ($id: ID!) { comment(id: $id, idType: DATABASE_ID) { crbCommentRating } }', ['id' => $comment_id]);

    $this->assertSame('5', $data['comment']['crbCommentRating']);
  }

  public function test_theme_options_scalar_field()
  {
    $this->setThemeOption('crb_site_tagline', 'Headless all the things');

    $data = $this->query('{ crbThemeOptions { crbSiteTagline } }');

    $this->assertSame('Headless all the things', $data['crbThemeOptions']['crbSiteTagline']);
  }

  public function test_theme_options_complex_field()
  {
    $this->setThemeOption('crb_social_links', [
      ['network' => 'github', 'url' => 'https://github.com/matepaiva/wp-graphql-crb'],
    ]);

    $data = $this->query('{ crbThemeOptions { crbSocialLinks { network url } } }');

    $this->assertSame([['network' => 'github', 'url' => 'https://github.com/matepaiva/wp-graphql-crb']], $data['crbThemeOptions']['crbSocialLinks']);
  }

  public function test_shared_types_survive_a_schema_rebuild()
  {
    // Before 1.0 the shared types were registered once per PHP process, so a
    // second schema build (WPGraphQL::clear_schema()) lost them.
    $this->assertNotEmpty($this->typeFields('Crb_Select'));
    \WPGraphQL::clear_schema();
    $this->assertNotEmpty($this->typeFields('Crb_Select'));
    $this->assertNotEmpty($this->typeFields('Crb_Map'));
    $this->assertNotEmpty($this->typeFields('Crb_ThemeOptions'));
  }
}
