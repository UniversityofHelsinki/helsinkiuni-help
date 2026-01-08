<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;
use Drupal\unihelp_data_pipelines\Utils;

/**
 * Defines a plugin that hashes a field value using a specified algorithm.
 *
 * Plugin takes the value of a specified field in a dataset record,
 * hashes it using the SHA-256 algorithm, and stores the result either in place
 * or under a different field name, depending on configuration.
 *
 * Available configuration keys:
 * - as (string): If provided, the hashed value will be stored in this field
 *   instead of overwriting the original field.
 *
 * Examples:
 *
 * @code
 * field:
 *   url:
 *   - plugin: hash_value
 *     - as: '_id'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'hash_value',
  fields: TRUE,
)]
class HashValue extends TransformPluginBase {

  /**
   * {@inheritdoc}
   *
   * @return array
   *   An array of default configuration options.
   *   - as: (string) Target field for the hashed value; empty string means
   *   overwrite the original field.
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'as' => '',
    ];
  }

  /**
   * Hashes the value of the specified field using SHA-256.
   *
   * If 'as' is set in the plugin configuration, the hashed value is stored in
   * that field; otherwise, it overwrites the original field's value.
   *
   * @param string $field_name
   *   The field to hash.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record being transformed.
   *
   * @return \Drupal\data_pipelines\DatasetData
   *   The transformed record with the hashed value.
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $as = $this->configuration['as'] ?? '';

    $record = parent::doTransformField($field_name, $record);

    if ($record->offsetExists($field_name)) {
      $value = (string) $record[$field_name];

      $hashed_value = Utils::hash($value);

      if (!empty($as)) {
        $record[$as] = $hashed_value;
      }
      else {
        $record[$field_name] = $hashed_value;
      }
    }

    return $record;
  }

}
