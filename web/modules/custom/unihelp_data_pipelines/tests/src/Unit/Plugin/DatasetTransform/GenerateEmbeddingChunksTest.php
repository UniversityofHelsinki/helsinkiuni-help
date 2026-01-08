<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\GenerateEmbeddingChunks;
use Drupal\data_pipelines\DatasetData;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;

/**
 * @file
 * Unit tests for the GenerateEmbeddingChunks plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * GenerateEmbeddingChunks plugin, which is responsible for generating text
 * chunks for embeddings from text fields using AI providers.
 *
 * Covered scenarios:
 * - Generate embedding chunks from string fields
 * - Generate embedding chunks from array fields containing strings
 * - Generate embedding chunks from array fields containing arrays of strings
 * - Handle empty fields and missing fields
 * - Transform records with embedding chunks data
 *
 * Purpose:
 * These tests ensure the plugin correctly processes text fields and generates
 * embedding chunks while handling various input formats and edge cases.
 */

/**
 * Unit test for the GenerateEmbeddingChunks plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\GenerateEmbeddingChunks
 */
class GenerateEmbeddingChunksTest extends UnitTestCase {

  /**
   * The mock logger.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected LoggerChannelInterface $logger;

  /**
   * The plugin instance.
   *
   * @var \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\GenerateEmbeddingChunks|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->logger = $this->createMock(LoggerChannelInterface::class);

    // Create a partial mock that mocks the generateTextEmbeddingChunks method.
    $this->plugin = $this->getMockBuilder(GenerateEmbeddingChunks::class)
      ->setConstructorArgs([
        ['fields' => ['body', 'title']],
        'generate_embedding_chunks',
        ['fields' => TRUE],
        $this->logger,
      ])
      ->onlyMethods(['generateTextEmbeddingChunks'])
      ->getMock();

    // Mock generateTextEmbeddingChunks to return fake embedding chunk data.
    $this->plugin->method('generateTextEmbeddingChunks')
      ->willReturnCallback(function (string $text, string $context = '') {
        // Return empty array for empty text to match real behavior.
        if (empty($text)) {
          return [];
        }
        // Prepend context to text if provided (matching real behavior).
        $chunk_text = !empty($context) ? "[$context]\n\n" . $text : $text;
        // Return fake embedding chunks based on the input text.
        return [
          [
            'text' => $chunk_text,
            'embedding_vector' => [],
          ],
        ];
      });
  }

  /**
   * Helper method to call protected doTransformField method.
   *
   * @param string $field_name
   *   The field name to transform.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record.
   *
   * @return \Drupal\data_pipelines\DatasetData
   *   The transformed record.
   */
  private function callDoTransformField(string $field_name, DatasetData $record): DatasetData {
    $reflection = new \ReflectionMethod($this->plugin, 'doTransformField');
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($this->plugin, $field_name, $record);
  }

  /**
   * Helper method to call protected generateTextEmbeddingChunksFromArray.
   *
   * @param array $items
   *   The array of items to process.
   * @param string $record_context
   *   Optional record-level context string.
   *
   * @return array
   *   The generated embedding chunks.
   */
  private function callGenerateTextEmbeddingChunksFromArray(array $items, string $record_context = ''): array {
    $reflection = new \ReflectionMethod($this->plugin, 'generateTextEmbeddingChunksFromArray');
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($this->plugin, $items, $record_context);
  }

