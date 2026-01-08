<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\Component\Utility\Random;
use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin that remaps a field key in a dataset record.
 *
 * This plugin takes the value of a specified field and moves it to a new key
 * in the record, as defined by the configuration. The original field is removed
 * after remapping. If no target key is provided, a random name is generated.
 *
 * Available configuration keys:
 * - as (string): The target field name to which the value should be moved.
 *   If not provided, a random name will be generated.
 *
 * Examples:
 *
 * @code
 * field:
 *   old_field:
 *   - plugin: remap_field_name
 *     as: 'new_field'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'remap_field_name',
  fields: TRUE,
)]
class RemapFieldName extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'as' => (new Random())->name(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $record = parent::doTransformField($field_name, $record);

    if (empty($this->configuration['as'])) {
      return $record;
    }

    $as = $this->configuration['as'];

    if (isset($record[$field_name])) {
      $record[$as] = $record[$field_name];
      unset($record[$field_name]);
    }

    return $record;
  }

}
