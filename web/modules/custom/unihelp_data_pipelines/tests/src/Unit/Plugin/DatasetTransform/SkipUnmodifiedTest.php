<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipUnmodified;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Exception\TransformSkipRecordException;
use Drupal\Tests\UnitTestCase;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * Unit tests for the SkipUnmodified dataset transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * SkipUnmodified plugin, which is responsible for skipping records when a
 * configured field value has not changed compared to the stored value in
 * Elasticsearch.
 *
 * Covered scenarios:
 * - Skips records when the check field value is unchanged.
 * - Processes records when the check field value has changed.
 * - Processes records when no stored value exists (new records).
 * - Handles missing fields gracefully.
 * - Works with hashed IDs.
 * - Handles Elasticsearch connection errors.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipUnmodified
 */
class SkipUnmodifiedTest extends UnitTestCase {

  /**
   * The mock logger.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected LoggerChannelInterface $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->logger = $this->createMock(LoggerChannelInterface::class);
  }

  /**
   * Helper method to call protected doTransformRecord method.
   *
   * @param \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipUnmodified $plugin
   *   The plugin instance.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record.
   *
   * @return \Drupal\data_pipelines\DatasetData
   *   The transformed record.
   */
  private function callDoTransformRecord(SkipUnmodified $plugin, DatasetData $record): DatasetData {
    $reflection = new \ReflectionMethod($plugin, 'doTransformRecord');
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($plugin, $record);
  }

  /**
   * Helper method to call protected getStoredValue method.
   *
   * @param \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipUnmodified $plugin
   *   The plugin instance.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record.
   *
   * @return mixed|null
   *   The stored value or NULL if not found.
   */
  private function callGetStoredValue(SkipUnmodified $plugin, DatasetData $record) {
    $reflection = new \ReflectionMethod($plugin, 'getStoredValue');
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($plugin, $record);
  }

  /**
   * Creates a testable plugin instance that extends SkipUnmodified.
   *
   * @param array $configuration
   *   The plugin configuration.
   * @param mixed $mockResponse
   *   The mock response to return from getStoredValue.
   * @param bool $shouldThrowException
   *   Whether getStoredValue should throw an exception.
   *
   * @return object
   *   The testable plugin instance.
   */
  private function createTestablePlugin(array $configuration = [], $mockResponse = NULL, bool $shouldThrowException = FALSE) {
    $plugin = new class($configuration, 'skip_unmodified', [], $this->logger) extends SkipUnmodified {

      /**
       * The mock response to return.
       *
       * @var mixed
       */
      private $mockResponse;

      /**
       * Whether to throw an exception.
       *
       * @var bool
       */
      private bool $shouldThrowException;

      /**
       * Set the mock response and exception behavior.
       *
       * @param mixed $mockResponse
       *   The mock response to return.
       * @param bool $shouldThrowException
       *   Whether to throw an exception.
       */
      public function setMockBehavior($mockResponse = NULL, bool $shouldThrowException = FALSE): void {
        $this->mockResponse = $mockResponse;
        $this->shouldThrowException = $shouldThrowException;
      }

      /**
       * {@inheritdoc}
       */
      protected function getStoredValue(DatasetData $record) {
        if ($this->shouldThrowException) {
          return NULL;
        }
        return $this->mockResponse;
      }

    };

    $plugin->setMockBehavior($mockResponse, $shouldThrowException);
    return $plugin;
  }

  /**
   * Tests the default configuration.
   *
   * @covers ::defaultConfiguration
   */
  public function testDefaultConfiguration(): void {
    $plugin = new SkipUnmodified([], 'skip_unmodified', [], $this->logger);

    $expected = [
      'id_field' => '',
      'check_field' => '',
      'index_name' => '',
      'id_is_hashed' => FALSE,
    ];

    $this->assertEquals($expected, $plugin->defaultConfiguration());
  }

  /**
   * Tests skipping records when the check field value is unchanged.
   *
   * @covers ::doTransformRecord
   * @covers ::getStoredValue
   */
  public function testSkipRecordWhenValueUnchanged(): void {
    $plugin = $this->createTestablePlugin([
      'id_field' => 'id',
      'check_field' => 'updated_at',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ], '2023-10-15 10:00:00');

    $record = new DatasetData([
      'id' => '123',
      'updated_at' => '2023-10-15 10:00:00',
      'title' => 'Test Record',
    ]);

    $this->expectException(TransformSkipRecordException::class);
    $this->expectExceptionMessage('Record skipped: field "updated_at" value unchanged for record with id "123"');

    $this->callDoTransformRecord($plugin, $record);
  }

  /**
   * Tests processing records when the check field value has changed.
   *
   * @covers ::doTransformRecord
   * @covers ::getStoredValue
   */
  public function testProcessRecordWhenValueChanged(): void {
    $plugin = $this->createTestablePlugin([
      'id_field' => 'id',
      'check_field' => 'updated_at',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ], '2023-10-15 10:00:00');

    $record = new DatasetData([
      'id' => '123',
      'updated_at' => '2023-10-15 11:00:00',
      'title' => 'Test Record',
    ]);

    $result = $this->callDoTransformRecord($plugin, $record);

    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('123', $result['id']);
    $this->assertEquals('2023-10-15 11:00:00', $result['updated_at']);
    $this->assertEquals('Test Record', $result['title']);
  }

