<?php

declare(strict_types=1);

namespace Drupal\Tests\unihelp_data_pipelines\Unit\Plugin\DatasetTransform;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;
use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\WhitelistFields;

/**
 * @file
 * Unit tests for the WhitelistFields dataset transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * WhitelistFields plugin, which filters dataset records to keep only
 * specified fields and removes all others.
 *
 * Covered scenarios:
 * - Keeps only whitelisted top-level fields.
 * - Removes non-whitelisted fields.
 * - Handles nested field paths with dot notation.
 * - Handles mixed top-level and nested field whitelisting.
 * - Handles empty whitelist configuration.
 * - Handles missing fields gracefully.
 *
 * Purpose:
 * These tests ensure the plugin correctly filters fields before sending
 * to destinations like Elasticsearch, preventing unwanted data from being
 * indexed and ensuring data structure consistency.
 *
 * @group unihelp_data_pipelines
 */

/**
 * Tests for the WhitelistFields transform plugin.
 *
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\WhitelistFields
 */
class WhitelistFieldsTest extends UnitTestCase {

  /**
   * Creates a mock logger for testing.
   */
  private function createMockLogger(): LoggerChannelInterface {
    return $this->createMock(LoggerChannelInterface::class);
  }

  /**
   * Creates a WhitelistFields plugin instance.
   */
  private function createPlugin(array $configuration = []): WhitelistFields {
    return new WhitelistFields(
      $configuration,
      'whitelist_fields',
      ['records' => TRUE],
      $this->createMockLogger()
    );
  }

