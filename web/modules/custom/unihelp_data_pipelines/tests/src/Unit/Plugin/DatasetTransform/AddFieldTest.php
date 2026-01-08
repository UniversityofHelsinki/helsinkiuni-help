<?php

declare(strict_types=1);

namespace Drupal\Tests\unihelp_data_pipelines\Unit\Plugin\DatasetTransform;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;
use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\AddField;

/**
 * @file
 * Unit tests for the AddField dataset transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * AddField plugin, which adds new fields to dataset records with
 * configurable field names and values.
 *
 * Covered scenarios:
 * - Add a static field with string value.
 * - Add a field with dynamic value using placeholders.
 * - Add a field with non-string values (number, boolean, array).
 * - Handle empty field name configuration.
 * - Handle placeholders for non-existent fields.
 * - Handle complex placeholder patterns.
 *
 * Purpose:
 * These tests ensure the plugin correctly adds fields to records
 * without corrupting existing data and properly handles placeholder
 * replacement for dynamic values.
 *
 * @group unihelp_data_pipelines
 */

/**
 * Tests for the AddField transform plugin.
 *
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\AddField
 */
class AddFieldTest extends UnitTestCase {

  /**
   * Creates a mock logger for testing.
   */
  private function createMockLogger(): LoggerChannelInterface {
    return $this->createMock(LoggerChannelInterface::class);
  }

  /**
   * Creates an AddField plugin instance.
   */
  private function createPlugin(array $configuration = []): AddField {
    return new AddField(
      $configuration,
      'add_field',
      ['records' => TRUE],
      $this->createMockLogger()
    );
  }

  /**
   * Tests adding a static string field.
   *
   * @covers ::transformRecord
   */
  public function testAddStaticStringField(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'status',
      'value' => 'published',
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
    ]);

    $result = $plugin->transformRecord($record);

    // Should preserve existing fields.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);

    // Should add the new field.
    $this->assertEquals('published', $result['status']);
  }

  /**
   * Tests adding a field with dynamic value using placeholders.
   *
   * @covers ::transformRecord
   * @covers ::replaceFieldPatternWithValues
   */
  public function testAddFieldWithPlaceholders(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'full_url',
      'value' => 'https://example.com/{path}',
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'path' => 'articles/test-article',
    ]);

    $result = $plugin->transformRecord($record);

    // Should preserve existing fields.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('articles/test-article', $result['path']);

    // Should add the new field with placeholder replaced.
    $this->assertEquals('https://example.com/articles/test-article', $result['full_url']);
  }

  /**
   * Tests adding a field with multiple placeholders.
   *
   * @covers ::transformRecord
   * @covers ::replaceFieldPatternWithValues
   */
  public function testAddFieldWithMultiplePlaceholders(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'display_name',
      'value' => '{title} - {category}',
    ]);

    $record = new DatasetData([
      'title' => 'Test Article',
      'category' => 'News',
    ]);

    $result = $plugin->transformRecord($record);

    // Should add the new field with all placeholders replaced.
    $this->assertEquals('Test Article - News', $result['display_name']);
  }

  /**
   * Tests adding a field with placeholders for non-existent fields.
   *
   * @covers ::transformRecord
   * @covers ::replaceFieldPatternWithValues
   */
  public function testAddFieldWithMissingPlaceholders(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'description',
      'value' => 'Article by {author} in {category}',
    ]);

    $record = new DatasetData([
      'title' => 'Test Article',
      'category' => 'News',
      // Note: 'author' field is missing.
    ]);

    $result = $plugin->transformRecord($record);

    // Should add the new field with missing placeholders unchanged.
    $this->assertEquals('Article by {author} in News', $result['description']);
  }

  /**
   * Tests adding a field with non-string value (number).
   *
   * @covers ::transformRecord
   */
  public function testAddFieldWithNumericValue(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'weight',
      'value' => 10,
    ]);

    $record = new DatasetData([
      'title' => 'Test Article',
    ]);

    $result = $plugin->transformRecord($record);

    // Should add the numeric field.
    $this->assertEquals(10, $result['weight']);
    $this->assertIsInt($result['weight']);
  }

  /**
   * Tests adding a field with boolean value.
   *
   * @covers ::transformRecord
   */
  public function testAddFieldWithBooleanValue(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'featured',
      'value' => TRUE,
    ]);

    $record = new DatasetData([
      'title' => 'Test Article',
    ]);

    $result = $plugin->transformRecord($record);

    // Should add the boolean field.
    $this->assertTrue($result['featured']);
    $this->assertIsBool($result['featured']);
  }

  /**
   * Tests adding a field with array value.
   *
   * @covers ::transformRecord
   */
  public function testAddFieldWithArrayValue(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'tags',
      'value' => ['tag1', 'tag2', 'tag3'],
    ]);

    $record = new DatasetData([
      'title' => 'Test Article',
    ]);

    $result = $plugin->transformRecord($record);

    // Should add the array field.
    $this->assertEquals(['tag1', 'tag2', 'tag3'], $result['tags']);
    $this->assertIsArray($result['tags']);
  }

  /**
   * Tests with empty field name configuration.
   *
   * @covers ::transformRecord
   */
  public function testWithEmptyFieldName(): void {
    $plugin = $this->createPlugin([
      'field_name' => '',
      'value' => 'some value',
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
    ]);

    $result = $plugin->transformRecord($record);

    // Should not add any new field and preserve existing ones.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);
    $this->assertCount(2, $result->getArrayCopy());
  }

  /**
   * Tests with empty configuration.
   *
   * @covers ::transformRecord
   */
  public function testWithEmptyConfiguration(): void {
    $plugin = $this->createPlugin([]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
    ]);

    $result = $plugin->transformRecord($record);

    // Should not add any new field and preserve existing ones.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);
    $this->assertCount(2, $result->getArrayCopy());
  }

  /**
   * Tests overwriting an existing field.
   *
   * @covers ::transformRecord
   */
  public function testOverwriteExistingField(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'title',
      'value' => 'Modified Title',
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Original Title',
    ]);

    $result = $plugin->transformRecord($record);

    // Should overwrite the existing field.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Modified Title', $result['title']);
  }

  /**
   * Tests complex placeholder pattern with special characters.
   *
   * @covers ::transformRecord
   * @covers ::replaceFieldPatternWithValues
   */
  public function testComplexPlaceholderPattern(): void {
    $plugin = $this->createPlugin([
      'field_name' => 'search_url',
      'value' => 'https://search.example.com/q={query}&lang={language}&format=json',
    ]);

    $record = new DatasetData([
      'query' => 'machine learning',
      'language' => 'en',
    ]);

    $result = $plugin->transformRecord($record);

    // Should replace all placeholders correctly.
    $this->assertEquals(
      'https://search.example.com/q=machine learning&lang=en&format=json',
      $result['search_url']
    );
  }

}