  /**
   * Tests the doTransformField method with string field values.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithStringFields(): void {
    $record = new DatasetData([
      'body' => 'This is the body content.',
      'title' => 'Article Title',
      'other_field' => 'This field is not configured for embeddings.',
    ]);

    $result = $this->callDoTransformField('body', $record);

    // Should have embeddings field added.
    $this->assertTrue($result->offsetExists('embeddings'));
    $embeddings = $result->offsetGet('embeddings');

    // Should contain embeddings for both configured fields.
    $this->assertIsArray($embeddings);
    $this->assertCount(2, $embeddings);

    // First embedding should be for the 'body' field.
    $this->assertEquals('This is the body content.', $embeddings[0]['text']);
    $this->assertEquals([], $embeddings[0]['embedding_vector']);

    // Second embedding should be for the 'title' field.
    $this->assertEquals('Article Title', $embeddings[1]['text']);
    $this->assertEquals([], $embeddings[1]['embedding_vector']);
  }

  /**
   * Tests the doTransformField method with array field values.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithArrayFields(): void {
    $record = new DatasetData([
      'body' => ['First paragraph.', 'Second paragraph.'],
      'title' => 'Article Title',
    ]);

    $result = $this->callDoTransformField('body', $record);

    // Should have embeddings field added.
    $this->assertTrue($result->offsetExists('embeddings'));
    $embeddings = $result->offsetGet('embeddings');

    // Should contain embeddings for each array item plus the title field.
    // Each array item is processed separately,
    // so 2 body items + 1 title = 3 chunks.
    $this->assertIsArray($embeddings);
    $this->assertCount(3, $embeddings);

    // First embedding should be for the first 'body' array item.
    $this->assertEquals('First paragraph.', $embeddings[0]['text']);
    $this->assertEquals([], $embeddings[0]['embedding_vector']);

    // Second embedding should be for the second 'body' array item.
    $this->assertEquals('Second paragraph.', $embeddings[1]['text']);
    $this->assertEquals([], $embeddings[1]['embedding_vector']);

    // Third embedding should be for the 'title' field.
    $this->assertEquals('Article Title', $embeddings[2]['text']);
    $this->assertEquals([], $embeddings[2]['embedding_vector']);
  }

  /**
   * Tests the doTransformField method with empty fields.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithEmptyFields(): void {
    $record = new DatasetData([
      'body' => '',
      'title' => NULL,
      'other_field' => 'Some content',
    ]);

    $result = $this->callDoTransformField('body', $record);

    // Should not have embeddings field since all configured fields are empty.
    $this->assertFalse($result->offsetExists('embeddings'));
  }

  /**
   * Tests the doTransformField method with missing fields.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithMissingFields(): void {
    $record = new DatasetData([
      'other_field' => 'Some content',
    ]);

    $result = $this->callDoTransformField('body', $record);

    // Should not have embeddings field since configured fields don't exist.
    $this->assertFalse($result->offsetExists('embeddings'));
  }

  /**
   * Tests generateTextEmbeddingChunksFromArray method with array of strings.
   *
   * @covers ::generateTextEmbeddingChunksFromArray
   */
  public function testGenerateTextEmbeddingChunksFromArrayWithStrings(): void {
    $items = [
      'First text item.',
      'Second text item.',
      'Third text item.',
    ];

    $result = $this->callGenerateTextEmbeddingChunksFromArray($items);

    // Should return embedding chunks for each item separately.
    $this->assertIsArray($result);
    $this->assertCount(3, $result);
    $this->assertEquals('First text item.', $result[0]['text']);
    $this->assertEquals([], $result[0]['embedding_vector']);
    $this->assertEquals('Second text item.', $result[1]['text']);
    $this->assertEquals([], $result[1]['embedding_vector']);
    $this->assertEquals('Third text item.', $result[2]['text']);
    $this->assertEquals([], $result[2]['embedding_vector']);
  }

  /**
   * Tests generateTextEmbeddingChunksFromArray method with array of arrays.
   *
   * @covers ::generateTextEmbeddingChunksFromArray
   */
  public function testGenerateTextEmbeddingChunksFromArrayWithArrays(): void {
    $items = [
      ['First', 'paragraph'],
      ['Second', 'paragraph'],
      'Direct string item',
    ];

    $result = $this->callGenerateTextEmbeddingChunksFromArray($items);

    // Should return embedding chunks for each item separately.
    $this->assertIsArray($result);
    $this->assertCount(3, $result);
    // First item: array combined with PHP_EOL.
    $this->assertEquals('First' . PHP_EOL . 'paragraph', $result[0]['text']);
    $this->assertEquals([], $result[0]['embedding_vector']);
    // Second item: array combined with PHP_EOL.
    $this->assertEquals('Second' . PHP_EOL . 'paragraph', $result[1]['text']);
    $this->assertEquals([], $result[1]['embedding_vector']);
    // Third item: direct string.
    $this->assertEquals('Direct string item', $result[2]['text']);
    $this->assertEquals([], $result[2]['embedding_vector']);
  }

