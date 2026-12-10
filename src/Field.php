<?php

namespace WpGraphQLCrb;

use Carbon_Fields\Field\Field as CrbField;
use WPGraphQL\Model\Comment;
use WPGraphQL\Model\Post;
use WPGraphQL\Model\Term;
use WPGraphQL\Model\User;

class Field
{
  /**
   * @var CrbField
   */
  private $field;

  /**
   * Prefix used to build the GraphQL type name of nested complex fields.
   *
   * @var string
   */
  private $recursiveType;

  private static $blacklisted_fields = ['html', 'separator'];

  public function __construct(CrbField $field, string $recursiveType = '')
  {
    $this->field = $field;
    $this->recursiveType = $recursiveType;
  }

  /**
   * Serialization support (PHP 7.4+ API, supersedes __sleep/__wakeup).
   *
   * Payloads produced by older versions, which had no declared
   * `recursiveType` property, unserialize with an empty prefix.
   */
  public function __serialize(): array
  {
    return [
      'field' => $this->field,
      'recursiveType' => $this->recursiveType,
    ];
  }

  public function __unserialize(array $data): void
  {
    $this->field = $data['field'] ?? null;
    $this->recursiveType = (string) ($data['recursiveType'] ?? '');
  }

  static public function create(CrbField $field, string $recursiveType = '')
  {
    return new self($field, $recursiveType);
  }

  public function getDescription()
  {
    return $this->field->get_help_text() ?? '';
  }

  public function isCompatible()
  {
    return !\in_array($this->getCrbType(), Field::$blacklisted_fields, true);
  }

  public function getType()
  {
    switch ($this->getCrbType()) {

      case 'text':
        $type = $this->getTextType();
        break;

      case 'radio':
      case 'select':
        $type = 'Crb_Select';
        break;

      case 'image':
        // `->set_value_type('url')` stores the URL instead of the attachment ID.
        $type = $this->getValueType() === 'url' ? 'String' : 'mediaItem';
        break;

      case 'multiselect':
        $type = ['list_of' => 'Crb_Select'];
        break;

      case 'set':
        $type = ['list_of' => 'Crb_Set'];
        break;

      case 'media_gallery':
        $type = ['list_of' => 'mediaItem'];
        break;

      case 'association':
        $type = ['list_of' => $this->getTypeFromAssociation()];
        break;

      case 'complex':
        $type = ['list_of' => $this->getTypeFromComplex()];
        break;

      case 'checkbox':
        $type = 'Boolean';
        break;

      case 'map':
        $type = 'Crb_Map';
        break;

      default:
        $type = 'String';
    }

    return apply_filters('wp_graphql_crb_type', $type, $this->getCrbType());
  }

  public function getBaseName()
  {
    return $this->field->get_base_name();
  }

  public function getOptions()
  {
    return $this->field->get_options();
  }

  public function getResolver()
  {
    return [MetaResolver::class, $this->getResolverName()];
  }

  public function getFields()
  {
    return $this->field->get_fields();
  }

  /**
   * The Carbon Fields `value_type` of file/image fields ('id' or 'url'), null for other fields.
   */
  public function getValueType()
  {
    return property_exists($this->field, 'value_type') ? $this->field->value_type : null;
  }

  private function getTextType()
  {
    $attributes = $this->field->get_attributes();

    $html_type = $attributes['type'] ?? 'text';

    switch ($html_type) {
      case 'number':
        return 'Float';

      default:
        return 'String';
    }
  }

  public function getCrbType()
  {
    return $this->field->get_type();
  }

  public function getResolverName()
  {
    if ($this->getCrbType() === 'association') {
      return 'getAssociation';
    }

    if ($this->getCrbType() === 'complex') {
      return 'getComplex';
    }

    $type = $this->getType();

    if (is_array($type)) {
      $type = json_encode($type);
    }

    // GraphQL type names are case-insensitive in WPGraphQL's type registry.
    switch (strtolower($type)) {
      case 'string':
      case 'boolean':
        $resolver_name = 'getScalar';
        break;

      case 'float':
        $resolver_name = 'getFloat';
        break;

      case 'mediaitem':
        $resolver_name = 'getMediaItem';
        break;

      case '{"list_of":"mediaitem"}':
        $resolver_name = 'getMediaGallery';
        break;

      case '{"list_of":"crb_set"}':
        $resolver_name = 'getSet';
        break;

      case 'crb_select':
        $resolver_name = 'getSelect';
        break;

      case '{"list_of":"crb_select"}':
        $resolver_name = 'getMultiSelect';
        break;

      case 'crb_map':
        $resolver_name = 'getMap';
        break;

      default:
        $resolver_name = 'getNull';
    }

    return apply_filters('wp_graphql_crb_resolver_name', $resolver_name, $type);
  }

  private function getTypeFromAssociation()
  {
    $types = $this->field->get_types();

    // Post types / taxonomies that are not exposed to GraphQL have no type name.
    $type_names = array_values(array_unique(array_filter(
      array_map([$this, 'getGraphQLTypeFromAssociationType'], $types)
    )));

    if (count($type_names) === 1) {
      return $type_names[0];
    }

    $union_name = 'Union_' . $this->field->get_base_name();

    register_graphql_union_type($union_name, [
      'typeNames' => $type_names,
      'resolveType' => function ($object) {
        if ($object instanceof Post) {
          $post_type_object = \get_post_type_object($object->post_type);

          return isset($post_type_object->graphql_single_name) ? ucfirst($post_type_object->graphql_single_name) : null;
        }

        if ($object instanceof Term) {
          $taxonomy = \get_taxonomy($object->taxonomyName);

          return isset($taxonomy->graphql_single_name) ? ucfirst($taxonomy->graphql_single_name) : null;
        }

        if ($object instanceof Comment) {
          return 'Comment';
        }

        if ($object instanceof User) {
          return 'User';
        }

        return null;
      }
    ]);

    return $union_name;
  }

  private function getTypeFromComplex()
  {
    $complex_prefix = $this->recursiveType ? $this->recursiveType : 'Complex';
    $type = $complex_prefix . '_' . $this->getBaseName();

    $fields = array_reduce($this->field->get_fields(), function ($fields, $f) use ($type) {
      $field = Field::create($f, $type);

      if (!$field->isCompatible()) {
        return $fields;
      }

      $fields[$field->getBaseName()] = [
        'type' => $field->getType(),
        'description' => $field->getDescription()
      ];

      return $fields;
    }, []);

    $fields['_type'] = [
      'type' => 'String',
      'description' => \__('The name of the complex field group this entry belongs to', 'wp-graphql-crb'),
    ];

    register_graphql_object_type($type, [
      'description' => $this->getDescription(),
      'fields' => $fields,
    ]);

    return $type;
  }

  private function getGraphQLTypeFromAssociationType($type)
  {
    switch ($type['type']) {
      case 'post':
        $post_type_object = \get_post_type_object($type['post_type']);
        return isset($post_type_object->graphql_single_name) ? ucfirst($post_type_object->graphql_single_name) : null;

      case 'term':
        $taxonomy = \get_taxonomy($type['taxonomy']);
        return isset($taxonomy->graphql_single_name) ? ucfirst($taxonomy->graphql_single_name) : null;

      case 'user':
        return 'User';

      case 'comment':
        return 'Comment';

      default:
        return $type['type'];
    }
  }
}
