<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\Component\Utility\NestedArray;
use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin that transforms a list of items by reducing item fields.
 *
 * This plugin takes a field containing a list (array) of items and extracts
 * only the specified fields from each item. Nested fields can be targeted using
 * dot-separated paths. The result is a list of reduced items containing only
 * the requested fields.
 *
 * Available configuration keys:
 * - fields (array): List of field names or dot-separated paths to extract from
 *   each item in the list (e.g., ['id', 'parent.child.key']).
 *
 * Examples:
 *
 * @code
 * field:
 *   items:
 *   - plugin: reduce_list_fields
 *     fields:
 *       - 'id'
 *       - 'parent.child.key'
 * @endcode
 *
 * Example usage with fields that are arrays of items:
 *
 * @code
 * field:
 *   items:
 *   - plugin: reduce_list_fields
 *     fields:
 *       - 'id'
 *       - 'parent.children'
 *         - 'name'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'reduce_list_fields',
  fields: TRUE,
)]
class ReduceListFields extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'fields' => [],
    ];
  }

  /**
   * Reduces the given sub-fields and extract only the specified fields.
   *
   * @param array $sub_fields
   *   The sub-fields to reduce fields from.
   * @param array $fields_to_reduce
   *   The fields to reduce.
   *
   * @return array
   *   The reduced fields.
   */
  protected function reduceFields(array $sub_fields, array $fields_to_reduce): array {
    $reduced_fields = [];

    foreach ($fields_to_reduce as $field) {
      $_field_is_array = FALSE;
      $_fields_to_reduce = [];

      // Handle fields specified as arrays that needs to be reduced further.
      if (is_array($field)) {
        $_field_is_array = TRUE;
        $_field_name = key($field);
        $_fields_to_reduce = $field[$_field_name];
        $field = $_field_name;
      }

      $field_fragments = explode('.', $field);

      // Extract value from field with nested path.
      if (count($field_fragments) > 1) {
        if (!NestedArray::keyExists($sub_fields, $field_fragments)) {
          continue;
        }

        $_key = $field_fragments[0];
        $_value = NestedArray::getValue($sub_fields, $field_fragments);
      }
      // Extract value from simple field.
      else {
        if (!isset($sub_fields[$field])) {
          continue;
        }

        $_key = $field;
        $_value = $sub_fields[$field];
      }

      // Handle the reducing of field items if it's an array.
      if (is_array($_value) && $_field_is_array) {
        if (!empty($_value) && array_is_list($_value)) {
          $reduced_fields[$_key] = $this->reduceArrayFieldItems($_value, $_fields_to_reduce);
        }
      }
      // Normal field, just assign the value.
      else {
        $reduced_fields[$_key] = $_value;
      }
    }

    return $reduced_fields;
  }

  /**
   * Reduces each item in a field that contains an array list.
   *
   * @param array $items
   *   The array field items.
   * @param array $fields_to_reduce
   *   The fields to reduce.
   *
   * @return array
   *   The reduced array field items.
   */
  protected function reduceArrayFieldItems(array $items, array $fields_to_reduce): array {
    $reduced_fields = [];

    foreach ($items as $item) {
      $reduced_fields[] = $this->reduceFields($item, array_values($fields_to_reduce));
    }

    return $reduced_fields;
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $record = parent::doTransformField($field_name, $record);

    $fields_to_reduce = $this->configuration['fields'];

    // Check if the field we want to transform exists.
    if (!$record->offsetExists($field_name)) {
      return $record;
    }

    // Check if there are fields to extract.
    if (!$fields_to_reduce) {
      return $record;
    }

    // Check if the field is a list.
    if (!array_is_list($record[$field_name])) {
      return $record;
    }

    $reduced_items = [];

    // Process each sub-field item and reduce its fields.
    foreach ($record[$field_name] as $sub_fields) {
      $reduced_items[] = $this->reduceFields($sub_fields, $fields_to_reduce);
    }

    $record[$field_name] = $reduced_items;

    return $record;
  }

}
