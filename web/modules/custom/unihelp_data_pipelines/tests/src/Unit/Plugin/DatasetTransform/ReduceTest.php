<?php

namespace Drupal\Tests\unihelp_data_pipelines\Unit\Plugin\DatasetTransform;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;
use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\Reduce;

/**
 * @file
 * Unit tests for the Reduce dataset transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * Reduce plugin, which is responsible for transforming a field
 * containing an array into a scalar by extracting a configured key.
 *
 * Covered scenarios:
 * - Extracts the configured key (e.g. 'title') from an array field.
 * - Leaves values unchanged when:
 *   - No field is configured.
 *   - The field value is not an array.
 *   - The configured key is missing in the array.
 * - Ensures default configuration is defined correctly.
 *
 * Purpose:
 * These tests guard against regressions in data transformation logic.
 * Since the plugin can overwrite complex arrays with a single scalar value,
 * any unnoticed change could corrupt dataset records. The tests document and
 * enforce the expected non-destructive, conservative behavior.
 */


/**
 * Tests for the Reduce transform plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\Reduce
 */
class ReduceTest extends UnitTestCase {

  /**
   * The Reduce plugin instance.
   */
  protected Reduce $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Create plugin instance with configuration.
    $configuration = ['field' => 'title'];
    $plugin_id = 'reduce';
    $plugin_definition = ['fields' => TRUE];

    // Mock the logger.
    $logger = $this->createMock(LoggerChannelInterface::class);

