<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin that generates embedding chunks from field values.
 *
 * This plugin takes specified text fields from a dataset record, generates
 * embedding chunks from the field values, and adds them to the record.
 *
 * The embedding vectors are generated on the dataset destination pipeline.
 *
 * Available configuration keys:
 * - fields (array): List of field names to extract the input text which would
 *   be used for embeddings.
 * - context_fields (array, optional): List of field names from the record to
 *   extract context values from. Field values can be strings or arrays of
 *   strings. Arrays are flattened and their string values are extracted.
 *   Values are concatenated with " | " separator.
 * - context_nested_fields (array, optional): List of nested field paths using
 *   dot notation (e.g., 'field_paragraph.title') to extract context values
 *   from. Only string and array values are accepted.
 *   Arrays are flattened and their string values are extracted.
 *   The extracted string values are concatenated with " | " separator.
 * - context_cleanup (bool, optional): Whether to clean context parts before
 *   concatenation. Defaults to FALSE.
 *   When enabled, duplicate context values are removed and frontpage mentions
 *   ("Home", "Startsida", "Etusivu") are filtered out to avoid redundancy.
 *
 *   When both context_fields and context_nested_fields are configured, the
 *   context will be: record fields (concatenated) followed by nested field
 *   values (concatenated). The context is prepended to each embedding chunk
 *   as "[context]\n\nchunk".
 *
 * Examples:
 *
 * @code
 * embeddings:
 *   - plugin: generate_embedding_chunks
 *     fields:
 *       - body
 *       - field_somefield
 *     context_fields:
 *       - group_title
 *       - title
 *     context_nested_fields:
 *       - field_article_paragraph.field_paragraph_degree_programme.name
 *       - field_article_paragraph.field_paragraph_title
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'generate_embedding_chunks',
  fields: TRUE,
)]
class GenerateEmbeddingChunks extends TransformPluginBase implements ContainerFactoryPluginInterface {

  /**
   * The AI provider plugin manager that provides methods for loading provider.
   *
   * @var \Drupal\ai\AiProviderPluginManager|null
   */
  protected static $aiProviderPluginManager = NULL;

  /**
   * The text chunker utility from Drupal AI.
   *
   * @var \Drupal\ai\Utility\TextChunker|null
   */
  protected static $chunker = NULL;

  /**
   * Chunk size for text splitting.
   *
   * Aiming for 120-150 words per chunk.
   * Which in Finnish text would 450 tokens.
   * That's roughly 1200 characters.
   * It would be short enough to stay on a single topic and great for precision.
   * Also long enough that the model has context to understand what's going on.
   *
   * @var int
   */
  protected const CHUNK_SIZE = 450;

  /**
   * Chunk overlap size.
   *
   * @var int
   */
  protected const CHUNK_OVERLAP = 60;

  /**
   * {@inheritdoc}
   *
   * @return array
   *   An array of default configuration options.
   *   - fields: (array) Array of target fields to generate embeddings from.
   *   - context_fields: (array) Array of field names to extract context from.
   *   - context_nested_fields: (array) Array of nested field paths for context.
   *   - context_cleanup: (bool) Whether to clean context values (deduplicate
   *     and remove frontpage mentions).
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'fields' => [],
      'context_fields' => [],
      'context_nested_fields' => [],
      'context_cleanup' => FALSE,
    ];
  }

  /**
   * Clean text for embeddings.
   *
   * @param string $text
   *   The text to clean.
   *
   * @return string
   *   The cleaned text.
   */
  public static function cleanText(string $text): string {
    // 1) Decode HTML entities &nbsp;, &amp;, etc.
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // 2) Strip HTML tags.
    $text = strip_tags($text);

    // 3) Remove soft hyphens (U+00AD) and other invisible control chars.
    // Soft hyphen.
    $text = preg_replace('/\x{00AD}/u', '', $text);
    // C0 controls.
    $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text);

    // 4) Normalize all line endings to PHP_EOL.
    $text = preg_replace('/\R/u', PHP_EOL, $text);

    // 5) Collapse repeated spaces/tabs.
    $text = preg_replace('/[ \t]+/u', ' ', $text);

    // 6) Collapse multiple blank lines.
    $text = preg_replace("/\n{3,}/u", PHP_EOL . PHP_EOL, $text);

    // 7) Trim using mb_trim which is available in Symfony Polyfill.
    return mb_trim($text);
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $embeddings = [];
    // Extract record-level context (from context_fields and record-level
    // nested fields).
    $record_context = $this->extractRecordContext($record);