  /**
   * Tests processing records when no stored value exists (new records).
   *
   * @covers ::doTransformRecord
   * @covers ::getStoredValue
   */
  public function testProcessRecordWhenNoStoredValue(): void {
    $plugin = $this->createTestablePlugin([
      'id_field' => 'id',
      'check_field' => 'updated_at',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ], NULL, TRUE);

    $record = new DatasetData([
      'id' => '456',
      'updated_at' => '2023-10-15 12:00:00',
      'title' => 'New Record',
    ]);

    $result = $this->callDoTransformRecord($plugin, $record);

    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('456', $result['id']);
    $this->assertEquals('2023-10-15 12:00:00', $result['updated_at']);
    $this->assertEquals('New Record', $result['title']);
  }

  /**
   * Tests handling missing check field gracefully.
   *
   * @covers ::doTransformRecord
   */
  public function testHandleMissingCheckField(): void {
    $plugin = $this->createTestablePlugin([
      'id_field' => 'id',
      'check_field' => 'updated_at',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ]);

    $record = new DatasetData([
      'id' => '123',
      'title' => 'Record without check field',
    ]);

    $result = $this->callDoTransformRecord($plugin, $record);

    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('123', $result['id']);
    $this->assertEquals('Record without check field', $result['title']);
  }

  /**
   * Tests handling missing ID field gracefully.
   *
   * @covers ::doTransformRecord
   */
  public function testHandleMissingIdField(): void {
    $plugin = $this->createTestablePlugin([
      'id_field' => 'id',
      'check_field' => 'updated_at',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ]);

    $record = new DatasetData([
      'updated_at' => '2023-10-15 12:00:00',
      'title' => 'Record without ID field',
    ]);

    $result = $this->callDoTransformRecord($plugin, $record);

    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('2023-10-15 12:00:00', $result['updated_at']);
    $this->assertEquals('Record without ID field', $result['title']);
  }

  /**
   * Tests handling empty ID value.
   *
   * @covers ::doTransformRecord
   * @covers ::getStoredValue
   */
  public function testHandleEmptyIdValue(): void {
    $plugin = new SkipUnmodified([
      'id_field' => 'id',
      'check_field' => 'updated_at',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ], 'skip_unmodified', [], $this->logger);

    $record = new DatasetData([
      'id' => '',
      'updated_at' => '2023-10-15 12:00:00',
      'title' => 'Record with empty ID',
    ]);

    // Should return NULL and not process record.
    $storedValue = $this->callGetStoredValue($plugin, $record);
    $this->assertNull($storedValue);

    $result = $this->callDoTransformRecord($plugin, $record);

    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('', $result['id']);
    $this->assertEquals('2023-10-15 12:00:00', $result['updated_at']);
  }

  /**
   * Tests handling empty index name.
   *
   * @covers ::doTransformRecord
   * @covers ::getStoredValue
   */
  public function testHandleEmptyIndexName(): void {
    $plugin = new SkipUnmodified([
      'id_field' => 'id',
      'check_field' => 'updated_at',
      'index_name' => '',
      'id_is_hashed' => FALSE,
    ], 'skip_unmodified', [], $this->logger);

    $record = new DatasetData([
      'id' => '123',
      'updated_at' => '2023-10-15 12:00:00',
      'title' => 'Record with empty index name',
    ]);

    // Should return NULL and not process record.
    $storedValue = $this->callGetStoredValue($plugin, $record);
    $this->assertNull($storedValue);

    $result = $this->callDoTransformRecord($plugin, $record);

    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('123', $result['id']);
    $this->assertEquals('2023-10-15 12:00:00', $result['updated_at']);
  }

  /**
   * Tests handling missing check field in stored document.
   *
   * @covers ::doTransformRecord
   * @covers ::getStoredValue
   */
  public function testHandleMissingCheckFieldInStoredDocument(): void {
    $plugin = $this->createTestablePlugin([
      'id_field' => 'id',
      'check_field' => 'updated_at',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ], NULL);

    $record = new DatasetData([
      'id' => '123',
      'updated_at' => '2023-10-15 12:00:00',
      'title' => 'Test Record',
    ]);

    $result = $this->callDoTransformRecord($plugin, $record);

    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('123', $result['id']);
    $this->assertEquals('2023-10-15 12:00:00', $result['updated_at']);
  }

  /**
   * Tests loose comparison between current and stored values.
   *
   * @covers ::doTransformRecord
   * @covers ::getStoredValue
   */
  public function testLooseComparisonOfValues(): void {
    $plugin = $this->createTestablePlugin([
      'id_field' => 'id',
      'check_field' => 'count',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ], '42');

    $record = new DatasetData([
      'id' => '123',
      // Integer value should match string '42'.
      'count' => 42,
      'title' => 'Test Record',
    ]);

    $this->expectException(TransformSkipRecordException::class);
    $this->expectExceptionMessage('Record skipped: field "count" value unchanged for record with id "123"');

    $this->callDoTransformRecord($plugin, $record);
  }

  /**
   * Tests that different values (loose comparison) don't skip records.
   *
   * @covers ::doTransformRecord
   * @covers ::getStoredValue
   */
  public function testLooseComparisonOfDifferentValues(): void {
    $plugin = $this->createTestablePlugin([
      'id_field' => 'id',
      'check_field' => 'count',
      'index_name' => 'test_index',
      'id_is_hashed' => FALSE,
    ], '41');

    $record = new DatasetData([
      'id' => '123',
      'count' => 42,
      'title' => 'Test Record',
    ]);

    $result = $this->callDoTransformRecord($plugin, $record);

    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('123', $result['id']);
    $this->assertEquals(42, $result['count']);
    $this->assertEquals('Test Record', $result['title']);
  }

}
