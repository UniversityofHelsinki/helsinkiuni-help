<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Exception\TransformSkipRecordException;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Skips a record based on regex pattern matching of a field's value.
 *
 * This plugin checks the value of a specified field in the dataset record.
 * If the value matches any of the provided regex patterns, or does not match
 * any (depending on configuration), the record is skipped.
 *
 * Available configuration keys:
 * - field (string): The field to check for pattern matches.
 * - patterns (array): An array of regex patterns to match against the value.
 * - skip_when_no_matches (bool):
 *     - If FALSE (default), the record will be skipped if the value matches
 *       any of the patterns.
 *     - If TRUE, the record will be skipped if the value does not match any
 *       of the patterns.
 *
 * Examples:
 *
 * @code
 * field:
 *   url:
 *   - plugin: skip_pattern
 *     field: 'url'
 *     skip_when_no_matches: TRUE
 *     patterns:
 *       - '#/some-category/#'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'skip_pattern',
  records: TRUE,
)]
class SkipPattern extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'field' => '',
      'patterns' => [],
      'skip_when_no_matches' => FALSE,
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
    $patterns = $this->configuration['patterns'] ?? [];

    if (!empty($field) && !empty($patterns) && $record->offsetExists($field)) {
      $value = (string) $record[$field];
      $hits = FALSE;

      // Check if the value matches any of the regex patterns.
      foreach ($patterns as $pattern) {
        if (preg_match($pattern, $value)) {
          $hits = TRUE;
        }
      }

      // Skip record if any of the patterns matched.
      if ($hits && !$this->configuration['skip_when_no_matches']) {
        throw new TransformSkipRecordException('Record skipped with value: ' . $value . ' in field: ' . $field);
      }

      // Skip record if none of the patterns matched.
      if (!$hits && $this->configuration['skip_when_no_matches']) {
        throw new TransformSkipRecordException('Record skipped with value: ' . $value . ' in field: ' . $field);
      }
    }

    return $record;
  }

}
