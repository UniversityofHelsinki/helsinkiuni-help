<?php

declare(strict_types=1);

/**
 * @file
 * Unit tests for the Remap Field Name transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * Remap Field Name plugin, which is responsible for renaming fields
 * in dataset records based on a provided mapping configuration.
 *
 * Covered scenarios:
 * - Remap fields according to the specified mapping.
 * - Leaves values unchanged when:
 *   - No mapping is configured.
 *   - The field to be remapped does not exist in the record.
 *
 * Purpose:
 * These tests guard against regressions in field remapping logic.
 * Since the plugin can overwrite existing fields with new names,
 * any unnoticed change could corrupt dataset records. The tests document and
 * enforce the expected non-destructive, conservative behavior.
 */

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\RemapFieldName;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;

/**
 * Unit test for the RemapFieldName plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\RemapFieldName
 */
class RemapFieldNameTest extends UnitTestCase {

  /**
   * The RemapFieldName plugin instance.
   *
   * @var \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\RemapFieldName
   */
  protected RemapFieldName $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->plugin = $this->getMockBuilder(RemapFieldName::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['defaultConfiguration'])
      ->getMock();
  }

  /**
   * Tests the doTransformField method.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformField(): void {
    $this->plugin = $this->getMockBuilder(RemapFieldName::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['defaultConfiguration'])
      ->getMock();

    $this->plugin->setConfiguration([
      'as' => 'new_field',
    ]);

    $record = new DatasetData([
      'old_field' => 'value1',
      'another_field' => 'value2',
    ]);

    $reflection = new \ReflectionClass(RemapFieldName::class);
    $method = $reflection->getMethod('doTransformField');
    $method->setAccessible(TRUE);

    $result = $method->invokeArgs($this->plugin, ['old_field', $record]);

    $expected = new DatasetData([
      'new_field' => 'value1',
      'another_field' => 'value2',
    ]);

    $this->assertEquals($expected, $result);
  }

  /**
   * Tests when no mapping is configured.
   *
   * @covers ::doTransformField
   */
  public function testNoMappingConfigured(): void {
    $this->plugin = $this->getMockBuilder(RemapFieldName::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['defaultConfiguration'])
      ->getMock();

    $this->plugin->setConfiguration([]);

    $record = new DatasetData([
      'old_field' => 'value1',
      'another_field' => 'value2',
    ]);

    $reflection = new \ReflectionClass(RemapFieldName::class);
    $method = $reflection->getMethod('doTransformField');
    $method->setAccessible(TRUE);

    $result = $method->invokeArgs($this->plugin, ['old_field', $record]);

    $expected = new DatasetData([
      'old_field' => 'value1',
      'another_field' => 'value2',
    ]);

    $this->assertEquals($expected, $result);
  }

  /**
   * Tests when the field to be remapped does not exist in the record.
   *
   * @covers ::doTransformField
   */
  public function testFieldDoesNotExistInRecord(): void {
    $this->plugin = $this->getMockBuilder(RemapFieldName::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['defaultConfiguration'])
      ->getMock();

    $this->plugin->setConfiguration([
      'as' => 'new_field',
    ]);

    $record = new DatasetData([
      'another_field' => 'value2',
    ]);

    $reflection = new \ReflectionClass(RemapFieldName::class);
    $method = $reflection->getMethod('doTransformField');
    $method->setAccessible(TRUE);

    $result = $method->invokeArgs($this->plugin, ['some_field', $record]);

    $expected = new DatasetData([
      'another_field' => 'value2',
    ]);

    $this->assertEquals($expected, $result);
  }

}
