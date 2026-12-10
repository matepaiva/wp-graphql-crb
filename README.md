# WPGraphQL for Carbon Fields (`wp-graphql-crb`)

[![CI](https://github.com/matepaiva/wp-graphql-crb/actions/workflows/ci.yml/badge.svg)](https://github.com/matepaiva/wp-graphql-crb/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/matepaiva/wp-graphql-crb.svg)](https://packagist.org/packages/matepaiva/wp-graphql-crb)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Expose your [Carbon Fields](https://carbonfields.net/) containers to [WPGraphQL](https://www.wpgraphql.com/), so headless front ends (Next.js, Astro, Gatsby, …) can query them.

Wrap a container with `WpGraphQLCrb\Container::register()` and every field in it shows up on the matching GraphQL type:

| Carbon Fields container | GraphQL type(s) the fields are added to                     |
| ----------------------- | ----------------------------------------------------------- |
| `post_meta`             | The post type's GraphQL type (`Post`, `Page`, custom types) |
| `term_meta`             | The taxonomy's GraphQL type (`Category`, `Tag`, …)          |
| `user_meta`             | `User`                                                      |
| `comment_meta`          | `Comment`                                                   |
| `theme_options`         | `Crb_ThemeOptions`, under the new root field `crbThemeOptions` |

## Requirements and compatibility

| wp-graphql-crb          | WPGraphQL                                    | Carbon Fields      | PHP                           | WordPress |
| ----------------------- | -------------------------------------------- | ------------------ | ----------------------------- | --------- |
| `master` (next release) | **2.x** (tested 2.30), 1.x (tested 1.32)     | 3.2+ (tested 3.6)  | 7.4 – 8.4 (tests on 8.1, 8.3, 8.4) | 6.0+      |
| 0.0.x                   | 1.x only                                     | 3.2+               | 7.4 – 8.0                     | 5.x       |

Post types and taxonomies must be exposed to WPGraphQL (`show_in_graphql`) for their fields to show up.

## Installation

### With Composer (recommended)

```bash
composer require matepaiva/wp-graphql-crb
```

This also installs Carbon Fields. Install **WPGraphQL as a regular WordPress plugin**, from the plugin directory or with `composer require wpackagist-plugin/wp-graphql` in a Bedrock-style project.

> Versions up to 0.0.7 required `wp-graphql/wp-graphql` through Composer. That package stops at 2.6.0 on Packagist, and Composer blocks every 2.x release on it because of security advisories, so it is now only a `suggest`.

Make sure Composer's autoloader is loaded and Carbon Fields is booted:

```php
add_action('after_setup_theme', function () {
  require_once __DIR__ . '/vendor/autoload.php';
  \Carbon_Fields\Carbon_Fields::boot();
});
```

### As a WordPress plugin

Clone or download this repository into `wp-content/plugins/wp-graphql-crb`, run `composer install --no-dev` inside it (it bundles Carbon Fields), then activate **WPGraphQL** and **WPGraphQL for Carbon Fields**. You still need to call `\Carbon_Fields\Carbon_Fields::boot()` from your theme or a plugin.

## Usage

Wrap every container you want to expose with `WpGraphQLCrb\Container::register()`:

```php
use Carbon_Fields\Container\Container;
use Carbon_Fields\Field\Field;
use WpGraphQLCrb\Container as GraphQLContainer;

add_action('carbon_fields_register_fields', function () {
  GraphQLContainer::register(
    Container::make('post_meta', __('Event details'))
      ->where('post_type', '=', 'post')
      ->add_fields([
        Field::make('text', 'crb_subtitle'),
        Field::make('text', 'crb_price')->set_attribute('type', 'number'),
        Field::make('select', 'crb_status')->set_options(['draft' => 'Draft', 'live' => 'Live']),
        Field::make('image', 'crb_cover'),
        Field::make('map', 'crb_location'),
        Field::make('association', 'crb_related')->set_types([
          ['type' => 'post', 'post_type' => 'post'],
          ['type' => 'post', 'post_type' => 'page'],
        ]),
        Field::make('complex', 'crb_sections')
          ->add_fields('hero', [
            Field::make('text', 'title'),
            Field::make('image', 'background'),
          ])
          ->add_fields('quote', [
            Field::make('textarea', 'text'),
            Field::make('text', 'author'),
          ]),
      ])
  );

  GraphQLContainer::register(
    Container::make('theme_options', __('Site settings'))
      ->add_fields([
        Field::make('text', 'crb_footer_text'),
        Field::make('complex', 'crb_social_links')->add_fields([
          Field::make('text', 'network'),
          Field::make('text', 'url'),
        ]),
      ])
  );
});
```

```graphql
query Post($id: ID!) {
  post(id: $id, idType: DATABASE_ID) {
    title
    crbSubtitle
    crbPrice # Float
    crbStatus { value label }
    crbCover { sourceUrl altText }
    crbLocation { lat lng zoom address }
    crbRelated {
      __typename
      ... on Post { title }
      ... on Page { title }
    }
    crbSections {
      _type # "hero" | "quote"
      title
      background { sourceUrl }
      text
      author
    }
  }
  crbThemeOptions {
    crbFooterText
    crbSocialLinks { network url }
  }
}
```

> **Field names:** WPGraphQL converts the names of fields registered on existing types to camelCase (`crb_subtitle` becomes `crbSubtitle`, and the theme options root becomes `crbThemeOptions`). Sub-fields of the object types this plugin creates (complex entries, `Crb_Map`, `Crb_Select`, …) keep their Carbon Fields names (`background`, `_type`).

### Field type mapping

| Carbon Fields field                                               | GraphQL type                                                                    |
| ----------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| `text`, `textarea`, `color`, `date`, `time`, `oembed`, `file`, …  | `String`                                                                        |
| `text` with `->set_attribute('type', 'number')`                   | `Float`                                                                         |
| `rich_text`                                                       | `String` (HTML, filtered through `the_content`)                                 |
| `checkbox`                                                        | `Boolean`                                                                       |
| `select`, `radio`                                                 | `Crb_Select { id value label }`                                                 |
| `multiselect`                                                     | `[Crb_Select]`                                                                  |
| `set`                                                             | `[Crb_Set { id value label }]` (every option; `value` says if it is selected)   |
| `map`                                                             | `Crb_Map { value lat lng zoom address }`                                        |
| `image`                                                           | `MediaItem`                                                                     |
| `image` with `->set_value_type('url')`                            | `String`                                                                        |
| `media_gallery`                                                   | `[MediaItem]`                                                                   |
| `association`                                                     | `[Post]`, `[Page]`, `[Category]`, `[User]`, …, or a `Union_<field>` union for several types |
| `complex`                                                         | `[Complex_<field>]`, nested complex fields included, plus `_type` (the group name) |
| `html`, `separator`                                               | not exposed                                                                     |

Two filters change the mapping:

```php
// Change the GraphQL type of a Carbon Fields field type.
add_filter('wp_graphql_crb_type', function ($graphql_type, $crb_type) {
  return $graphql_type;
}, 10, 2);

// Pick another WpGraphQLCrb\MetaResolver method for a GraphQL type.
add_filter('wp_graphql_crb_resolver_name', function ($resolver_name, $graphql_type) {
  return $resolver_name;
}, 10, 2);
```

### Theme options

Theme options do not belong to any WordPress object, so they get their own root field: every `theme_options` field becomes a direct child of the `crbThemeOptions` root field (type `Crb_ThemeOptions`). All theme options containers share one namespace, so avoid name collisions.

### Conditional logic and complex fields with several groups

Carbon Fields' `set_conditional_logic()` only controls the admin UI, so it is not part of the GraphQL schema (it is not exposed in the REST API either). To model "one of several shapes", use a `complex` field with several groups (`->add_fields('link', [...])->add_fields('newsletter', [...])`). Each entry exposes `_type`, which tells clients which group it belongs to.

## Development

You need Docker, Node.js 20+ and Composer (or the `composer` Docker image).

```bash
composer update           # installs Carbon Fields into vendor/
npm install
npm run env:start         # WordPress + WPGraphQL 2.x on http://localhost:8890 (admin / password)
npm test                  # seeds fixtures and runs the GraphQL smoke test
```

The fixtures are in [`tests/mu-plugins/wp-graphql-crb-fixtures.php`](tests/mu-plugins/wp-graphql-crb-fixtures.php), loaded as a mu-plugin, and the assertions are in [`tests/smoke-test.php`](tests/smoke-test.php). To test against another WPGraphQL or PHP version, create a `.wp-env.override.json` (git-ignored):

```json
{
  "phpVersion": "8.1",
  "plugins": ["https://downloads.wordpress.org/plugin/wp-graphql.1.32.1.zip", "."]
}
```

CI runs PHP lint on 7.4–8.4 and the smoke test against WPGraphQL 2.x and 1.x. See [`.github/workflows/ci.yml`](.github/workflows/ci.yml).

## Contributing

Issues and pull requests are welcome. See [CHANGELOG.md](CHANGELOG.md) for the release history.

## License

[MIT](LICENSE) © Matheus Paiva and contributors.
