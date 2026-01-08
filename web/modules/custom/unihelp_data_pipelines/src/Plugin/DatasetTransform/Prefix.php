<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin that prefixes a string pattern to a field's value.
 *
 * This plugin takes the value of a specified field in a dataset record and
 * prepends a configurable string pattern to it. The pattern can include
 * placeholders for other field values, which will be replaced dynamically
 * using the record's data.
 *
 * Available configuration keys:
 * - prefix_pattern (string): The pattern to prepend to the field value. You
 *   can use placeholders in curly braces (e.g., {field_name}) to insert values
 *   from other fields in the record.
 *
 * Examples:
 *
 * @code
 * field:
 *   url:
 *   - plugin: prefix
 *     prefix_pattern: 'https://{field_myfield}/subpath'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'prefix',
  fields: TRUE,
)]
class Prefix extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'prefix_pattern' => '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $record = parent::doTransformField($field_name, $record);

    if ($record->offsetExists($field_name)) {
      $prefix = $this->configuration['prefix_pattern'];

      $prefix = $this->replaceFieldPatternWithValues($prefix, $record);

      $value = $record[$field_name];

      // Convert value to string if it's not already.
      if (!is_string($value)) {
        $value = (string) $value;
      }

      $record[$field_name] = $prefix . $value;
    }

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
  protected function replaceFieldPatternWithValues(string $pattern, DatasetData $record) {
    // phpcs:ignore
    return preg_replace_callback('/\{([^}]*)\}/', function ($matches) use ($record) {
      // Get the record key from the matched patterns.
      $key = $matches[1];

      // Return the record field's value if it exists.
      return $record[$key] ?? $matches[0];
    }, $pattern);
  }

}
