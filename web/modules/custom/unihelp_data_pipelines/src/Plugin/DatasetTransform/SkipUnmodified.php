<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Exception\TransformSkipRecordException;
use Drupal\data_pipelines\Transform\TransformPluginBase;
use Drupal\unihelp_data_pipelines\Utils;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;

/**
 * Skips records where a field value has not changed.
 *
 * This plugin compares the current value of a specified field with a
 * previously stored value. If the values are the same, the record is skipped
 * to improve processing efficiency by avoiding unnecessary work on unchanged
 * data.
 *
 * Available configuration keys:
 * - check_field (string): The field to compare and check for changes.
 * - id_field (string): The unique identifier field for the record.
 * - index_name (string): The index name to check the record from.
 * - id_is_hashed (bool): Whether the ID field is hashed. Default is FALSE.
 *
 * Examples:
 *
 * Skip records where the 'updated_at' field hasn't changed:
 * @code
 * field:
 *   data:
 *   - plugin: skip_unmodified
 *     id_field: 'id'
 *     check_field: 'updated_at'
 *     index_name: 'index_fi'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'skip_unmodified',
  records: TRUE,
)]
class SkipUnmodified extends TransformPluginBase {

  /**
   * The elasticsearch client.
   *
   * @var \Elastic\Elasticsearch\Client|null
   */
  protected static $client = NULL;

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'id_field' => '',
      'check_field' => '',
      'index_name' => '',
      'id_is_hashed' => FALSE,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @throws \Drupal\data_pipelines\Exception\TransformSkipRecordException
   */
  protected function doTransformRecord(DatasetData $record): DatasetData {
    $record = parent::doTransformRecord($record);

    $check_field = $this->configuration['check_field'];
    $id_field = $this->configuration['id_field'];

    if (!$record->offsetExists($check_field) || !$record->offsetExists($id_field)) {
      return $record;
    }

    $current_value = $record[$check_field];
    $stored_value = $this->getStoredValue($record);

    // Skip if the current value is the same as the stored value.
    if ($stored_value !== NULL && $current_value == $stored_value) {
      throw new TransformSkipRecordException('Record skipped: field "' . $check_field . '" value unchanged for record with id "' . $record[$id_field] . '"');
    }

    return $record;
  }

  /**
   * Retrieves the stored value for a field in a record from elasticsearch.
   *
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The record to get the stored value for.
   *
   * @return mixed|null
   *   The stored value or NULL if not found.
   */
  protected function getStoredValue(DatasetData $record) {
    $id_value = $record->offsetGet($this->configuration['id_field']);

    if (empty($id_value)) {
      return NULL;
    }

    if (empty($this->configuration['index_name'])) {
      return NULL;
    }

    // The id was hashed from some value when it was indexed.
    if ($this->configuration['id_is_hashed']) {
      $id_value = Utils::hash($id_value);
    }

    try {
      $response = $this->getClient()->get([
        'index' => $this->configuration['index_name'],
        'id' => $id_value,
      ]);
    }
    catch (\Exception $e) {
      // If the document is not found, return NULL.
      return NULL;
    }

    return $response['_source'][$this->configuration['check_field']] ?? NULL;
  }

  /**
   * Gets the Elasticsearch client.
   *
   * @return \Elastic\Elasticsearch\Client
   *   The Elasticsearch client.
   */
  protected function getClient(): Client {
    if (static::$client) {
      return static::$client;
    }

    // Drupal config get elasticsearch url.
    $elasticsearch_url = \Drupal::config('data_pipelines.dataset_destination.elasticsearch')
      ->get('destinationSettings.url');

    static::$client = ClientBuilder::create()
      ->setHosts([$elasticsearch_url])
      ->build();

    return static::$client;
  }

}
