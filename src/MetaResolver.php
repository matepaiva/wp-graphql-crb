<?php

namespace WpGraphQLCrb;

use GraphQL\Type\Definition\ResolveInfo;
use WPGraphQL\AppContext;

class MetaResolver
{
  public static function getScalar($value, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    switch ($field->getCrbType()) {
      case 'rich_text':
        return apply_filters('the_content', $value);

      default:
        return $value;
    }
  }

  public static function getFloat($value, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    if ($value === null || $value === '') {
      return null;
    }

    return floatval($value);
  }

  public static function getComplex($value, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    if (!is_array($value)) {
      return [];
    }

    $fields = $field->getFields();

    return array_map(function ($val) use ($fields, $container, $args, $context, $info) {
      $complex_item = [];

      if (!is_array($val)) {
        return $complex_item;
      }

      if (isset($val['_type'])) {
        $complex_item['_type'] = $val['_type'];
      }

      foreach ($fields as $f) {
        $field = Field::create($f);
        $name = $field->getBaseName();
        if (!array_key_exists($name, $val) || !$field->isCompatible()) {
          continue;
        }
        $inner_value = $val[$name];
        $resolver_name = $field->getResolverName();
        $complex_item[$name] = call_user_func(
          [MetaResolver::class, $resolver_name],
          $inner_value,
          $field,
          $container,
          $args,
          $context,
          $info
        );
      }
      return $complex_item;
    }, $value);
  }

  public static function getMediaItem($value, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    return self::loadDeferred('post', $value, $context);
  }

  public static function getMediaGallery($gallery_ids, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    if (!is_array($gallery_ids)) {
      return [];
    }

    return array_map(function ($id) use ($context) {
      return self::loadDeferred('post', $id, $context);
    }, $gallery_ids);
  }

  public static function getSelect($value, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    $options = $field->getOptions() ?? [];

    return [
      'id' => $value,
      'value' => $value ?? null,
      'label' => is_scalar($value) ? ($options[$value] ?? null) : null,
    ];
  }

  public static function getMultiSelect($value, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    $values = is_array($value) ? $value : [];
    $options = $field->getOptions() ?? [];
    return array_map(function ($value) use ($options) {
      return [
        'id' => $value,
        'value' => $value,
        'label' => $options[$value] ?? $value,
      ];
    }, $values);
  }

  public static function getSet($value, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    $values = is_array($value) ? $value : [];
    $options = $field->getOptions() ?? [];
    $option_keys = array_keys($options);

    return array_map(function ($key) use ($values, $options) {
      return [
        'id' => $key,
        'value' => in_array($key, $values),
        'label' => $options[$key] ?? $key,
      ];
    }, $option_keys);
  }

  /**
   * Carbon Fields map values look like
   * ['value' => 'lat,lng', 'lat' => .., 'lng' => .., 'zoom' => .., 'address' => ..].
   */
  public static function getMap($value, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    if (!is_array($value) || (empty($value['lat']) && empty($value['lng']) && empty($value['address']))) {
      return null;
    }

    $get = function ($key, $cast) use ($value) {
      if (!isset($value[$key]) || $value[$key] === '') {
        return null;
      }
      settype($value[$key], $cast);
      return $value[$key];
    };

    return [
      'value' => $get('value', 'string'),
      'lat' => $get('lat', 'float'),
      'lng' => $get('lng', 'float'),
      'zoom' => $get('zoom', 'int'),
      'address' => $get('address', 'string'),
    ];
  }

  public static function getAssociation($associations, Field $field, Container $container, $args = null, ?AppContext $context = null, ?ResolveInfo $info = null)
  {
    if (!is_array($associations)) {
      return [];
    }

    return array_map(function ($association) use ($context) {
      $type = $association['type'] ?? null;
      $id = $association['id'] ?? null;

      switch ($type) {
        case 'post':
        case 'term':
        case 'user':
        case 'comment':
          return self::loadDeferred($type, $id, $context);

        default:
          return null;
      }
    }, $associations);
  }

  public static function getNull()
  {
    return null;
  }

  /**
   * Resolve a node through WPGraphQL's DataLoaders.
   *
   * Replaces the `DataSource::resolve_*` helpers, which are deprecated since
   * WPGraphQL 0.8.4, trigger `_doing_it_wrong` notices on 2.x and are scheduled
   * for removal in 3.0. `AppContext::get_loader()` works on both 1.x and 2.x.
   */
  private static function loadDeferred(string $loader, $id, ?AppContext $context)
  {
    if (empty($id) || $context === null) {
      return null;
    }

    return $context->get_loader($loader)->load_deferred((int) $id);
  }
}
