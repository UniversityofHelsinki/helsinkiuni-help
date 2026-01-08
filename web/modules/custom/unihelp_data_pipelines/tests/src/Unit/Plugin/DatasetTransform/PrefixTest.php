<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\Prefix;
use Drupal\data_pipelines\DatasetData;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Tests\UnitTestCase;

/**
 * @file
 * Unit tests for Prefix plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * Prefix plugin, which is responsible for transforming a field value
 * by adding a prefix to specified fields.
 *
 * Covered scenarios:
 *   - Prefix a field with specified value
 *   - Prefix a field with value from another field
 *   - Empty configuration should not prefix any value
 *
 * Purpose:
 * These tests guard against regressions in data transformation logic.
 * Since the plugin can overwrite complex arrays with a reduced set of fields,
 * any unnoticed change could corrupt dataset records. The tests document and
 * enforce the expected non-destructive, conservative behavior.
 */

/**
 * Unit test for the Prefix plugin.
 *
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\Prefix
 */
class PrefixTest extends UnitTestCase {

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
   * @param \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\Prefix $plugin
   *   The plugin instance.
   * @param string $field_name
   *   The field name to transform.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record.
   *
   * @return \Drupal\data_pipelines\DatasetData
   *   The transformed record.
   */
  private function callDoTransformField(Prefix $plugin, string $field_name, DatasetData $record): DatasetData {
    $reflection = new \ReflectionMethod($plugin, 'doTransformField');
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($plugin, $field_name, $record);
  }

  /**
   * Tests the plugin with empty configuration.
   *
   * @covers ::doTransformField
   */
  public function testWithEmptyConfiguration(): void {
    $plugin = new Prefix([], 'prefix', [], $this->logger);

    $record = new DatasetData([
      'field_name' => 'value',
    ]);

    $result = $this->callDoTransformField($plugin, 'field_name', $record);

    $this->assertEquals('value', $result['field_name']);
  }

  /**
   * Tests the plugin with a prefix pattern without field replacement.
   *
   * @covers ::doTransformField
   * @covers ::replaceFieldPatternWithValues
   */
  public function testWithPrefixPatternNoFieldReplacement(): void {
    $plugin = new Prefix([
      'prefix_pattern' => 'STATIC-',
    ], 'prefix', [], $this->logger);

    $record = new DatasetData([
      'field_name' => 'value',
    ]);

    $result = $this->callDoTransformField($plugin, 'field_name', $record);

    $this->assertEquals('STATIC-value', $result['field_name']);
  }

  /**
   * Tests the plugin with a prefix pattern containing field replacement.
   *
   * @covers ::doTransformField
   * @covers ::replaceFieldPatternWithValues
   */
  public function testWithPrefixPatternFieldReplacement(): void {
    $plugin = new Prefix([
      'prefix_pattern' => 'https://{field_prefix}/subpath-',
    ], 'prefix', [], $this->logger);

    $record = new DatasetData([
      'field_name' => 'value',
      'field_prefix' => 'dynamic',
    ]);

    $result = $this->callDoTransformField($plugin, 'field_name', $record);

    $this->assertEquals('https://dynamic/subpath-value', $result['field_name']);
  }

}