    $this->plugin = new Reduce($configuration, $plugin_id, $plugin_definition, $logger);
  }

  /**
   * Tests successful array value extraction.
   *
   * @covers ::transformField
   */
  public function testArrayValueExtraction(): void {
    // Given: DatasetData record with field containing array.
    $record = new DatasetData([
      'content' => [
        'title' => 'Test Article',
        'body' => 'This is the article content.',
        'author' => 'Test Author',
      ],
    ]);

    // Verify initial state.
    $initial_content = $record->offsetGet('content');
    $this->assertIsArray($initial_content);
    $this->assertEquals('Test Article', $initial_content['title']);

    // When: Reduce plugin configured
    // with field='title' processes the record.
    $result = $this->plugin->transformField('content', $record);

    // Then: Field value becomes 'Test Article' instead of the full array.
    $content_value = $result->offsetGet('content');
    $this->assertIsString($content_value);
    $this->assertEquals('Test Article', $content_value);
  }

  /**
   * Tests handling of missing field configuration.
   *
   * @covers ::transformField
   */
  public function testMissingFieldConfiguration(): void {
    // Given: Plugin with no field configuration.
    $logger = $this->createMock(LoggerChannelInterface::class);
    $plugin = new Reduce([], 'reduce', ['fields' => TRUE], $logger);

    $record = new DatasetData([
      'content' => ['title' => 'Test', 'body' => 'Content'],
    ]);

    // When: Plugin processes the record.
    $result = $plugin->transformField('content', $record);

    // Then: Record is returned unchanged.
    $this->assertEquals(['title' => 'Test', 'body' => 'Content'], $result->offsetGet('content'));
  }

  /**
   * Tests handling of non-array field values.
   *
   * @covers ::transformField
   */
  public function testNonArrayValue(): void {
    $record = new DatasetData([
      'content' => 'This is just a string, not an array',
    ]);

    // When: Plugin processes non-array value.
    $result = $this->plugin->transformField('content', $record);

    // Then: Value remains unchanged.
    $this->assertEquals('This is just a string, not an array', $result->offsetGet('content'));
  }

  /**
   * Tests handling of array without the specified field.
   *
   * @covers ::transformField
   */
  public function testArrayWithoutSpecifiedField(): void {
    $record = new DatasetData([
      'content' => [
        'body' => 'Content here',
        'author' => 'Someone',
        // No 'title' field.
      ],
    ]);

    // When: Plugin looks for 'title' field that doesn't exist.
    $result = $this->plugin->transformField('content', $record);

    // Then: Original array is preserved.
    $expected = [
      'body' => 'Content here',
      'author' => 'Someone',
    ];
    $this->assertEquals($expected, $result->offsetGet('content'));
  }

  /**
   * Tests default configuration.
   *
   * @covers ::defaultConfiguration
   */
  public function testDefaultConfiguration(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $plugin = new Reduce([], 'reduce', ['fields' => TRUE], $logger);
    $config = $plugin->defaultConfiguration();

    $this->assertArrayHasKey('field', $config);
    $this->assertEquals('', $config['field']);
  }

  /**
   * Tests that the plugin modifies the record in place.
   *
   * @covers ::transformField
   */
  public function testRecordModificationInPlace(): void {
    // Given: Original record with array content.
    $originalRecord = new DatasetData([
      'content' => [
        'title' => 'Original Title',
        'body' => 'Original Body',
      ],
    ]);

    // Store original content for comparison.
    $originalContent = $originalRecord->offsetGet('content');

    // When: Plugin processes the record.
    $result = $this->plugin->transformField('content', $originalRecord);

    // Then: Original record should be modified (plugin works in place).
    $this->assertNotEquals($originalContent, $originalRecord->offsetGet('content'));
    $this->assertEquals('Original Title', $originalRecord->offsetGet('content'));

    // And: Result should be the same as the modified original.
    $this->assertEquals($originalRecord->offsetGet('content'), $result->offsetGet('content'));
    $this->assertEquals('Original Title', $result->offsetGet('content'));
  }

  /**
   * Tests handling of empty arrays.
   *
   * @covers ::transformField
   */
  public function testEmptyArray(): void {
    $record = new DatasetData([
      'content' => [],
    ]);

    $result = $this->plugin->transformField('content', $record);

    // Empty array should remain unchanged since 'title' key doesn't exist.
    $this->assertEquals([], $result->offsetGet('content'));
  }

  /**
   * Tests handling of arrays with null values.
   *
   * @covers ::transformField
   */
  public function testArrayWithNullValues(): void {
    $record = new DatasetData([
      'content' => [
        'title' => NULL,
        'body' => 'Some content',
      ],
    ]);

    $result = $this->plugin->transformField('content', $record);

    // Should extract null value.
    $this->assertNull($result->offsetGet('content'));
  }

  /**
   * Tests handling of arrays with empty string values.
   *
   * @covers ::transformField
   */
  public function testArrayWithEmptyStringValues(): void {
    $record = new DatasetData([
      'content' => [
        'title' => '',
        'body' => 'Some content',
      ],
    ]);

    $result = $this->plugin->transformField('content', $record);

    // Should extract empty string.
    $this->assertEquals('', $result->offsetGet('content'));
  }

  /**
   * Tests handling of numeric arrays (lists).
   *
   * @covers ::transformField
   */
  public function testNumericArray(): void {
    $record = new DatasetData([
      'content' => ['a', 'b', 'c'],
    ]);

    $result = $this->plugin->transformField('content', $record);

    // Numeric array should remain unchanged since 'title' key doesn't exist.
    $this->assertEquals(['a', 'b', 'c'], $result->offsetGet('content'));
  }

  /**
   * Tests handling of nested array extraction.
   *
   * @covers ::transformField
   */
  public function testNestedArrayExtraction(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);

    // Test with nested array key.
    $record = new DatasetData([
      'content' => [
        'title' => 'Test Title',
        'body' => 'Test Body',
        'nested' => ['sub' => 'value'],
      ],
    ]);
    $plugin = new Reduce(['field' => 'nested'], 'reduce', ['fields' => TRUE], $logger);
    $result = $plugin->transformField('content', $record);
    $this->assertEquals(['sub' => 'value'], $result->offsetGet('content'));
  }

  /**
   * Tests behavior when field points to non-scalar value.
   *
   * @covers ::transformField
   */
  public function testNonScalarValueExtraction(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);

    // Test extracting nested array.
    $record1 = new DatasetData([
      'content' => [
        'title' => 'Test Title',
        'nested' => ['sub' => 'value', 'another' => 'data'],
        'list' => [1, 2, 3],
      ],
    ]);
    $plugin = new Reduce(['field' => 'nested'], 'reduce', ['fields' => TRUE], $logger);

    $result = $plugin->transformField('content', $record1);
    $this->assertEquals(['sub' => 'value', 'another' => 'data'], $result->offsetGet('content'));

    // Test extracting list.
    $record2 = new DatasetData([
      'content' => [
        'title' => 'Test Title',
        'nested' => ['sub' => 'value', 'another' => 'data'],
        'list' => [1, 2, 3],
      ],
    ]);
    $plugin2 = new Reduce(['field' => 'list'], 'reduce', ['fields' => TRUE], $logger);
    $result2 = $plugin2->transformField('content', $record2);
    $this->assertEquals([1, 2, 3], $result2->offsetGet('content'));
  }

  /**
   * Tests config validation with non-empty but non-existent field.
   *
   * @covers ::transformField
   */
  public function testNonEmptyConfigWithNonExistentField(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $plugin = new Reduce(['field' => 'nonexistent'], 'reduce', ['fields' => TRUE], $logger);

    $record = new DatasetData([
      'content' => [
        'title' => 'Test Title',
        'body' => 'Test Body',
      ],
    ]);

    $result = $plugin->transformField('content', $record);

    // Should remain unchanged since 'nonexistent' key doesn't exist.
    $this->assertEquals(['title' => 'Test Title', 'body' => 'Test Body'], $result->offsetGet('content'));
  }

  /**
   * Tests behavior with mixed data types in array.
   *
   * @covers ::transformField
   */
  public function testMixedDataTypesInArray(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);

    // Test extracting string.
    $record1 = new DatasetData([
      'content' => [
        'title' => 'String value',
        'number' => 42,
        'boolean' => TRUE,
        'null_value' => NULL,
        'array' => ['nested' => 'data'],
      ],
    ]);
    $plugin = new Reduce(['field' => 'title'], 'reduce', ['fields' => TRUE], $logger);
    $result = $plugin->transformField('content', $record1);
    $this->assertEquals('String value', $result->offsetGet('content'));

    // Test extracting number.
    $record2 = new DatasetData([
      'content' => [
        'title' => 'String value',
        'number' => 42,
        'boolean' => TRUE,
        'null_value' => NULL,
        'array' => ['nested' => 'data'],
      ],
    ]);
    $plugin2 = new Reduce(['field' => 'number'], 'reduce', ['fields' => TRUE], $logger);
    $result2 = $plugin2->transformField('content', $record2);
    $this->assertEquals(42, $result2->offsetGet('content'));

    // Test extracting boolean.
    $record3 = new DatasetData([
      'content' => [
        'title' => 'String value',
        'number' => 42,
        'boolean' => TRUE,
        'null_value' => NULL,
        'array' => ['nested' => 'data'],
      ],
    ]);
    $plugin3 = new Reduce(['field' => 'boolean'], 'reduce', ['fields' => TRUE], $logger);
    $result3 = $plugin3->transformField('content', $record3);
    $this->assertTrue($result3->offsetGet('content'));

    // Test extracting null.
    $record4 = new DatasetData([
      'content' => [
        'title' => 'String value',
        'number' => 42,
        'boolean' => TRUE,
        'null_value' => NULL,
        'array' => ['nested' => 'data'],
      ],
    ]);
    $plugin4 = new Reduce(['field' => 'null_value'], 'reduce', ['fields' => TRUE], $logger);
    $result4 = $plugin4->transformField('content', $record4);
    $this->assertNull($result4->offsetGet('content'));
  }

  /**
   * Test behaviour with nested array.
   *
   * @covers ::transformField
   */
  public function testDeeplyNestedArrayExtraction(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);

    // Test with deeply nested array key.
    $record = new DatasetData([
      'content' => [
        'level1' => [
          'level2' => [
            'level3' => [
              'title' => 'Deep Title',
              'body' => 'Deep Body',
            ],
          ],
        ],
      ],
    ]);
    $plugin = new Reduce(['field' => 'level1.level2.level3.title'], 'reduce', ['fields' => TRUE], $logger);
    $result = $plugin->transformField('content', $record);
    $this->assertEquals('Deep Title', $result->offsetGet('content'));
  }

}
