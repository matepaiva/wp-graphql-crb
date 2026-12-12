<?php

namespace WpGraphQLCrb\Tests;

/**
 * The public filters `wp_graphql_crb_type` and `wp_graphql_crb_resolver_name`.
 */
class FiltersTest extends TestCase
{
  public function test_type_filter_receives_the_graphql_and_carbon_types()
  {
    $calls = [];
    add_filter('wp_graphql_crb_type', function ($type, $crb_type) use (&$calls) {
      $calls[$crb_type] = $type;
      return $type;
    }, 10, 2);

    $this->typeFields('Post');

    $this->assertSame('String', $calls['textarea']);
    $this->assertSame('Crb_Select', $calls['select']);
    $this->assertSame('Crb_Map', $calls['map']);
    $this->assertSame(['list_of' => 'mediaItem'], $calls['media_gallery']);
  }

  public function test_type_filter_changes_the_schema_type()
  {
    add_filter('wp_graphql_crb_type', function ($type, $crb_type) {
      return $crb_type === 'hidden' ? 'Boolean' : $type;
    }, 10, 2);
    $post_id = $this->createPost([], ['crb_hidden' => '1']);

    $this->assertSame('Boolean', $this->typeFields('Post')['crbHidden']);

    $data = $this->query('query ($id: ID!) { post(id: $id, idType: DATABASE_ID) { crbHidden } }', ['id' => $post_id]);
    $this->assertTrue($data['post']['crbHidden']);
  }

  public function test_resolver_name_filter_receives_the_graphql_type()
  {
    $calls = [];
    add_filter('wp_graphql_crb_resolver_name', function ($resolver, $type) use (&$calls) {
      $calls[$type] = $resolver;
      return $resolver;
    }, 10, 2);
    $post_id = $this->createPost([], ['crb_text' => 'x', 'crb_number' => '1', 'crb_map' => ['lat' => 1, 'lng' => 2]]);

    $this->query('query ($id: ID!) { post(id: $id, idType: DATABASE_ID) { crbText crbNumber crbMap { lat } } }', ['id' => $post_id]);

    $this->assertSame('getScalar', $calls['String']);
    $this->assertSame('getFloat', $calls['Float']);
    $this->assertSame('getMap', $calls['Crb_Map']);
  }

  public function test_resolver_name_filter_changes_the_resolver()
  {
    add_filter('wp_graphql_crb_resolver_name', function ($resolver, $type) {
      // Swap the resolver of every Float field.
      return $type === 'Float' ? 'getNull' : $resolver;
    }, 10, 2);
    $post_id = $this->createPost([], ['crb_number' => '42.5', 'crb_text' => 'still here']);

    $data = $this->query('query ($id: ID!) { post(id: $id, idType: DATABASE_ID) { crbNumber crbText } }', ['id' => $post_id]);

    $this->assertNull($data['post']['crbNumber']);
    $this->assertSame('still here', $data['post']['crbText']);
  }
}