  /**
   * Tests whitelisting of top-level fields.
   *
   * @covers ::transformRecord
   */
  public function testWhitelistTopLevelFields(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title', 'body'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
      'body' => 'Test content',
      'author' => 'John Doe',
      'created' => '2023-01-01',
      'tags' => ['tag1', 'tag2'],
    ]);

    $result = $plugin->transformRecord($record);

    // Should keep only whitelisted fields.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);
    $this->assertEquals('Test content', $result['body']);

    // Should remove non-whitelisted fields.
    $this->assertFalse(isset($result['author']));
    $this->assertFalse(isset($result['created']));
    $this->assertFalse(isset($result['tags']));
  }

  /**
   * Tests whitelisting of nested fields with dot notation.
   *
   * @covers ::transformRecord
   */
  public function testWhitelistNestedFields(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title.fi', 'body.fi'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => [
        'fi' => 'Testi artikkeli',
        'sv' => 'Test artikel',
        'en' => 'Test article',
      ],
      'body' => [
        'fi' => 'Testi sisältö',
        'sv' => 'Test innehåll',
        'en' => 'Test content',
      ],
      'author' => 'John Doe',
    ]);

    $result = $plugin->transformRecord($record);

    // Should keep whitelisted top-level field.
    $this->assertEquals('article:123', $result['id']);

    // Should keep only whitelisted nested fields.
    $this->assertEquals(['fi' => 'Testi artikkeli'], $result['title']);
    $this->assertEquals(['fi' => 'Testi sisältö'], $result['body']);

    // Should remove non-whitelisted fields.
    $this->assertFalse(isset($result['author']));
  }

  /**
   * Tests mixing top-level and nested field whitelisting.
   *
   * @covers ::transformRecord
   */
  public function testMixedTopLevelAndNestedFields(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title.fi', 'rendered', 'url.fi'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => [
        'fi' => 'Testi artikkeli',
        'en' => 'Test article',
      ],
      'rendered' => [
        'fi' => '<p>Renderöity sisältö</p>',
        'en' => '<p>Rendered content</p>',
      ],
      'url' => [
        'fi' => '/fi/testi',
        'en' => '/en/test',
      ],
      'author' => 'John Doe',
    ]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals(['fi' => 'Testi artikkeli'], $result['title']);
    // 'rendered' should be kept entirely (top-level whitelist).
    $this->assertEquals([
      'fi' => '<p>Renderöity sisältö</p>',
      'en' => '<p>Rendered content</p>',
    ], $result['rendered']);
    $this->assertEquals(['fi' => '/fi/testi'], $result['url']);
    $this->assertFalse(isset($result['author']));
  }

  /**
   * Tests behavior with empty whitelist configuration.
   *
   * @covers ::transformRecord
   */
  public function testEmptyWhitelist(): void {
    $plugin = $this->createPlugin(['fields' => []]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
      'body' => 'Test content',
    ]);

    $result = $plugin->transformRecord($record);

    // Should return record unchanged when no fields are whitelisted.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);
    $this->assertEquals('Test content', $result['body']);
  }

  /**
   * Tests behavior with no configuration.
   *
   * @covers ::transformRecord
   */
  public function testNoConfiguration(): void {
    $plugin = $this->createPlugin([]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
      'body' => 'Test content',
    ]);

    $result = $plugin->transformRecord($record);

    // Should return record unchanged when no configuration is provided.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);
    $this->assertEquals('Test content', $result['body']);
  }

  /**
   * Tests handling of non-existent whitelisted fields.
   *
   * @covers ::transformRecord
   */
  public function testNonExistentWhitelistedFields(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title', 'nonexistent_field'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
      'body' => 'Test content',
    ]);

    $result = $plugin->transformRecord($record);

    // Should keep existing whitelisted fields.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);

    // Should remove non-whitelisted fields.
    $this->assertFalse(isset($result['body']));

    // Non-existent field should not be added.
    $this->assertFalse(isset($result['nonexistent_field']));
  }

  /**
   * Tests handling of deeply nested field paths.
   *
   * @covers ::transformRecord
   */
  public function testDeeplyNestedFieldPaths(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'data.meta.title.fi'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'data' => [
        'meta' => [
          'title' => [
            'fi' => 'Testi otsikko',
            'en' => 'Test title',
          ],
          'description' => 'Some description',
        ],
        'content' => 'Some content',
      ],
      'other' => 'Other field',
    ]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals([
      'meta' => [
        'title' => [
          'fi' => 'Testi otsikko',
        ],
      ],
    ], $result['data']);
    $this->assertFalse(isset($result['other']));
  }

  /**
   * Tests whitelisting multiple nested fields from same parent.
   *
   * @covers ::transformRecord
   */
  public function testMultipleNestedFieldsFromSameParent(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title.fi', 'title.sv'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => [
        'fi' => 'Testi artikkeli',
        'sv' => 'Test artikel',
        'en' => 'Test article',
      ],
    ]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals([
      'fi' => 'Testi artikkeli',
      'sv' => 'Test artikel',
    ], $result['title']);
    // 'en' should be removed.
    $this->assertFalse(isset($result['title']['en']));
  }

  /**
   * Tests behavior when parent field doesn't exist for nested whitelist.
   *
   * @covers ::transformRecord
   */
  public function testNestedWhitelistWithMissingParent(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title.fi'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'body' => 'Test content',
    ]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals('article:123', $result['id']);
    // Parent field doesn't exist, so it shouldn't be added.
    $this->assertFalse(isset($result['title']));
    // Body should be removed (not whitelisted).
    $this->assertFalse(isset($result['body']));
  }

  /**
   * Tests behavior when nested field doesn't exist in parent.
   *
   * @covers ::transformRecord
   */
  public function testNestedWhitelistWithMissingNestedField(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title.fi', 'title.sv'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => [
        'fi' => 'Testi artikkeli',
        'en' => 'Test article',
        // 'sv' is missing.
      ],
    ]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals('article:123', $result['id']);
    // Should only include 'fi' since 'sv' doesn't exist.
    $this->assertEquals(['fi' => 'Testi artikkeli'], $result['title']);
  }

  /**
   * Tests behavior when parent field is not an array.
   *
   * @covers ::transformRecord
   */
  public function testNestedWhitelistWithNonArrayParent(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title.fi'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'This is a string, not an array',
    ]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals('article:123', $result['id']);
    // Parent is not an array, so nested filtering should result in empty array.
    $this->assertEquals([], $result['title']);
  }

  /**
   * Tests default configuration.
   *
   * @covers ::defaultConfiguration
   */
  public function testDefaultConfiguration(): void {
    $plugin = $this->createPlugin([]);
    $config = $plugin->defaultConfiguration();

    $this->assertArrayHasKey('fields', $config);
    $this->assertEquals([], $config['fields']);
  }

  /**
   * Tests whitelisting with single field.
   *
   * @covers ::transformRecord
   */
  public function testSingleFieldWhitelist(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
      'body' => 'Test content',
      'author' => 'John Doe',
    ]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals('article:123', $result['id']);
    $this->assertFalse(isset($result['title']));
    $this->assertFalse(isset($result['body']));
    $this->assertFalse(isset($result['author']));
  }

  /**
   * Tests that empty record remains empty.
   *
   * @covers ::transformRecord
   */
  public function testEmptyRecord(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title'],
    ]);

    $record = new DatasetData([]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals([], $result->getArrayCopy());
  }

  /**
   * Tests whitelisting with all fields.
   *
   * @covers ::transformRecord
   */
  public function testWhitelistAllFields(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'title', 'body', 'author'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
      'body' => 'Test content',
      'author' => 'John Doe',
    ]);

    $result = $plugin->transformRecord($record);

    // All fields should be kept.
    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);
    $this->assertEquals('Test content', $result['body']);
    $this->assertEquals('John Doe', $result['author']);
  }

  /**
   * Tests nested whitelist preserves array structure.
   *
   * @covers ::transformRecord
   */
  public function testNestedWhitelistPreservesStructure(): void {
    $plugin = $this->createPlugin([
      'fields' => ['id', 'translations.fi.title', 'translations.fi.body'],
    ]);

    $record = new DatasetData([
      'id' => 'article:123',
      'translations' => [
        'fi' => [
          'title' => 'Testi otsikko',
          'body' => 'Testi sisältö',
          'summary' => 'Testi yhteenveto',
        ],
        'en' => [
          'title' => 'Test title',
          'body' => 'Test content',
        ],
      ],
    ]);

    $result = $plugin->transformRecord($record);

    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals([
      'fi' => [
        'title' => 'Testi otsikko',
        'body' => 'Testi sisältö',
      ],
    ], $result['translations']);
  }

}
