<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\Component\Utility\NestedArray;
use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin that keeps only whitelisted fields in a dataset record.
 *
 * This plugin filters record fields by keeping only those specified in the
 * 'fields' configuration array. All other fields present in the record will
 * be removed. This is useful when you want to ensure only specific fields
 * are sent to the destination (e.g., Elasticsearch) without carrying over
 * unnecessary data from the source.
 *
 * IMPORTANT: Record transforms run BEFORE field transforms in the pipeline
 * execution order. This means:
 * - If placed in 'record' transforms, you must use ORIGINAL field names
 *   (before any remap_field_name transforms are applied)
 * - The whitelist happens before field-level transformations like reduce,
 *   remap_field_name, strip_html, etc.
 * - Place this at the BEGINNING of record transforms to remove unwanted
 *   fields early, or at the END to keep fields after other record transforms
 *
 * NESTED FIELD SUPPORT:
 * - Supports dot notation for nested fields (e.g., 'title.fi', 'body.en')
 * - When whitelisting nested fields, only specified nested values are kept
 * - Example: whitelisting 'title.fi' keeps title.fi but removes title.sv,
 *   title.en, etc.
 * - You can mix top-level and nested field paths in the same whitelist
 *
 * Available configuration keys:
 * - fields (array): List of field names to keep in the record. All other
 *   fields will be removed. Use the field names as they exist at the point
 *   where this transform is executed. Supports dot notation for nested fields.
 *
 * Examples:
 *
 * @code
 * # Example 1: Keep only specific source fields (original names)
 * transforms:
 *   record:
 *     - plugin: whitelist_fields
 *       fields:
 *         - id       # Original field name
 *         - title
 *         - body
 *         - rendered
 *         - url
 *         - langcode
 *   field:
 *     id:
 *       - plugin: remap_field_name
 *         as: '_id'   # This happens AFTER the whitelist
 * @endcode
 *
 * @code
 * # Example 2: Whitelist nested fields with dot notation
 * transforms:
 *   record:
 *     - plugin: whitelist_fields
 *       fields:
 *         - id
 *         - title.fi    # Keep only Finnish title
 *         - body.fi     # Keep only Finnish body
 *         - url
 * # Result: if source has title.fi, title.sv, title.en, only title.fi remains
 * @endcode
 *
 * @code
 * # Example 3: Mix top-level and nested fields
 * transforms:
 *   record:
 *     - plugin: whitelist_fields
 *       fields:
 *         - id
 *         - title.fi
 *         - body.fi
 *         - rendered     # Keep entire rendered field (all nested values)
 *         - langcode
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'whitelist_fields',
  records: TRUE,
)]
class WhitelistFields extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'fields' => [],
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformRecord(DatasetData $record): DatasetData {
    $record = parent::doTransformRecord($record);

    // If no fields are specified, return the record as-is.
    if (empty($this->configuration['fields'])) {
      return $record;
    }

    $whitelisted_fields = $this->configuration['fields'];

    // Separate top-level fields from nested fields.
    $top_level_fields = [];
    $nested_fields = [];
    foreach ($whitelisted_fields as $field_path) {
      if (strpos($field_path, '.') !== FALSE) {
        // This is a nested field like 'title.fi'.
        $parts = explode('.', $field_path, 2);
        $parent = $parts[0];
        $nested_fields[$parent][] = $field_path;
      }
      else {
        // This is a top-level field.
        $top_level_fields[] = $field_path;
      }
    }

    // Get all current field names in the record.
    $current_fields = array_keys($record->getArrayCopy());

    // Process each field in the record.
    foreach ($current_fields as $field_name) {
      // Check if this field should be kept entirely (top-level whitelist).
      if (in_array($field_name, $top_level_fields, TRUE)) {
        continue;
      }

      // Check if this field has nested whitelisted fields.
      if (isset($nested_fields[$field_name])) {
        if (is_array($record[$field_name])) {
          // Filter nested structure to keep only whitelisted nested fields.
          $filtered_value = $this->filterNestedFields(
            $record[$field_name],
            $nested_fields[$field_name],
            $field_name
          );
          $record[$field_name] = $filtered_value;
        }
        else {
          // Field is not an array but has nested whitelisted fields,
          // set to empty array.
          $record[$field_name] = [];
        }
        continue;
      }

      // This field is not whitelisted, remove it.
      unset($record[$field_name]);
    }

    return $record;
  }

  /**
   * Filters nested fields to keep only whitelisted paths.
   *
   * @param array $field_value
   *   The nested array structure to filter.
   * @param array $whitelisted_paths
   *   Array of whitelisted paths (e.g., ['title.fi', 'title.sv']).
   * @param string $parent_field
   *   The parent field name.
   *
   * @return array
   *   The filtered nested array structure.
   */
  protected function filterNestedFields(array $field_value, array $whitelisted_paths, string $parent_field): array {
    $result = [];

    foreach ($whitelisted_paths as $path) {
      // Remove the parent field prefix to get the nested path.
      $nested_path = substr($path, strlen($parent_field) + 1);
      $keys = explode('.', $nested_path);

      // Check if this nested path exists in the field value.
      if (NestedArray::keyExists($field_value, $keys)) {
        $value = NestedArray::getValue($field_value, $keys);
        // Set the value in the result using the same nested path.
        NestedArray::setValue($result, $keys, $value);
      }
    }

    return $result;
  }

}
