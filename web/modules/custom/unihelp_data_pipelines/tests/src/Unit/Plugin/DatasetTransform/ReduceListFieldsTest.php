<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ReduceListFields;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;

/**
 * @file
 * Unit tests for the Reduce List Fields transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * Reduce List Fields plugin, which is responsible for transforming a list
 * of items by reducing specified fields.
 *
 * Covered scenarios:
 * - Transform the list items and reduce the fields to the specified keys.
 * - Leaves values unchanged when:
 *   - No field is configured.
 *   - The field value is not a list of arrays.
 *
 * Purpose:
 * These tests guard against regressions in data transformation logic.
 * Since the plugin can overwrite complex arrays with a reduced set of fields,
 * any unnoticed change could corrupt dataset records. The tests document and
 * enforce the expected non-destructive, conservative behavior.
 */

/**
 * Unit test for the ReduceListFields plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ReduceListFields
 */
class ReduceListFieldsTest extends UnitTestCase {

  /**
   * The ReduceListFields plugin instance.
   *
   * @var \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ReduceListFields
   */
  protected ReduceListFields $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $plugin = $this->getMockBuilder(ReduceListFields::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['defaultConfiguration'])
      ->getMock();

    $plugin->setConfiguration([
      'fields' => ['field1', 'field2.nested'],
    ]);

    $this->plugin = $plugin;
  }

  /**
   * Tests the reduceFields method.
   *
   * @covers ::reduceFields
   */
  public function testReduceFields(): void {
    $listItem = [
      'field1' => 'value1',
      'field2' => [
        'nested' => 'nestedValue',
      ],
      'field3' => 'value3',
    ];

    $fields = ['field1', 'field2.nested'];

    $expected = [
      'field1' => 'value1',
      'field2' => 'nestedValue',
    ];

    $reflection = new \ReflectionClass(ReduceListFields::class);
    $method = $reflection->getMethod('reduceFields');
    $method->setAccessible(TRUE);

    $result = $method->invokeArgs($this->plugin, [$listItem, $fields]);

    $this->assertEquals($expected, $result);
  }

  /**
   * Tests the doTransformField method.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformField(): void {
    $record = new DatasetData([
      'listField' => [
        [
          'field1' => 'value1',
          'field2' => [
            'nested' => 'nestedValue',
          ],
          'field3' => 'value3',
        ],
      ],
    ]);

    $reflection = new \ReflectionClass(ReduceListFields::class);
    $method = $reflection->getMethod('doTransformField');
    $method->setAccessible(TRUE);

    $result = $method->invokeArgs($this->plugin, ['listField', $record]);

    $expected = new DatasetData([
      'listField' => [
        [
          'field1' => 'value1',
          'field2' => 'nestedValue',
        ],
      ],
    ]);

    $this->assertEquals($expected, $result);
  }

  /**
   * Test plugin when no field is configured.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithoutFieldConfiguration(): void {
    $record = new DatasetData([
      'listField' => [
        [
          'field1' => 'value1',
          'field2' => [
            'nested' => 'nestedValue',
          ],
          'field3' => 'value3',
        ],
      ],
    ]);

    $reflection = new \ReflectionClass(ReduceListFields::class);
    $method = $reflection->getMethod('doTransformField');
    $method->setAccessible(TRUE);

    $this->plugin->setConfiguration(['fields' => []]);

    $result = $method->invokeArgs($this->plugin, ['listField', $record]);

    $expected = new DatasetData([
      'listField' => [
        [
          'field1' => 'value1',
          'field2' => [
            'nested' => 'nestedValue',
          ],
          'field3' => 'value3',
        ],
      ],
    ]);

    // Array should remain unchanged.
    $this->assertEquals($expected, $result);
  }

  /**
   * Test plugin when field value is not a list of arrays.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithNonListValue(): void {
    $record = new DatasetData([
      'listField' => [
        'field1' => 'This is not a list of arrays',
      ],
    ]);

    $reflection = new \ReflectionClass(ReduceListFields::class);
    $method = $reflection->getMethod('doTransformField');
    $method->setAccessible(TRUE);

    $result = $method->invokeArgs($this->plugin, ['listField', $record]);

    $expected = new DatasetData([
      'listField' => [
        'field1' => 'This is not a list of arrays',
      ],
    ]);

    // Array should remain unchanged.
    $this->assertEquals($expected, $result);
  }

  /**
   * Test plugin when field contains an array index number as key.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithArrayIndexKey(): void {
    $listItem = [
      'field1' => 'value1',
      'field2' => [
        0 => ['subfield' => 'nestedValue'],
      ],
      'field3' => 'value3',
    ];

    $fields = ['field1', 'field2.0.subfield'];

    $expected = [
      'field1' => 'value1',
      'field2' => 'nestedValue',
    ];

    $reflection = new \ReflectionClass(ReduceListFields::class);
    $method = $reflection->getMethod('reduceFields');
    $method->setAccessible(TRUE);

    $result = $method->invokeArgs($this->plugin, [$listItem, $fields]);

    $this->assertEquals($expected, $result);
  }

  /**
   * Test plugin when field contains an array of items that need to be reduced.
   *
   * @covers ::doTransformField
   * @covers ::reduceArrayFieldItems
   */
  public function testDoTransformFieldWithArrayOfItemsToReduce(): void {
    $record = new DatasetData([
      'listField' => [
        [
          'field1' => 'value1',
          'categories' => [
            [
              'id' => 1,
              'name' => 'Category 1',
              'description' => 'Long description 1',
              'status' => 'active',
            ],
            [
              'id' => 2,
              'name' => 'Category 2',
              'description' => 'Long description 2',
              'status' => 'inactive',
            ],
          ],
          'field3' => 'value3',
        ],
        [
          'field1' => 'value4',
          'categories' => [
            [
              'id' => 3,
              'name' => 'Category 3',
              'description' => 'Long description 3',
              'status' => 'active',
            ],
          ],
          'field3' => 'value6',
        ],
      ],
    ]);

    // Configure plugin to reduce only specific fields from categories array.
    $this->plugin->setConfiguration([
      'fields' => [
        'field1',
        ['categories' => ['id', 'name']],
      ],
    ]);

    $reflection = new \ReflectionClass(ReduceListFields::class);
    $method = $reflection->getMethod('doTransformField');
    $method->setAccessible(TRUE);

    $result = $method->invokeArgs($this->plugin, ['listField', $record]);

    $expected = new DatasetData([
      'listField' => [
        [
          'field1' => 'value1',
          'categories' => [
            [
              'id' => 1,
              'name' => 'Category 1',
            ],
            [
              'id' => 2,
              'name' => 'Category 2',
            ],
          ],
        ],
        [
          'field1' => 'value4',
          'categories' => [
            [
              'id' => 3,
              'name' => 'Category 3',
            ],
          ],
        ],
      ],
    ]);

    $this->assertEquals($expected, $result);
  }

}
