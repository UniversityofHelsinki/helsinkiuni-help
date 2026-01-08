<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipMissingField;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;
use Drupal\data_pipelines\Exception\TransformSkipRecordException;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * @file
 * Unit tests for the SkipMissingField dataset transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * SkipMissingField plugin, which is responsible for skipping records when a
 * configured field is missing or empty.
 *
 * Covered scenarios:
 * - Skips records if the specified field does not exist.
 * - Skips records if the specified field is empty (when skip_empty is TRUE).
 * - Does not skip records if the field exists and has a value.
 * - Does not skip records if the field exists but is empty when skip_empty is
 *   FALSE.
 *
 * Purpose:
 * These tests guard against regressions in record skipping logic. Since the
 * plugin can prevent records from being processed, any unnoticed change could
 * result in data loss or incorrect filtering.
 *
 * @group unihelp_data_pipelines
 */
/**
 * Tests for the SkipMissingField transform plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipMissingField
 */
class SkipMissingFieldTest extends UnitTestCase {

  /**
   * Logger channel.
   *
   * @var \Drupal\Core\Logger\LoggerChannelInterface
   */
  protected $logger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->logger = $this->createMock(LoggerChannelInterface::class);
  }

  /**
   * Tests that records with missing field are skipped.
   */
  public function testSkipRecordWithMissingField() {
    $plugin = new SkipMissingField(
      ['field' => 'id'],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['name' => 'test']);

    $this->expectException(TransformSkipRecordException::class);
    $this->expectExceptionMessage("Record skipped: field 'id' does not exist");

    $this->callDoTransformRecord($plugin, $record);
  }

  /**
   * Tests that records with empty field are skipped when skip_empty is TRUE.
   */
  public function testSkipRecordWithEmptyField() {
    $plugin = new SkipMissingField(
      ['field' => 'id', 'skip_empty' => TRUE],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['id' => '']);

    $this->expectException(TransformSkipRecordException::class);
    $this->expectExceptionMessage("Record skipped: field 'id' is empty");

    $this->callDoTransformRecord($plugin, $record);
  }

  /**
   * Tests records with empty field are not skipped when skip_empty is FALSE.
   */
  public function testDoNotSkipRecordWithEmptyFieldWhenSkipEmptyIsFalse(): void {
    $plugin = new SkipMissingField(
      ['field' => 'id', 'skip_empty' => FALSE],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['id' => '']);

    $result = $this->callDoTransformRecord($plugin, $record);
    $this->assertEquals($record, $result);
  }

  /**
   * Tests that records with valid field are not skipped.
   */
  public function testDoNotSkipRecordWithValidField() {
    $plugin = new SkipMissingField(
      ['field' => 'id'],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['id' => '123', 'name' => 'test']);

    $result = $this->callDoTransformRecord($plugin, $record);
    $this->assertEquals($record, $result);
  }

  /**
   * Tests that records are not skipped when no field is configured.
   */
  public function testDoNotSkipRecordWhenNoFieldConfigured() {
    $plugin = new SkipMissingField(
      [],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['name' => 'test']);

    $result = $this->callDoTransformRecord($plugin, $record);
    $this->assertEquals($record, $result);
  }

  /**
   * Tests records with null field values are skipped when skip_empty is TRUE.
   */
  public function testSkipRecordWithNullField() {
    $plugin = new SkipMissingField(
      ['field' => 'id', 'skip_empty' => TRUE],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['id' => NULL]);

    $this->expectException(TransformSkipRecordException::class);
    $this->expectExceptionMessage("Record skipped: field 'id' is empty");

    $this->callDoTransformRecord($plugin, $record);
  }

  /**
   * Tests that records with zero field values are not skipped.
   */
  public function testDoNotSkipRecordWithZeroField(): void {
    $plugin = new SkipMissingField(
      ['field' => 'id', 'skip_empty' => TRUE],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['id' => 0]);

    $result = $this->callDoTransformRecord($plugin, $record);
    $this->assertEquals($record, $result);
  }

  /**
   * Tests that records with false field values are not skipped.
   */
  public function testDoNotSkipRecordWithFalseField() {
    $plugin = new SkipMissingField(
      ['field' => 'id', 'skip_empty' => TRUE],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['id' => FALSE]);

    $result = $this->callDoTransformRecord($plugin, $record);
    $this->assertEquals($record, $result);
  }

  /**
   * Tests that records with missing nested field are skipped.
   */
  public function testSkipRecordWithMissingNestedField() {
    $plugin = new SkipMissingField(
      ['field' => 'rendered.fi'],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['rendered' => ['en' => 'content']]);

    $this->expectException(TransformSkipRecordException::class);
    $this->expectExceptionMessage("Record skipped: field 'rendered.fi' does not exist");

    $this->callDoTransformRecord($plugin, $record);
  }

  /**
   * Tests that records with valid nested field are not skipped.
   */
  public function testDoNotSkipRecordWithValidNestedField() {
    $plugin = new SkipMissingField(
      ['field' => 'rendered.fi'],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['rendered' => ['fi' => 'sisältö', 'en' => 'content']]);

    $result = $this->callDoTransformRecord($plugin, $record);
    $this->assertEquals($record, $result);
  }

  /**
   * Tests that empty nested field are skipped when skip_empty is TRUE.
   */
  public function testSkipRecordWithEmptyNestedField() {
    $plugin = new SkipMissingField(
      ['field' => 'rendered.fi', 'skip_empty' => TRUE],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['rendered' => ['fi' => '', 'en' => 'content']]);

    $this->expectException(TransformSkipRecordException::class);
    $this->expectExceptionMessage("Record skipped: field 'rendered.fi' is empty");

    $this->callDoTransformRecord($plugin, $record);
  }

  /**
   * Tests with empty nested field are not skipped when skip_empty is FALSE.
   */
  public function testDoNotSkipRecordWithEmptyNestedFieldWhenSkipEmptyIsFalse(): void {
    $plugin = new SkipMissingField(
      ['field' => 'rendered.fi', 'skip_empty' => FALSE],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData(['rendered' => ['fi' => '', 'en' => 'content']]);

    $result = $this->callDoTransformRecord($plugin, $record);
    $this->assertEquals($record, $result);
  }

  /**
   * Tests that records with deeply nested field are handled correctly.
   */
  public function testDoNotSkipRecordWithDeeplyNestedField() {
    $plugin = new SkipMissingField(
      ['field' => 'data.meta.title'],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData([
      'data' => [
        'meta' => [
          'title' => 'Test Title',
          'description' => 'Test Description',
        ],
      ],
    ]);

    $result = $this->callDoTransformRecord($plugin, $record);
    $this->assertEquals($record, $result);
  }

  /**
   * Tests that records with missing intermediate nested field are skipped.
   */
  public function testSkipRecordWithMissingIntermediateNestedField() {
    $plugin = new SkipMissingField(
      ['field' => 'data.meta.title'],
      'skip_missing_field',
      [],
      $this->logger
    );

    $record = new DatasetData([
      'data' => [
        'other' => 'value',
      ],
    ]);

    $this->expectException(TransformSkipRecordException::class);
    $this->expectExceptionMessage("Record skipped: field 'data.meta.title' does not exist");

    $this->callDoTransformRecord($plugin, $record);
  }

  /**
   * Helper method to call the protected doTransformRecord method.
   *
   * @param \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipMissingField $plugin
   *   The plugin instance.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The record to transform.
   *
   * @return \Drupal\data_pipelines\DatasetData
   *   The transformed record.
   */
  private function callDoTransformRecord(SkipMissingField $plugin, DatasetData $record): DatasetData {
    $reflection = new \ReflectionClass($plugin);
    $method = $reflection->getMethod('doTransformRecord');
    $method->setAccessible(TRUE);
    return $method->invoke($plugin, $record);
  }

}