  /**
   * Tests generateTextEmbeddingChunksFromArray method with mixed items.
   *
   * @covers ::generateTextEmbeddingChunksFromArray
   */
  public function testGenerateTextEmbeddingChunksFromArrayWithMixedItems(): void {
    $items = [
      'Valid string',
      // Empty string should be filtered out.
      '',
      ['Valid', 'array'],
      // NULL should be filtered out.
      NULL,
      'Another valid string',
    ];

    $result = $this->callGenerateTextEmbeddingChunksFromArray($items);

    // Should return embedding chunks for each valid item separately.
    // Empty strings and NULL are filtered out, so 3 valid items = 3 chunks.
    $this->assertIsArray($result);
    $this->assertCount(3, $result);
    // First item: valid string.
    $this->assertEquals('Valid string', $result[0]['text']);
    $this->assertEquals([], $result[0]['embedding_vector']);
    // Second item: array combined with PHP_EOL.
    $this->assertEquals('Valid' . PHP_EOL . 'array', $result[1]['text']);
    $this->assertEquals([], $result[1]['embedding_vector']);
    // Third item: another valid string.
    $this->assertEquals('Another valid string', $result[2]['text']);
    $this->assertEquals([], $result[2]['embedding_vector']);
  }

  /**
   * Tests generateTextEmbeddingChunksFromArray method with empty array.
   *
   * @covers ::generateTextEmbeddingChunksFromArray
   */
  public function testGenerateTextEmbeddingChunksFromArrayWithEmptyArray(): void {
    $items = [];

    $result = $this->callGenerateTextEmbeddingChunksFromArray($items);

    // Should return empty array for empty input.
    $this->assertIsArray($result);
    $this->assertEmpty($result);
  }

  /**
   * Tests generateTextEmbeddingChunksFromArray method with only empty items.
   *
   * @covers ::generateTextEmbeddingChunksFromArray
   */
  public function testGenerateTextEmbeddingChunksFromArrayWithOnlyEmptyItems(): void {
    $items = [
      '',
      NULL,
      [],
    ];

    $result = $this->callGenerateTextEmbeddingChunksFromArray($items);

    // Should return empty array when all items are empty or invalid.
    $this->assertIsArray($result);
    $this->assertEmpty($result);
  }

  /**
   * Tests default configuration.
   *
   * @covers ::defaultConfiguration
   */
  public function testDefaultConfiguration(): void {
    $plugin = new GenerateEmbeddingChunks([], 'generate_embedding_chunks', ['fields' => TRUE], $this->logger);
    $config = $plugin->defaultConfiguration();

    $this->assertArrayHasKey('fields', $config);
    $this->assertEquals([], $config['fields']);
    $this->assertArrayHasKey('context_fields', $config);
    $this->assertEquals([], $config['context_fields']);
    $this->assertArrayHasKey('context_nested_fields', $config);
    $this->assertEquals([], $config['context_nested_fields']);
  }

  /**
   * Tests the doTransformField method with multiple configured fields.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithMultipleConfiguredFields(): void {
    $record = new DatasetData([
      'body' => 'Body content here.',
      'title' => 'Title content here.',
      'summary' => 'This field is not configured.',
    ]);

    $result = $this->callDoTransformField('body', $record);

    // Should have embeddings field added.
    $this->assertTrue($result->offsetExists('embeddings'));
    $embeddings = $result->offsetGet('embeddings');

    // Should contain embeddings for all configured fields combined.
    $this->assertIsArray($embeddings);
    $this->assertCount(2, $embeddings);

    // First embedding should be for the 'body' field.
    $this->assertEquals('Body content here.', $embeddings[0]['text']);
    $this->assertEquals([], $embeddings[0]['embedding_vector']);

    // Second embedding should be for the 'title' field.
    $this->assertEquals('Title content here.', $embeddings[1]['text']);
    $this->assertEquals([], $embeddings[1]['embedding_vector']);
  }

}
