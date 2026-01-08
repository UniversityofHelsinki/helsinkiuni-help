<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\HashValue;
use Drupal\data_pipelines\DatasetData;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;

/**
 * Unit test for the HashValue plugin.
 *
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\HashValue
 */
class HashValueTest extends UnitTestCase {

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
   * Helper method to call protected doTransformField method.
   *
   * @param \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\HashValue $plugin
   *   The plugin instance.
   * @param string $field_name
   *   The field name to transform.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record.
   *
   * @return \Drupal\data_pipelines\DatasetData
   *   The transformed record.
   */
  private function callDoTransformField(HashValue $plugin, string $field_name, DatasetData $record): DatasetData {
    $reflection = new \ReflectionMethod($plugin, 'doTransformField');
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($plugin, $field_name, $record);
  }

  /**
   * Tests the doTransformField method replaces field value with hash.
   *
   * @covers ::doTransformField
   * @covers ::defaultConfiguration
   */
  public function testDoTransformFieldReplacesValue(): void {
    $plugin = new HashValue([], 'hash_value', [], $this->logger);

    $record = new DatasetData([
      'url' => 'https://example.com',
    ]);

    $result = $this->callDoTransformField($plugin, 'url', $record);

    // Verify the field was hashed (SHA-256 produces 64-character hex string).
    $this->assertIsString($result['url']);
    $this->assertEquals(64, strlen($result['url']));
    $this->assertNotEquals('https://example.com', $result['url']);

    // Verify it's a valid SHA-256 hash.
    $expected_hash = hash('sha256', 'https://example.com');
    $this->assertEquals($expected_hash, $result['url']);
  }

  /**
   * Tests the doTransformField method stores hash in specified field.
   *
   * @covers ::doTransformField
   * @covers ::defaultConfiguration
   */
  public function testDoTransformFieldWithAsConfiguration(): void {
    $plugin = new HashValue([
      'as' => 'url_hash',
    ], 'hash_value', [], $this->logger);

    $record = new DatasetData([
      'url' => 'https://test.com/page',
    ]);

    $result = $this->callDoTransformField($plugin, 'url', $record);

    // Verify original field is preserved.
    $this->assertEquals('https://test.com/page', $result['url']);

    // Verify hash is stored in the 'as' field.
    $this->assertIsString($result['url_hash']);
    $this->assertEquals(64, strlen($result['url_hash']));

    // Verify it's the correct hash.
    $expected_hash = hash('sha256', 'https://test.com/page');
    $this->assertEquals($expected_hash, $result['url_hash']);
  }

  /**
   * Tests the doTransformField method with non-existent field.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithNonExistentField(): void {
    $plugin = new HashValue([], 'hash_value', [], $this->logger);

    $record = new DatasetData([
      'other_field' => 'value',
    ]);

    $result = $this->callDoTransformField($plugin, 'missing_field', $record);

    // Verify record is unchanged when field doesn't exist.
    $this->assertEquals(['other_field' => 'value'], $result->getArrayCopy());
  }

  /**
   * Tests the doTransformField method with numeric values.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithNumericValue(): void {
    $plugin = new HashValue([], 'hash_value', [], $this->logger);

    $record = new DatasetData([
      'user_id' => 12345,
    ]);

    $result = $this->callDoTransformField($plugin, 'user_id', $record);

    // Verify numeric value is converted to string and hashed.
    $expected_hash = hash('sha256', '12345');
    $this->assertEquals($expected_hash, $result['user_id']);
  }

  /**
   * Tests the doTransformField method produces consistent hashes.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldProducesConsistentHashes(): void {
    $plugin = new HashValue([], 'hash_value', [], $this->logger);

    $record1 = new DatasetData(['field' => 'same_value']);
    $record2 = new DatasetData(['field' => 'same_value']);

    $result1 = $this->callDoTransformField($plugin, 'field', $record1);
    $result2 = $this->callDoTransformField($plugin, 'field', $record2);

    // Verify same input produces same hash.
    $this->assertEquals($result1['field'], $result2['field']);
  }

  /**
   * Tests doTransformField produces different hashes for different values.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldProducesDifferentHashes(): void {
    $plugin = new HashValue([], 'hash_value', [], $this->logger);

    $record1 = new DatasetData(['field' => 'value1']);
    $record2 = new DatasetData(['field' => 'value2']);

    $result1 = $this->callDoTransformField($plugin, 'field', $record1);
    $result2 = $this->callDoTransformField($plugin, 'field', $record2);

    // Verify different inputs produce different hashes.
    $this->assertNotEquals($result1['field'], $result2['field']);
  }

}
