<?php

namespace WpGraphQLCrb\Tests;

/**
 * post_meta containers: one test per supported field type.
 */
class PostMetaFieldsTest extends TestCase
{
  private function queryPost(int $post_id, string $selection): array
  {
    $data = $this->query("query (\$id: ID!) { post(id: \$id, idType: DATABASE_ID) { $selection } }", ['id' => $post_id]);
    $this->assertNotNull($data['post'], 'The post should be visible');

    return $data['post'];
  }

  public function test_text_field_resolves_as_string()
  {
    $post_id = $this->createPost([], ['crb_text' => 'Hello GraphQL']);

    $this->assertSame('Hello GraphQL', $this->queryPost($post_id, 'crbText')['crbText']);
  }

  public function test_number_text_field_resolves_as_float()
  {
    $post_id = $this->createPost([], ['crb_number' => '42.5']);

    $this->assertSame(42.5, $this->queryPost($post_id, 'crbNumber')['crbNumber']);
  }

  public function test_rich_text_runs_through_the_content()
  {
    $post_id = $this->createPost([], ['crb_rich_text' => 'Rich *text*']);

    $html = $this->queryPost($post_id, 'crbRichText')['crbRichText'];

    $this->assertStringContainsString('<p>Rich *text*</p>', $html);
  }

  public function test_checkbox_resolves_as_boolean()
  {
    $post_id = $this->createPost([], ['crb_checkbox' => true]);

    $this->assertTrue($this->queryPost($post_id, 'crbCheckbox')['crbCheckbox']);
  }

  public function test_select_resolves_value_and_label()
  {
    $post_id = $this->createPost([], ['crb_select' => 'b']);

    $this->assertSame(
      ['id' => 'b', 'value' => 'b', 'label' => 'Option B'],
      $this->queryPost($post_id, 'crbSelect { id value label }')['crbSelect']
    );
  }

  public function test_multiselect_resolves_every_selected_option()
  {
    $post_id = $this->createPost([], ['crb_multiselect' => ['a', 'b']]);

    $this->assertSame(
      [['value' => 'a', 'label' => 'Option A'], ['value' => 'b', 'label' => 'Option B']],
      $this->queryPost($post_id, 'crbMultiselect { value label }')['crbMultiselect']
    );
  }

  public function test_set_resolves_every_option_with_its_selected_state()
  {
    $post_id = $this->createPost([], ['crb_set' => ['y']]);

    $this->assertSame(
      [['id' => 'x', 'value' => false, 'label' => 'X'], ['id' => 'y', 'value' => true, 'label' => 'Y']],
      $this->queryPost($post_id, 'crbSet { id value label }')['crbSet']
    );
  }

  /**
   * @see https://github.com/matepaiva/wp-graphql-crb/issues/15
   */
  public function test_map_resolves_as_crb_map()
  {
    $post_id = $this->createPost([], ['crb_map' => [
      'value' => '-23.62,-45.41',
      'lat' => -23.62,
      'lng' => -45.41,
      'zoom' => 12,
      'address' => 'Caraguatatuba, SP',
    ]]);

    $this->assertSame(
      ['value' => '-23.62,-45.41', 'lat' => -23.62, 'lng' => -45.41, 'zoom' => 12, 'address' => 'Caraguatatuba, SP'],
      $this->queryPost($post_id, 'crbMap { value lat lng zoom address }')['crbMap']
    );
  }

  public function test_image_resolves_as_media_item()
  {
    $attachment_id = $this->createAttachment('one');
    $post_id = $this->createPost([], ['crb_image' => $attachment_id]);

    $this->assertSame($attachment_id, $this->queryPost($post_id, 'crbImage { databaseId }')['crbImage']['databaseId']);
  }

  public function test_image_with_url_value_type_resolves_as_string()
  {
    $post_id = $this->createPost([], ['crb_image_url' => 'http://example.test/one.png']);

    $this->assertSame('http://example.test/one.png', $this->queryPost($post_id, 'crbImageUrl')['crbImageUrl']);
  }

  public function test_media_gallery_resolves_as_list_of_media_items()
  {
    $attachment_ids = [$this->createAttachment('one'), $this->createAttachment('two')];
    $post_id = $this->createPost([], ['crb_gallery' => $attachment_ids]);

    $this->assertSame($attachment_ids, array_column($this->queryPost($post_id, 'crbGallery { databaseId }')['crbGallery'], 'databaseId'));
  }

  public function test_association_with_several_post_types_resolves_as_union()
  {
    $related_post = $this->createPost(['post_title' => 'Related post']);
    $related_page = $this->createPost(['post_title' => 'Related page', 'post_type' => 'page']);
    $post_id = $this->createPost([], ['crb_related' => [
      ['type' => 'post', 'subtype' => 'post', 'id' => $related_post, 'value' => "post:post:$related_post"],
      ['type' => 'post', 'subtype' => 'page', 'id' => $related_page, 'value' => "post:page:$related_page"],
    ]]);

    $related = $this->queryPost($post_id, 'crbRelated {
      __typename
      ... on Post { databaseId }
      ... on Page { databaseId }
    }')['crbRelated'];

    $this->assertSame(
      [['__typename' => 'Post', 'databaseId' => $related_post], ['__typename' => 'Page', 'databaseId' => $related_page]],
      $related
    );
  }

  public function test_complex_field_with_several_groups_and_nesting()
  {
    $background = $this->createAttachment('background');
    $post_id = $this->createPost([], ['crb_sections' => [
      ['_type' => 'hero', 'title' => 'Welcome', 'background' => $background],
      ['_type' => 'gallery', 'slides' => [['caption' => 'First'], ['caption' => 'Second']]],
    ]]);

    $sections = $this->queryPost($post_id, 'crbSections {
      _type
      title
      background { databaseId }
      slides { caption }
    }')['crbSections'];

    $this->assertSame('hero', $sections[0]['_type'], '_type of the first group');
    $this->assertSame('Welcome', $sections[0]['title'], 'text field in a group');
    $this->assertSame($background, $sections[0]['background']['databaseId'], 'image field in a group');
    $this->assertSame('gallery', $sections[1]['_type'], '_type of the second group');
    $this->assertSame([['caption' => 'First'], ['caption' => 'Second']], $sections[1]['slides'], 'nested complex field');
    $this->assertNull($sections[1]['title'], 'a field of another group is null');
  }

  public function test_unset_fields_resolve_without_errors()
  {
    $post_id = $this->createPost();

    $post = $this->queryPost($post_id, '
      crbText crbNumber crbCheckbox
      crbSelect { value } crbMultiselect { value } crbSet { value }
      crbMap { lat } crbImage { databaseId } crbGallery { databaseId }
      crbRelated { __typename } crbSections { _type }
    ');

    // An unset map returns Carbon Fields' default position, like carbon_get_post_meta().
    $default_map = carbon_get_post_meta($post_id, 'crb_map');
    $this->assertSame((float) $default_map['lat'], $post['crbMap']['lat'], 'map mirrors carbon_get_post_meta() default');
    $this->assertNull($post['crbImage'], 'image');
    $this->assertNull($post['crbNumber'], 'number');
    $this->assertSame([], $post['crbGallery'], 'media gallery');
    $this->assertSame([], $post['crbRelated'], 'association');
    $this->assertSame([], $post['crbSections'], 'complex');
  }

  public function test_html_and_separator_fields_are_not_exposed()
  {
    $fields = $this->typeFields('Post');

    $this->assertArrayHasKey('crbText', $fields);
    $this->assertArrayNotHasKey('crbSeparator', $fields);
    $this->assertArrayNotHasKey('crbHtml', $fields);
  }
}
