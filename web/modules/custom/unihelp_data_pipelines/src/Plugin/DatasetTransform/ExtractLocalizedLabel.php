<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin that extracts localized labels from structured data.
 *
 * This plugin processes fields containing arrays of objects with localized
 * labels, extracting only the labels for a specified language. Each object
 * in the array is expected to contain language-specific keys (e.g., 'fi',
 * 'sv', 'en') along with other metadata like 'id'.
 *
 * The plugin transforms arrays of structured objects into simple arrays of
 * localized strings, making them suitable for search indexing or display.
 *
 * Available configuration keys:
 * - language (string): The language code to extract (e.g., 'fi', 'sv', 'en').
 *   Required. If not specified, the field will be left unchanged.
 * - fallback_language (string): Optional fallback language code to use if
 *   the primary language is not available in an item. If not specified,
 *   items without the primary language will be skipped.
 *
 * Input structure example:
 * @code
 * "educational_theme": [
 *   {
 *     "id": "taxonomy_term:846",
 *     "fi": "Matematiikka ja tietojenkäsittely",
 *     "sv": "Matematik, statistik och datavetenskap",
 *     "en": "Mathematics, statistics and computer sciences"
 *   },
 *   {
 *     "id": "taxonomy_term:844",
 *     "fi": "Luonnontieteet",
 *     "sv": "Naturvetenskap",
 *     "en": "Natural sciences"
 *   }
 * ]
 * @endcode
 *
 * Output after transformation (with language: 'fi'):
 * @code
 * "educational_theme": [
 *   "Matematiikka ja tietojenkäsittely",
 *   "Luonnontieteet"
 * ]
 * @endcode
 *
 * Usage examples:
 *
 * @code
 * # Example 1: Extract Finnish labels only
 * field:
 *   educational_theme:
 *     - plugin: extract_localized_label
 *       language: 'fi'
 * @endcode
 *
 * @code
 * # Example 2: Extract Swedish labels with English fallback
 * field:
 *   educational_theme:
 *     - plugin: extract_localized_label
 *       language: 'sv'
 *       fallback_language: 'en'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'extract_localized_label',
  fields: TRUE,
)]
class ExtractLocalizedLabel extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'language' => NULL,
      'fallback_language' => NULL,
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $record = parent::doTransformField($field_name, $record);

    // If language is not configured, skip transformation.
    if (empty($this->configuration['language'])) {
      $this->logger->warning('ExtractLocalizedLabel: No language configured for field @field', [
        '@field' => $field_name,
      ]);
      return $record;
    }

    $language = $this->configuration['language'];
    $fallback_language = $this->configuration['fallback_language'] ?? NULL;

    // If the field doesn't exist or is not an array, skip transformation.
    if (!isset($record[$field_name]) || !is_array($record[$field_name])) {
      return $record;
    }

    $field_value = $record[$field_name];
    $localized_labels = [];

    // Process each item in the array.
    foreach ($field_value as $item) {
      // Skip non-array items.
      if (!is_array($item)) {
        continue;
      }

      // Extract the label for the specified language.
      if (isset($item[$language]) && !empty($item[$language])) {
        $localized_labels[] = $item[$language];
      }
      // Use fallback language if primary language is not available.
      elseif ($fallback_language && isset($item[$fallback_language]) && !empty($item[$fallback_language])) {
        $localized_labels[] = $item[$fallback_language];
        $this->logger->debug('ExtractLocalizedLabel: Used fallback language @fallback for field @field (id: @id)', [
          '@fallback' => $fallback_language,
          '@field' => $field_name,
          '@id' => $item['id'] ?? 'unknown',
        ]);
      }
      else {
        // Log when neither primary nor fallback language is available.
        $this->logger->debug('ExtractLocalizedLabel: No label found for language @lang in field @field (id: @id)', [
          '@lang' => $language,
          '@field' => $field_name,
          '@id' => $item['id'] ?? 'unknown',
        ]);
      }
    }

    // Update the field with the extracted localized labels.
    $record[$field_name] = $localized_labels;

    return $record;
  }

}
