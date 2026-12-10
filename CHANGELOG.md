# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

Modernization release: WPGraphQL 2.x, current Carbon Fields 3.x and PHP 8.1–8.4.

### Added

- Compatibility with **WPGraphQL 2.x**, tested against 2.30. WPGraphQL 1.x keeps working (tested against 1.32).
- Support for the Carbon Fields **`map` field** as a new `Crb_Map` type with `value`, `lat`, `lng`, `zoom` and `address` ([#15](https://github.com/matepaiva/wp-graphql-crb/issues/15)).
- A `_type` field on complex-field object types, which returns the group name, so clients can tell apart entries of complex fields with several groups.
- `image` fields with `->set_value_type('url')` now resolve as `String` (the URL). They used to resolve to a `MediaItem` that was always `null`.
- A reproducible test environment (`@wordpress/env` + Docker) and an end-to-end smoke test covering post meta, term meta, user meta, comment meta, theme options, complex, nested complex, association, select/multiselect/set, map, image and media gallery fields.
- A GitHub Actions CI workflow: PHP lint on PHP 7.4–8.4, plus the smoke test against WPGraphQL 2.x (PHP 8.1, 8.3, 8.4) and WPGraphQL 1.x (PHP 8.1).
- `LICENSE` (MIT) and this changelog.

### Changed

- **`wp-graphql/wp-graphql` is no longer a Composer requirement** and is listed under `suggest` instead. Install WPGraphQL as a regular WordPress plugin (wordpress.org, or `wpackagist-plugin/wp-graphql`). The Packagist package stops at 2.6.0, and Composer blocks every 2.x release on it because of security advisories. Requiring it also put a second copy of WPGraphQL in `vendor/` next to the active plugin.
- Related nodes (media items, associations) now resolve through WPGraphQL DataLoaders (`$context->get_loader()`) instead of the `DataSource::resolve_*` helpers. Those helpers are deprecated, trigger `_doing_it_wrong` notices on WPGraphQL 2.x and will be removed in 3.0.
- Resolvers read the object ID from the model's `databaseId`, so they no longer depend on specific `WPGraphQL\Model\*` classes.
- Association fields skip post types and taxonomies that are not exposed to GraphQL (`show_in_graphql`) instead of registering an invalid union. User and comment associations now use the canonical `User`/`Comment` type names.
- `html` and `separator` fields inside complex fields are no longer exposed. Top-level fields of those types were already skipped.
- The plugin header now reports the MIT license (it said GPL2, which contradicted `composer.json`) plus the minimum WordPress and PHP versions.
- `composer.lock` is no longer committed, because this package is a library.

### Fixed

- PHP 8.2+ "creation of dynamic property" deprecations in `Container` and `Field`. Ported from the [workmedia/wp-graphql-crb](https://github.com/workmedia/wp-graphql-crb) fork by Leonardo Martelotte (MIT).
- `Field` serialization. The fork's `__sleep`/`__wakeup` approach (credit: Leonardo Martelotte) is replaced by `__serialize`/`__unserialize`, which keeps the nested complex type prefix and still accepts payloads from older versions.
- PHP 8.4 deprecations for implicitly nullable parameters in `MetaResolver`.
- Fatal errors (`array_map(): Argument #2 must be of type array, null given`) when a complex, association, media gallery, multiselect or set field had no saved value.
- Empty `image` fields no longer call the post loader with ID `0`. Empty number fields resolve to `null` instead of `0`.
- `MetaResolver::getNull()` returned a closure instead of `null`.
- Containers of an unsupported type no longer fail with an `ArgumentCountError` at resolve time.
- Removed the broken relative `require '../vendor/autoload.php'` from `Container.php`. The plugin bootstrap now loads `vendor/autoload.php` from its own directory when it exists.

## [0.0.7] - 2024-02-16

- Fix mixing different field types in complex fields with several groups ([#21](https://github.com/matepaiva/wp-graphql-crb/pull/21)).

## [0.0.6] and earlier

- See the [git history](https://github.com/matepaiva/wp-graphql-crb/commits/master): `mediaItem` type for images, WordPress plugin bootstrap, complex fields in theme options, rich text HTML filter, `comment_meta` support and theme options.

[Unreleased]: https://github.com/matepaiva/wp-graphql-crb/compare/0.0.7...HEAD
[0.0.7]: https://github.com/matepaiva/wp-graphql-crb/compare/0.0.6...0.0.7
[0.0.6]: https://github.com/matepaiva/wp-graphql-crb/releases/tag/0.0.6
