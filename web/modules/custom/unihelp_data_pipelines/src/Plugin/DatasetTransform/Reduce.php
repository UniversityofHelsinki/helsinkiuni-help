<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\Component\Utility\NestedArray;
use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin that reduces a field to a single value from a nested array.
 *
 * This plugin takes the value of a specified field in a dataset record and
 * extracts a single value from a nested array structure using a dot-separated
 * key path. The extracted value replaces the original field value.
 *
 * Available configuration keys:
 * - field (string): Dot-separated path to the value to extract from the field's
 *   nested array (e.g., 'parent.child.key').
 * - fallback_value (mixed): Force a fallback value to set if the field
 *   cannot be reduced.
 *
 * Examples:
 *
 * @code
 * field:
 *   data:
 *   - plugin: reduce
 *     field: 'parent.child.key'
 * @endcode
 *
 * @code
 * field:
 *   data:
 *   - plugin: reduce
 *     field: 'parent'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'reduce',
  fields: TRUE,
)]
class Reduce extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'field' => '',
      'fallback_value' => FALSE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $field = $this->configuration['field'];

    if (!$field) {
      return $record;
    }

    $record = parent::doTransformField($field_name, $record);

    if ($record->offsetExists($field_name)) {
      $field_value = $record[$field_name];

      // Extract the parent keys.
      $keys = explode('.', $field);

      // Reduce nested array to a single value.
      if (is_array($field_value) && NestedArray::keyExists($field_value, $keys)) {
        $record[$field_name] = NestedArray::getValue($field_value, $keys);
      }
      else {
        if ($this->configuration['fallback_value'] !== FALSE) {
          $record[$field_name] = $this->configuration['fallback_value'];
        }
      }
    }

    return $record;
  }

}
