<?php

namespace WpGraphQLCrb\Tests;

/**
 * Base class for the integration tests.
 *
 * Every test runs inside a database transaction that WP_UnitTestCase rolls
 * back afterwards, starts as an anonymous visitor and gets a fresh GraphQL
 * schema, so filters added by one test never leak into the next.
 */
abstract class TestCase extends \WP_UnitTestCase
{
  public function set_up()
  {
    parent::set_up();
    $this->failOnOwnDeprecations();
    wp_set_current_user(0);
    \WPGraphQL::clear_schema();
  }

  public function tear_down()
  {
    \WPGraphQL::clear_schema();
    restore_error_handler();
    parent::tear_down();
  }

  /**
   * Turn PHP deprecations raised by this plugin's own code into test failures.
   *
   * Deprecations from WordPress, WPGraphQL (and its bundled libraries) or
   * Carbon Fields are ignored: they are not ours to fix, and some of them
   * (e.g. PHP 8.4 "implicitly nullable" notices in WPGraphQL) would otherwise
   * fail every test on new PHP versions.
   */
  private function failOnOwnDeprecations(): void
  {
    $own_paths = [dirname(__DIR__, 2) . '/src/', dirname(__DIR__, 2) . '/wp-graphql-crb.php'];
    $previous = null;

    $previous = set_error_handler(function ($errno, $errstr, $errfile = '', $errline = 0) use (&$previous, $own_paths) {
      if (E_DEPRECATED === $errno || E_USER_DEPRECATED === $errno) {
        foreach ($own_paths as $path) {
          if (0 === strpos((string) $errfile, $path)) {
            throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
          }
        }
        return true;
      }

      return is_callable($previous) ? $previous($errno, $errstr, $errfile, $errline) : false;
    });
  }

  /**
   * Run a query and return the decoded response (`data`, `errors`, `extensions`).
   */
  protected function graphql(string $query, array $variables = []): array
  {
    $result = graphql(['query' => $query, 'variables' => $variables]);

    return json_decode(wp_json_encode($result), true);
  }

  /**
   * Run a query, assert that it has no errors and return its `data`.
   */
  protected function query(string $query, array $variables = []): array
  {
    $result = $this->graphql($query, $variables);

    $this->assertArrayNotHasKey('errors', $result, 'GraphQL errors: ' . wp_json_encode($result['errors'] ?? null, JSON_PRETTY_PRINT));

    return $result['data'];
  }

  /**
   * carbon_set_theme_option() wrapper.
   *
   * Carbon Fields 3.6 appends to the `notoptions` cache without checking that
   * it exists, which raises "Automatic conversion of false to array" on
   * PHP 8.1+ right after a cache flush (as at the start of every test).
   */
  protected function setThemeOption(string $name, $value): void
  {
    if (!is_array(wp_cache_get('notoptions', 'options'))) {
      wp_cache_set('notoptions', [], 'options');
    }

    carbon_set_theme_option($name, $value);
  }

  protected function actAs(string $role): int
  {
    $user_id = self::factory()->user->create(['role' => $role]);
    wp_set_current_user($user_id);

    return $user_id;
  }

  protected function createPost(array $args = [], array $carbon_meta = []): int
  {
    $post_id = self::factory()->post->create(array_merge(['post_status' => 'publish'], $args));

    foreach ($carbon_meta as $name => $value) {
      carbon_set_post_meta($post_id, $name, $value);
    }

    return $post_id;
  }

  protected function createAttachment(string $name): int
  {
    return self::factory()->attachment->create([
      'post_title' => $name,
      'post_mime_type' => 'image/png',
      'guid' => "http://example.test/{$name}.png",
    ]);
  }

  /**
   * Names and type names of the fields of a GraphQL type, from introspection.
   *
   * @return array<string, string> field name => type name (unwrapped from LIST/NON_NULL)
   */
  protected function typeFields(string $type_name): array
  {
    $data = $this->query('query ($name: String!) {
      __type(name: $name) {
        fields { name type { name kind ofType { name kind ofType { name } } } }
      }
    }', ['name' => $type_name]);

    $fields = [];
    foreach ($data['__type']['fields'] ?? [] as $field) {
      $type = $field['type'];
      while (null === $type['name'] && isset($type['ofType'])) {
        $type = $type['ofType'];
      }
      $fields[$field['name']] = $type['name'];
    }

    return $fields;
  }
}
