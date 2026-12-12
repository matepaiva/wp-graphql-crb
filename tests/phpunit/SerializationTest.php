<?php

namespace WpGraphQLCrb\Tests;

use Carbon_Fields\Field\Field as CrbField;
use WpGraphQLCrb\Field;

class SerializationTest extends TestCase
{
  private function recursiveType(Field $field): string
  {
    $property = new \ReflectionProperty(Field::class, 'recursiveType');
    $property->setAccessible(true);

    return $property->getValue($field);
  }

  public function test_field_round_trips_through_serialize()
  {
    $field = Field::create(CrbField::make('text', 'crb_serialized'), 'Complex_crb_sections');

    $copy = unserialize(serialize($field));

    $this->assertInstanceOf(Field::class, $copy);
    $this->assertSame('crb_serialized', $copy->getBaseName());
    $this->assertSame('Complex_crb_sections', $this->recursiveType($copy));
  }

  public function test_payload_without_recursive_type_unserializes_with_empty_prefix()
  {
    // A payload produced by a version without the `recursiveType` property.
    $payload = sprintf(
      'O:%d:"%s":1:{s:5:"field";%s}',
      strlen(Field::class),
      Field::class,
      serialize(CrbField::make('text', 'crb_legacy'))
    );

    $copy = unserialize($payload);

    $this->assertSame('crb_legacy', $copy->getBaseName());
    $this->assertSame('', $this->recursiveType($copy));
  }
}
