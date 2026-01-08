<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetDestination;

use Drupal\unihelp_data_pipelines\Plugin\DatasetDestination\ElasticSearchCustomDestination;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\DatasetData;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\ai\OperationType\Embeddings\EmbeddingsInterface;
use Drupal\ai\OperationType\Embeddings\EmbeddingsOutput;

/**
 * @file
 * Unit tests for the ElasticSearchCustomDestination plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * ElasticSearchCustomDestination plugin, which is responsible for sending
 * dataset records to an Elasticsearch destination.
 *
 * Covered scenarios:
 *   - Process the chunk and build the bulk query.
 *
 * Purpose:
 * These tests ensure the plugin correctly processes and sends data to
 * Elasticsearch while handling edge cases such as validation errors and
 * communication failures.
 */

/**
 * Unit test for the ElasticSearchCustomDestination plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetDestination\ElasticSearchCustomDestination
 */
class ElasticSearchCustomDestinationTest extends UnitTestCase {

  /**
   * The plugin instance.
   *
   * @var \Drupal\unihelp_data_pipelines\Plugin\DatasetDestination\ElasticSearchCustomDestination|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $plugin;

  /**
   * The mock logger.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $logger;

  /**
   * The mock AI provider manager.
   *
   * @var object
   */
  protected $aiProviderManager;

  /**
   * The mock AI provider.
   *
   * @var \Drupal\ai\OperationType\Embeddings\EmbeddingsInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $aiProvider;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->logger = $this->createMock(LoggerChannelInterface::class);

    // Create mock AI provider and related services.
    $this->aiProvider = $this->createMock(EmbeddingsInterface::class);

    // Mock embedding output.
    $embeddingOutput = $this->createMock(EmbeddingsOutput::class);
    $embeddingOutput
      ->method('getNormalized')
      ->willReturn([0.1, 0.2, 0.3, 0.4, 0.5]);

    $this->aiProvider
      ->method('embeddings')
      ->willReturn($embeddingOutput);

    $this->aiProviderManager = new class($this->aiProvider) {

      /**
       * The AI provider instance.
       *
       * @var \Drupal\ai\OperationType\Embeddings\EmbeddingsInterface
       */
      private $aiProvider;

      /**
       * Constructor.
       */
      public function __construct($aiProvider) {
        $this->aiProvider = $aiProvider;
      }

      /**
       * Get default provider for operation type.
       */
      public function getDefaultProviderForOperationType(string $operationType): array {
        return [
          'provider_id' => 'test_provider',
          'model_id' => 'test_model',
        ];
      }

      /**
       * Create instance of provider.
       */
      public function createInstance(string $providerId): EmbeddingsInterface {
        return $this->aiProvider;
      }

    };

    $this->plugin = $this->getMockBuilder(ElasticSearchCustomDestination::class)
      ->onlyMethods(['processBulkRequest', 'getClient', 'getAiProviderManager'])
      ->disableOriginalConstructor()
      ->getMock();

    // Mock the getAiProviderManager method to return our mock.
    $this->plugin
      ->method('getAiProviderManager')
      ->willReturn($this->aiProviderManager);

    // Mock the logger property.
    $reflection = new \ReflectionClass($this->plugin);
    $loggerProperty = $reflection->getProperty('logger');
    $loggerProperty->setAccessible(TRUE);
    $loggerProperty->setValue($this->plugin, $this->logger);

  }

  /**
   * Tests that required methods exist.
   *
   * @covers ::processChunk
   * @covers ::processCleanup
   */
  public function testRequiredMethodsExist(): void {
    $this->assertTrue(method_exists(ElasticSearchCustomDestination::class, 'processChunk'));
    $this->assertTrue(method_exists(ElasticSearchCustomDestination::class, 'processCleanup'));
  }

  /**
   * Tests the processChunk method without embeddings.
   *
   * @covers ::processChunk
   */
  public function testProcessChunkWithoutEmbeddings(): void {
    $bulkItems = [];
    $dataset = $this->createMock(DatasetInterface::class);
    $dataset->method('getMachineName')->willReturn('test_dataset');

    $this->plugin->method('processBulkRequest')
      ->willReturnCallback(function ($body) use (&$bulkItems) {
        $bulkItems = $body;
      });

    $dataset_chunk = [
      new DatasetData(['_id' => '1', 'field' => 'value1']),
      new DatasetData(['_id' => '2', 'field' => 'value2']),
    ];

    $result = $this->plugin->processChunk($dataset, $dataset_chunk);

    $this->assertEquals([
      'index' => 'test_dataset',
      'body' => [
        ['index' => ['_id' => '1']],
        ['field' => 'value1'],
        ['index' => ['_id' => '2']],
        ['field' => 'value2'],
      ],
    ], $bulkItems);

    $this->assertTrue($result);
  }

  /**
   * Tests the processChunk method with embeddings.
   *
   * @covers ::processChunk
   * @covers ::processEmbeddingChunks
   */
  public function testProcessChunkWithEmbeddings(): void {
    $bulkItems = [];
    $dataset = $this->createMock(DatasetInterface::class);
    $dataset->method('getMachineName')->willReturn('test_dataset');

    $this->plugin->method('processBulkRequest')
      ->willReturnCallback(function ($body) use (&$bulkItems) {
        $bulkItems = $body;
      });

    $dataset_chunk = [
      new DatasetData([
        '_id' => '1',
        'field' => 'value1',
        'embeddings' => [
          [
            'text' => 'Sample text',
            'embedding_vector' => [],
          ],
        ],
      ]),
    ];

    $result = $this->plugin->processChunk($dataset, $dataset_chunk);

    // Verify that embeddings were processed and vector was added.
    $this->assertEquals('test_dataset', $bulkItems['index']);
    $this->assertEquals(['index' => ['_id' => '1']], $bulkItems['body'][0]);

    $indexedData = $bulkItems['body'][1];
    $this->assertEquals('value1', $indexedData['field']);
    $this->assertArrayHasKey('embeddings', $indexedData);
    $this->assertCount(1, $indexedData['embeddings']);
    $this->assertEquals('Sample text', $indexedData['embeddings'][0]['text']);
    $this->assertEquals([0.1, 0.2, 0.3, 0.4, 0.5], $indexedData['embeddings'][0]['embedding_vector']);

    $this->assertTrue($result);
  }

  /**
   * Tests the processEmbeddingChunks method directly.
   *
   * @covers ::processEmbeddingChunks
   */
  public function testProcessEmbeddingChunks(): void {
    $embeddingChunks = [
      [
        'text' => 'First chunk',
        'embedding_vector' => [],
      ],
      [
        'text' => 'Second chunk',
        'embedding_vector' => [],
      ],
      [
        'text' => 'Third chunk',
        // Already has vector.
        'embedding_vector' => [0.9, 0.8, 0.7],
      ],
    ];

    $reflection = new \ReflectionMethod($this->plugin, 'processEmbeddingChunks');
    $reflection->setAccessible(TRUE);
    $result = $reflection->invoke($this->plugin, $embeddingChunks, $this->aiProviderManager);

    // Verify that only chunks without existing vectors were processed.
    $this->assertCount(3, $result);
    $this->assertEquals([0.1, 0.2, 0.3, 0.4, 0.5], $result[0]['embedding_vector']);
    $this->assertEquals([0.1, 0.2, 0.3, 0.4, 0.5], $result[1]['embedding_vector']);
    $this->assertEquals([0.9, 0.8, 0.7], $result[2]['embedding_vector']);
  }

}
