<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Exception\TransformSkipRecordException;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Skips records that don't have a specified field or have empty values.
 *
 * This plugin checks if a specified field exists in the dataset record.
 * If the field doesn't exist or is empty (depending on configuration),
 * the record is skipped. Supports nested field names using dot notation.
 *
 * Available configuration keys:
 * - field (string): The field to check for existence. Supports nested fields
 *   using dot notation (e.g., 'rendered.fi', 'data.meta.title').
 * - skip_empty (bool): If TRUE (default), the record will be skipped if the
 *   field is empty. If FALSE, only missing fields will cause skipping.
 *
 * Examples:
 *
 * @code
 * field:
 *   url:
 *   - plugin: skip_missing_field
 *     field: 'id'
 *     skip_empty: TRUE
 *   - plugin: skip_missing_field
 *     field: 'rendered.fi'
 *     skip_empty: TRUE
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'skip_missing_field',
  records: TRUE,
)]
class SkipMissingField extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'field' => '',
      'skip_empty' => TRUE,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @throws \Drupal\data_pipelines\Exception\TransformSkipRecordException
   */
  protected function doTransformRecord(DatasetData $record): DatasetData {
    $record = parent::doTransformRecord($record);

    $field = $this->configuration['field'] ?? '';
    $skip_empty = $this->configuration['skip_empty'] ?? TRUE;

    if (!empty($field)) {
      // Check if nested field exists and get its value.
      $field_exists = $this->fieldExists($record, $field);
      $field_value = $this->getFieldValue($record, $field);

      // Skip if field doesn't exist.
      if (!$field_exists) {
        throw new TransformSkipRecordException("Record skipped: field '{$field}' does not exist");
      }

      // Skip if field is empty (if configured to do so).
      if ($skip_empty && $this->isFieldEmpty($field_value)) {
        throw new TransformSkipRecordException("Record skipped: field '{$field}' is empty");
      }
    }

    return $record;
  }

  /**
   * Checks if a field exists in the record, supporting nested field names.
   *
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The record to check.
   * @param string $field_path
   *   The field path (supports dot notation for nested fields).
   *
   * @return bool
   *   TRUE if the field exists, FALSE otherwise.
   */
  protected function fieldExists(DatasetData $record, string $field_path): bool {
    $path_parts = explode('.', $field_path);
    $current = $record;

    foreach ($path_parts as $part) {
      if (!is_array($current) && !($current instanceof \ArrayAccess)) {
        return FALSE;
      }

      // For DatasetData objects, use getArrayCopy() to get the underlying array
      // and then use array_key_exists() to properly check for NULL values.
      if ($current instanceof DatasetData) {
        $array_copy = $current->getArrayCopy();
        if (!array_key_exists($part, $array_copy)) {
          return FALSE;
        }
        $current = $array_copy[$part];
      }
      else {
        if (!array_key_exists($part, $current)) {
          return FALSE;
        }
        $current = $current[$part];
      }
    }

    return TRUE;
  }

  /**
   * Gets the value of a field from the record, supporting nested field names.
   *
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The record to get the value from.
   * @param string $field_path
   *   The field path (supports dot notation for nested fields).
   *
   * @return mixed
   *   The field value or NULL if the field doesn't exist.
   */
  protected function getFieldValue(DatasetData $record, string $field_path) {
    $path_parts = explode('.', $field_path);
    $current = $record;

    foreach ($path_parts as $part) {
      if (!is_array($current) && !($current instanceof \ArrayAccess)) {
        return NULL;
      }

      // For DatasetData objects, use getArrayCopy() to get the underlying array
      // and then use array_key_exists() to properly check for NULL values.
      if ($current instanceof DatasetData) {
        $array_copy = $current->getArrayCopy();
        if (!array_key_exists($part, $array_copy)) {
          return NULL;
        }
        $current = $array_copy[$part];
      }
      else {
        if (!array_key_exists($part, $current)) {
          return NULL;
        }
        $current = $current[$part];
      }
    }

    return $current;
  }

  /**
   * Checks if a field value is considered empty.
   *
   * This method properly handles the empty check without treating 0 and FALSE
   * as empty values, unlike PHP's empty() function.
   *
   * @param mixed $value
   *   The value to check.
   *
   * @return bool
   *   TRUE if the value is considered empty, FALSE otherwise.
   */
  protected function isFieldEmpty($value): bool {
    // NULL is considered empty.
    if ($value === NULL) {
      return TRUE;
    }

    // Empty string is considered empty.
    if ($value === '') {
      return TRUE;
    }

    // Empty array is considered empty.
    if (is_array($value) && empty($value)) {
      return TRUE;
    }

    // 0 and FALSE are NOT considered empty for this plugin.
    return FALSE;
  }

}
