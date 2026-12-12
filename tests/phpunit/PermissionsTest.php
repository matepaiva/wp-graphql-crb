<?php

namespace WpGraphQLCrb\Tests;

/**
 * Carbon Fields must follow WPGraphQL's model visibility: nothing stored on
 * content a visitor cannot read may be returned to that visitor.
 */
class PermissionsTest extends TestCase
{
  private const SECRET = 'top secret value';

  private function postFields(int $post_id): ?array
  {
    $data = $this->query('query ($id: ID!) {
      post(id: $id, idType: DATABASE_ID) {
        databaseId
        crbText
        crbSelect { value }
        crbMap { address }
        crbSections { _type title }
      }
    }', ['id' => $post_id]);

    return $data['post'];
  }

  private function createSecretPost(array $args): int
  {
    return $this->createPost($args, [
      'crb_text' => self::SECRET,
      'crb_select' => 'b',
      'crb_map' => ['value' => '1,2', 'lat' => 1, 'lng' => 2, 'zoom' => 3, 'address' => self::SECRET],
      'crb_sections' => [['_type' => 'hero', 'title' => self::SECRET]],
    ]);
  }

  private function assertNoSecret(?array $post): void
  {
    $this->assertStringNotContainsString(self::SECRET, (string) wp_json_encode($post));
  }

  public function test_visitor_cannot_read_fields_of_a_draft()
  {
    $post_id = $this->createSecretPost(['post_status' => 'draft']);

    $this->assertNull($this->postFields($post_id));
  }

  public function test_visitor_cannot_read_fields_of_a_private_post()
  {
    $post_id = $this->createSecretPost(['post_status' => 'private']);

    $this->assertNull($this->postFields($post_id));
  }

  public function test_visitor_cannot_read_fields_of_a_password_protected_post()
  {
    $post_id = $this->createSecretPost(['post_password' => 'hunter2']);

    $post = $this->postFields($post_id);

    // WPGraphQL returns the post as "restricted": the node exists but its content is hidden.
    $this->assertSame($post_id, $post['databaseId']);
    $this->assertNull($post['crbText']);
    $this->assertNull($post['crbSelect']);
    $this->assertNull($post['crbMap']);
    $this->assertNull($post['crbSections']);
    $this->assertNoSecret($post);
  }

  public function test_editor_can_read_fields_of_a_password_protected_post()
  {
    $post_id = $this->createSecretPost(['post_password' => 'hunter2']);
    $this->actAs('editor');

    $this->assertSame(self::SECRET, $this->postFields($post_id)['crbText']);
  }

  public function test_admin_can_read_fields_of_drafts_and_private_posts()
  {
    $draft_id = $this->createSecretPost(['post_status' => 'draft']);
    $private_id = $this->createSecretPost(['post_status' => 'private']);
    $this->actAs('administrator');

    $this->assertSame(self::SECRET, $this->postFields($draft_id)['crbText']);
    $this->assertSame(self::SECRET, $this->postFields($private_id)['crbText']);
  }

  public function test_author_can_read_fields_of_their_own_draft()
  {
    $author_id = $this->actAs('author');
    $post_id = $this->createSecretPost(['post_status' => 'draft', 'post_author' => $author_id]);

    $this->assertSame(self::SECRET, $this->postFields($post_id)['crbText']);
  }

  public function test_author_cannot_read_fields_of_someone_elses_draft()
  {
    $other_author = self::factory()->user->create(['role' => 'author']);
    $post_id = $this->createSecretPost(['post_status' => 'draft', 'post_author' => $other_author]);
    $this->actAs('author');

    $post = $this->postFields($post_id);

    if (null !== $post) {
      // WPGraphQL 2 tells users who can edit posts that the node exists, as "restricted".
      $this->assertNull($post['crbText']);
    }
    $this->assertNoSecret($post);
  }

  public function test_visitor_connection_does_not_include_fields_of_unpublished_posts()
  {
    $this->createSecretPost(['post_status' => 'draft']);
    $this->createSecretPost(['post_status' => 'private']);
    $this->createSecretPost(['post_status' => 'pending']);
    $this->createSecretPost(['post_password' => 'hunter2']);
    $this->createPost([], ['crb_text' => 'public value']);

    $data = $this->query('{
      posts(first: 50, where: { stati: [PUBLISH, DRAFT, PRIVATE, PENDING] }) { nodes { crbText crbSections { title } } }
    }');

    $this->assertNoSecret($data['posts']);
    $this->assertContains('public value', array_column($data['posts']['nodes'], 'crbText'));
  }

