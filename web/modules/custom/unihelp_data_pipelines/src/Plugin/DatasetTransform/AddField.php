<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin that adds a new field to a dataset record.
 *
 * This plugin adds a new field with a specified name and value to each record
 * in the dataset. The value can be a static string or include placeholders
 * for other field values, which will be replaced dynamically using the
 * record's data.
 *
 * Available configuration keys:
 * - field_name (string): The name of the new field to add to the record.
 * - value (mixed): The value to assign to the new field. Can be a string,
 *   number, boolean, or array. String values can include placeholders in
 *   curly braces (e.g., {field_name}) to insert values from other fields
 *   in the record.
 *
 * Examples:
 *
 * @code
 * # Example 1: Add a static field
 * transforms:
 *   record:
 *     - plugin: add_field
 *       field_name: 'status'
 *       value: 'published'
 * @endcode
 *
 * @code
 * # Example 2: Add a field with dynamic value using placeholders
 * transforms:
 *   record:
 *     - plugin: add_field
 *       field_name: 'full_url'
 *       value: 'https://example.com/{path}'
 * @endcode
 *
 * @code
 * # Example 3: Add a computed field combining multiple values
 * transforms:
 *   record:
 *     - plugin: add_field
 *       field_name: 'display_name'
 *       value: '{title} - {category}'
 * @endcode
 *
 * @code
 * # Example 4: Add a field with non-string value
 * transforms:
 *   record:
 *     - plugin: add_field
 *       field_name: 'weight'
 *       value: 10
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'add_field',
  records: TRUE,
)]
class AddField extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'field_name' => '',
      'value' => '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformRecord(DatasetData $record): DatasetData {
    $record = parent::doTransformRecord($record);

    $field_name = $this->configuration['field_name'];
    $value = $this->configuration['value'];

    // Skip if no field name is provided.
    if (empty($field_name)) {
      return $record;
    }

    // If the value is a string, process any field placeholders.
    if (is_string($value)) {
      $value = $this->replaceFieldPatternWithValues($value, $record);
    }

    // Add the new field to the record.
    $record[$field_name] = $value;

    return $record;
  }

  /**
   * Processes patterns in a string and replaces placeholders with field values.
   *
   * This method takes a pattern string containing placeholders for fields and
   * replaces each placeholder with the corresponding value from the provided
   * DatasetData record.
   *
   * @param string $pattern
   *   The pattern string containing field placeholders to be replaced.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The current record containing field values.
   *
   * @return string
   *   The processed string with field values inserted in place of placeholders.
   */
  protected function replaceFieldPatternWithValues(string $pattern, DatasetData $record): string {
    // phpcs:ignore
    return preg_replace_callback('/\{([^}]*)\}/', function ($matches) use ($record) {
      // Get the record key from the matched patterns.
      $key = $matches[1];

      // Return the record field's value if it exists, otherwise keep
      // placeholder.
      return $record[$key] ?? $matches[0];
    }, $pattern);
  }

}
