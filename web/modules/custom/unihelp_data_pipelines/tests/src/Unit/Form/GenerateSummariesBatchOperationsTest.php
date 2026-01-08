<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Form;

use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Entity\Destination;
use Drupal\Tests\UnitTestCase;
use Drupal\unihelp_data_pipelines\Form\GenerateSummariesBatchOperations;

/**
 * @file
 * Unit tests for the GenerateSummariesBatchOperations class.
 *
 * This test class verifies the core behavior and edge cases of the
 * GenerateSummariesBatchOperations class, which is responsible for
 * generating AI summaries for documents in Elasticsearch indexes.
 *
 * Covered scenarios:
 *   - Batch creation and configuration
 *   - Batch completion callbacks
 *   - Helper method functionality
 *
 * Purpose:
 * These tests ensure the batch operations are configured correctly
 * and helper methods work as expected.
 *
 * Test Limitations
 *
 * Due to final classes in dependencies such as
 * (Elasticsearch Client, AI Provider Manager), some integration-level
 * testing is limited in unit tests.
 */

/**
 * Unit test for the GenerateSummariesBatchOperations class.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Form\GenerateSummariesBatchOperations
 */
class GenerateSummariesBatchOperationsTest extends UnitTestCase {

  /**
   * Mock dataset entity.
   *
   * @var \Drupal\data_pipelines\Entity\DatasetInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $dataset;

  /**
   * Mock destination entity.
   *
   * @var \Drupal\data_pipelines\Entity\Destination|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $destination;

  /**
   * Mock config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $configFactory;

  /**
   * Mock config.
   *
   * @var \Drupal\Core\Config\Config|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $config;

  /**
   * Mock logger.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $logger;

  /**
   * Mock messenger.
   *
   * @var \Drupal\Core\Messenger\MessengerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  protected $messenger;

  /**
   * Container builder for dependency injection.
   *
   * @var \Drupal\Core\DependencyInjection\ContainerBuilder
   */
  protected ContainerBuilder $container;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Create container and set it.
    $this->container = new ContainerBuilder();
    \Drupal::setContainer($this->container);

    // Create mocks.
    $this->dataset = $this->createMock(DatasetInterface::class);
    $this->destination = $this->createMock(Destination::class);
    $this->configFactory = $this->createMock(ConfigFactoryInterface::class);
    $this->config = $this->createMock(Config::class);
    $this->logger = $this->createMock(LoggerChannelInterface::class);
    $this->messenger = $this->createMock(MessengerInterface::class);

    // Set up container services.
    $this->container->set('config.factory', $this->configFactory);
    $this->container->set('messenger', $this->messenger);

    // Configure mock objects.
    $this->setupMockObjects();
  }

  /**
   * Set up mock object configurations.
   */
  protected function setupMockObjects(): void {
    // Dataset mock setup.
    $this->dataset->method('getMachineName')->willReturn('test_dataset');
    $this->dataset->method('getDestinations')->willReturn([$this->destination]);

    // Destination mock setup.
    $this->destination->method('id')->willReturn('test_destination');

    // Config mock setup.
    $this->configFactory->method('get')->with('unihelp_data_pipelines.settings')->willReturn($this->config);
    $this->config->method('get')->with('summary_generation_prompt')->willReturn('Test system prompt');

    // Logger factory mock setup.
    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $loggerFactory->method('get')->willReturn($this->logger);
    $this->container->set('logger.factory', $loggerFactory);
  }

  /**
   * Tests batch creation for summary generation.
   *
   * @covers ::batchForSummaryGeneration
   */
  public function testBatchForSummaryGeneration(): void {
    $batch = GenerateSummariesBatchOperations::batchForSummaryGeneration($this->dataset);

    $this->assertIsArray($batch);
    $this->assertArrayHasKey('title', $batch);
    $this->assertArrayHasKey('init_message', $batch);
    $this->assertArrayHasKey('progressive', $batch);
    $this->assertArrayHasKey('progress_message', $batch);
    $this->assertArrayHasKey('error_message', $batch);
    $this->assertArrayHasKey('finished', $batch);
    $this->assertArrayHasKey('operations', $batch);

    $this->assertTrue($batch['progressive']);
    $this->assertCount(1, $batch['operations']);

    $operation = $batch['operations'][0];
    $this->assertEquals([GenerateSummariesBatchOperations::class, 'batchProcess'], $operation[0]);
    $this->assertEquals(['test_dataset', 'test_destination'], $operation[1]);
  }

  /**
   * Tests creating system prompt.
   *
   * @covers ::createSystemPrompt
   */
  public function testCreateSystemPrompt(): void {
    $reflection = new \ReflectionClass(GenerateSummariesBatchOperations::class);
    $method = $reflection->getMethod('createSystemPrompt');
    $method->setAccessible(TRUE);

    $result = $method->invoke(NULL);

    $this->assertInstanceOf(ChatMessage::class, $result);
    $this->assertEquals('system', $result->getRole());
    $this->assertEquals('Test system prompt', $result->getText());
  }

  /**
   * Tests creating user prompt.
   *
   * @covers ::createUserPrompt
   */
  public function testCreateUserPrompt(): void {
    $text = 'Sample text to summarize';

    $reflection = new \ReflectionClass(GenerateSummariesBatchOperations::class);
    $method = $reflection->getMethod('createUserPrompt');
    $method->setAccessible(TRUE);

    $result = $method->invoke(NULL, $text);

    $this->assertInstanceOf(ChatMessage::class, $result);
    $this->assertEquals('user', $result->getRole());
    $this->assertStringContainsString($text, $result->getText());
  }

  /**
   * Tests error scenarios for getStructureSummary method.
   */
  public function testGetStructureSummaryWithEmptyText(): void {
    $reflection = new \ReflectionClass(GenerateSummariesBatchOperations::class);
    $method = $reflection->getMethod('getStructureSummary');
    $method->setAccessible(TRUE);

    // Test with empty text.
    $result = $method->invoke(NULL, '');
    $this->assertFalse($result);

    // Test with whitespace only.
    $result = $method->invoke(NULL, '   ');
    $this->assertFalse($result);
  }

}
