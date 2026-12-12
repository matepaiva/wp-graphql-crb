<?php

namespace WpGraphQLCrb\Tests;

/**
 * Carbon Fields types without a dedicated GraphQL type: they resolve to the
 * raw value Carbon Fields stores, as a String.
 */
class FieldTypesTest extends TestCase
{
  /**
   * @dataProvider stringFieldProvider
   */
  public function test_scalar_field_resolves_stored_value_as_string(string $crb_name, string $graphql_name, $stored, string $expected)
  {
    $post_id = $this->createPost([], [$crb_name => $stored]);

    $this->assertSame('String', $this->typeFields('Post')[$graphql_name]);

    $data = $this->query("query (\$id: ID!) { post(id: \$id, idType: DATABASE_ID) { $graphql_name } }", ['id' => $post_id]);
    $this->assertSame($expected, $data['post'][$graphql_name]);
  }

  public function stringFieldProvider(): array
  {
    return [
      'textarea' => ['crb_textarea', 'crbTextarea', "Line 1\nLine 2", "Line 1\nLine 2"],
      'date' => ['crb_date', 'crbDate', '2026-12-10', '2026-12-10'],
      'date_time' => ['crb_date_time', 'crbDateTime', '2026-12-10 10:30:00', '2026-12-10 10:30:00'],
      'time' => ['crb_time', 'crbTime', '10:30:00', '10:30:00'],
      'color' => ['crb_color', 'crbColor', '#FF6600', '#FF6600'],
      'file (attachment ID)' => ['crb_file', 'crbFile', 123, '123'],
      'file (URL value type)' => ['crb_file_url', 'crbFileUrl', 'https://example.test/doc.pdf', 'https://example.test/doc.pdf'],
      'oembed' => ['crb_oembed', 'crbOembed', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
      'radio_image' => ['crb_radio_image', 'crbRadioImage', 'two', 'two'],
      'hidden' => ['crb_hidden', 'crbHidden', 'hidden value', 'hidden value'],
      'sidebar' => ['crb_sidebar', 'crbSidebar', 'sidebar-1', 'sidebar-1'],
    ];
  }

  public function test_radio_resolves_as_crb_select()
  {
    $post_id = $this->createPost([], ['crb_radio' => 'right']);

    $data = $this->query('query ($id: ID!) { post(id: $id, idType: DATABASE_ID) { crbRadio { value label } } }', ['id' => $post_id]);

    $this->assertSame(['value' => 'right', 'label' => 'Right'], $data['post']['crbRadio']);
  }

  public function test_header_and_footer_scripts_theme_options_resolve_as_string()
  {
    $this->setThemeOption('crb_header_scripts', '<script>window.head = 1;</script>');
    $this->setThemeOption('crb_footer_scripts', '<script>window.foot = 1;</script>');

    $data = $this->query('{ crbThemeOptions { crbHeaderScripts crbFooterScripts } }');

    $this->assertSame('<script>window.head = 1;</script>', $data['crbThemeOptions']['crbHeaderScripts']);
    $this->assertSame('<script>window.foot = 1;</script>', $data['crbThemeOptions']['crbFooterScripts']);
  }
}