    foreach ($this->configuration['fields'] as $field) {
      if (!$record->offsetExists($field)) {
        continue;
      }

      $field_value = $record->offsetGet($field);

      if (empty($field_value)) {
        continue;
      }

      // Generate embedding chunks for the text field.
      if (is_string($field_value)) {
        $embeddings = array_merge($embeddings, $this->generateTextEmbeddingChunks($field_value, $record_context));
      }
      // Generate embedding chunks for each item in the array field.
      elseif (is_array($field_value)) {
        $field_values = array_values($field_value);
        $embeddings = array_merge($embeddings, $this->generateTextEmbeddingChunksFromArray($field_values, $record_context));
      }
    }

    if (!empty($embeddings)) {
      $record['embeddings'] = $embeddings;
    }

    return $record;
  }

  /**
   * Process an array of text items and generate the embeddings.
   *
   * @param array $items
   *   An array of text items to generate embeddings for.
   * @param string $record_context
   *   Optional record-level context string to prepend to embedding chunks.
   *
   * @return array
   *   An array of embedding items, each containing the text chunk and a
   *   placeholder array for the embedding vector.
   */
  protected function generateTextEmbeddingChunksFromArray(array $items, string $record_context = ''): array {
    $all_embeddings = [];

    foreach ($items as $item) {
      $item_text = '';
      $item_context = $record_context;

      if (is_string($item) && !empty($item)) {
        $item_text = $item;
      }
      elseif (is_array($item)) {
        // If the current item is an array, combine its value.
        $item_text = implode(PHP_EOL, array_filter($item, 'is_string'));

        // Extract context from nested field within this array item.
        $nested_context = $this->extractNestedContextFromItem($item);
        if (!empty($nested_context)) {
          // Combine record context with item-specific nested context.
          $item_context = !empty($record_context) ? $record_context . ' | ' . $nested_context : $nested_context;
        }
      }

      // Only process non-empty text.
      if (!empty($item_text)) {
        $chunks = $this->generateTextEmbeddingChunks($item_text, $item_context);
        $all_embeddings = array_merge($all_embeddings, $chunks);
      }
    }

    return $all_embeddings;
  }

  /**
   * Generates embedding chunks from a text input.
   *
   * @param string $text
   *   The input text for which embeddings will be generated.
   * @param string $context
   *   Optional context string to prepend to embedding chunks.
   *
   * @return array
   *   An array of embedding chunks and placeholder for the embedding vector.
   */
  protected function generateTextEmbeddingChunks(string $text, string $context = ''): array {
    if (!isset(self::$aiProviderPluginManager)) {
      self::$aiProviderPluginManager = \Drupal::service('ai.provider');
    }

    if (!isset(self::$chunker)) {
      self::$chunker = \Drupal::service('ai.text_chunker');
    }

    // Get the default configured embeddings provider.
    [
      'provider_id' => $provider_id,
      'model_id' => $model_id,
    ] = self::$aiProviderPluginManager
      ->getDefaultProviderForOperationType('embeddings');

    self::$chunker->setModel($model_id);

    $clean_text = self::cleanText($text);

    // Generate embedding chunks that would be converted to vectors.
    $chunks = self::$chunker->chunkText($clean_text, self::CHUNK_SIZE, self::CHUNK_OVERLAP);

    $items = [];

    foreach ($chunks as $chunk) {
      // Prepend context to chunk if provided.
      $chunk_text = !empty($context) ? "[$context]\n\n" . $chunk : $chunk;

      $items[] = [
        'text' => $chunk_text,
        // Initialize with empty placeholder for vector, the actual vector
        // would be generated on the dataset destination pipeline.
        'embedding_vector' => [],
      ];
    }

    return $items;
  }

  /**
   * Extracts record-level context from record fields and nested fields.
   *
   * This extracts context from:
   * - Record fields: values are concatenated with " | " separator.
   * - Nested fields at record level: using dot notation
   *   (e.g., 'field_paragraph.title').
   * - Both: record fields first, then nested field values.
   *
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record to extract context from.
   *
   * @return string
   *   The extracted context string, or empty string if no context available.
   */
  protected function extractRecordContext(DatasetData $record): string {
    $context_parts = [];

    // Extract context from record fields.
    if (!empty($this->configuration['context_fields']) && is_array($this->configuration['context_fields'])) {
      foreach ($this->configuration['context_fields'] as $field_name) {
        if ($record->offsetExists($field_name)) {
          $field_value = $record->offsetGet($field_name);
          // Include non-empty string values.
          if (is_string($field_value) && $field_value !== '') {
            $context_parts[] = $field_value;
          }
          // Handle arrays of strings - extract all string values.
          elseif (is_array($field_value)) {
            $string_values = $this->extractStringValuesFromArray($field_value);
            $context_parts = array_merge($context_parts, $string_values);
          }
        }
      }
    }

    // Extract context from nested fields at record level.
    $nested_fields = $this->configuration['context_nested_fields'] ?? [];
    if (!empty($nested_fields) && is_array($nested_fields)) {
      // Convert record to array for NestedArray access.
      $record_array = $record->getArrayCopy();

      foreach ($nested_fields as $nested_field) {
        if (!is_string($nested_field) || empty($nested_field)) {
          continue;
        }

        $field_fragments = explode('.', $nested_field);

        if (NestedArray::keyExists($record_array, $field_fragments)) {
          $nested_value = NestedArray::getValue($record_array, $field_fragments);
          // Only accept string values (skip arrays, handled per-item).
          if (is_string($nested_value) && $nested_value !== '') {
            $context_parts[] = $nested_value;
          }
        }
      }
    }

    // Clean context parts if configured.
    if (!empty($this->configuration['context_cleanup'])) {
      $context_parts = $this->cleanContextParts($context_parts);
    }

    // Join context parts with " | " separator.
    return implode(' | ', $context_parts);
  }

  /**
   * Extracts context from nested fields within an array item.
   *
   * This is used when processing array fields, where each item may have
   * its own nested field values for context.
   *
   * @param array $item
   *   The array item to extract context from.
   *
   * @return string
   *   The extracted context string, or empty string if no context available.
   */
  protected function extractNestedContextFromItem(array $item): string {
    $nested_fields = $this->configuration['context_nested_fields'] ?? [];
    if (empty($nested_fields) || !is_array($nested_fields)) {
      return '';
    }

    $context_parts = [];

    foreach ($nested_fields as $nested_field) {
      if (!is_string($nested_field) || empty($nested_field)) {
        continue;
      }

      $field_fragments = explode('.', $nested_field);

      if (NestedArray::keyExists($item, $field_fragments)) {
        $nested_value = NestedArray::getValue($item, $field_fragments);
        // Handle string values.
        if (is_string($nested_value) && $nested_value !== '') {
          $context_parts[] = $nested_value;
        }
        // Handle array values - extract string values from arrays.
        elseif (is_array($nested_value)) {
          $string_values = $this->extractStringValuesFromArray($nested_value);
          $context_parts = array_merge($context_parts, $string_values);
        }
      }
    }

    // Clean context parts if configured.
    if (!empty($this->configuration['context_cleanup'])) {
      $context_parts = $this->cleanContextParts($context_parts);
    }

    // Join context parts with " | " separator.
    return implode(' | ', $context_parts);
  }

  /**
   * Cleans context parts by removing duplicates and frontpage mentions.
   *
   * @param array $context_parts
   *   Array of context part strings to clean.
   *
   * @return array
   *   Cleaned array of context parts with duplicates and frontpage mentions
   *   removed.
   */
  protected function cleanContextParts(array $context_parts): array {
    // Remove duplicates.
    $context_parts = array_unique($context_parts);

    // Remove frontpage mentions.
    $frontpage_mentions = ['Home', 'Startsida', 'Etusivu'];
    foreach ($context_parts as $key => $part) {
      if (in_array($part, $frontpage_mentions, TRUE)) {
        unset($context_parts[$key]);
      }
    }

    // Re-index array to ensure sequential keys.
    return array_values($context_parts);
  }

  /**
   * Extracts all string values from an array, recursively.
   *
   * @param array $array
   *   The array to extract string values from.
   *
   * @return array
   *   Array of string values found in the array.
   */
  protected function extractStringValuesFromArray(array $array): array {
    $string_values = [];

    foreach ($array as $value) {
      if (is_string($value) && $value !== '') {
        $string_values[] = $value;
      }
      elseif (is_array($value)) {
        // Recursively extract string values from nested arrays.
        $string_values = array_merge($string_values, $this->extractStringValuesFromArray($value));
      }
    }

    return $string_values;
  }

}