  public function test_visitor_cannot_read_user_meta_of_a_user_without_published_content()
  {
    $user_id = self::factory()->user->create(['role' => 'subscriber']);
    carbon_set_user_meta($user_id, 'crb_user_twitter', self::SECRET);

    $data = $this->query('query ($id: ID!) { user(id: $id, idType: DATABASE_ID) { crbUserTwitter } }', ['id' => $user_id]);

    $this->assertNull($data['user']);
  }

  public function test_subscriber_cannot_read_user_meta_of_another_private_user()
  {
    $user_id = self::factory()->user->create(['role' => 'subscriber']);
    carbon_set_user_meta($user_id, 'crb_user_twitter', self::SECRET);
    $this->actAs('subscriber');

    $data = $this->query('query ($id: ID!) { user(id: $id, idType: DATABASE_ID) { crbUserTwitter } }', ['id' => $user_id]);

    $this->assertNoSecret($data['user']);
  }

  public function test_users_can_read_their_own_user_meta()
  {
    $user_id = $this->actAs('subscriber');
    carbon_set_user_meta($user_id, 'crb_user_twitter', '@me');

    $data = $this->query('{ viewer { crbUserTwitter } }');

    $this->assertSame('@me', $data['viewer']['crbUserTwitter']);
  }

  public function test_visitor_cannot_read_meta_of_an_unapproved_comment()
  {
    $post_id = $this->createPost();
    $comment_id = self::factory()->comment->create(['comment_post_ID' => $post_id, 'comment_approved' => 0]);
    carbon_set_comment_meta($comment_id, 'crb_comment_rating', self::SECRET);

    $data = $this->query('query ($id: ID!) { comment(id: $id, idType: DATABASE_ID) { crbCommentRating } }', ['id' => $comment_id]);

    $this->assertNoSecret($data['comment']);
  }

  public function test_admin_can_read_meta_of_an_unapproved_comment()
  {
    $post_id = $this->createPost();
    $comment_id = self::factory()->comment->create(['comment_post_ID' => $post_id, 'comment_approved' => 0]);
    carbon_set_comment_meta($comment_id, 'crb_comment_rating', '4');
    $this->actAs('administrator');

    $data = $this->query('query ($id: ID!) { comment(id: $id, idType: DATABASE_ID) { crbCommentRating } }', ['id' => $comment_id]);

    $this->assertSame('4', $data['comment']['crbCommentRating']);
  }

  public function test_visitor_cannot_read_comment_meta_on_a_private_post()
  {
    $post_id = $this->createPost(['post_status' => 'private']);
    $comment_id = self::factory()->comment->create(['comment_post_ID' => $post_id, 'comment_approved' => 1]);
    carbon_set_comment_meta($comment_id, 'crb_comment_rating', self::SECRET);

    $data = $this->query('query ($id: ID!) { comment(id: $id, idType: DATABASE_ID) { crbCommentRating } }', ['id' => $comment_id]);

    $this->assertNoSecret($data['comment']);
  }

  public function test_theme_options_are_public_by_default()
  {
    $this->setThemeOption('crb_site_tagline', 'Public tagline');

    $anonymous = $this->query('{ crbThemeOptions { crbSiteTagline } }');
    $this->actAs('administrator');
    $admin = $this->query('{ crbThemeOptions { crbSiteTagline } }');

    $this->assertSame('Public tagline', $anonymous['crbThemeOptions']['crbSiteTagline']);
    $this->assertSame($anonymous, $admin);
  }

  public function test_visibility_filter_can_restrict_theme_options_to_logged_in_users()
  {
    $this->setThemeOption('crb_site_tagline', 'Members only');
    add_filter('wp_graphql_crb_is_field_visible', function ($visible, $field, $container) {
      return $container->type === 'theme_options' ? is_user_logged_in() : $visible;
    }, 10, 3);

    $anonymous = $this->query('{ crbThemeOptions { crbSiteTagline } }');
    $this->actAs('subscriber');
    $member = $this->query('{ crbThemeOptions { crbSiteTagline } }');

    $this->assertNull($anonymous['crbThemeOptions']['crbSiteTagline']);
    $this->assertSame('Members only', $member['crbThemeOptions']['crbSiteTagline']);
  }

  public function test_visibility_filter_can_hide_a_field_on_public_posts()
  {
    $post_id = $this->createPost([], ['crb_text' => 'internal note', 'crb_select' => 'a']);
    add_filter('wp_graphql_crb_is_field_visible', function ($visible, $field) {
      return $field->getBaseName() === 'crb_text' ? current_user_can('edit_posts') : $visible;
    }, 10, 2);

    $post = $this->postFields($post_id);

    $this->assertNull($post['crbText']);
    $this->assertSame('a', $post['crbSelect']['value']);
  }
}
