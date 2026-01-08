<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\Component\Utility\Xss;
use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Converts HTML content to plain text or sanitized HTML for a field value.
 *
 * - Removes HTML tags (optionally preserving basic line breaks).
 * - Decodes HTML entities.
 * - Collapses excessive whitespace.
 * - Optional: converts h1-h4 to <b> and keeps <p> tags and inline
 *   formatting tags (sanitized).
 *
 * Configuration:
 * - preserve_line_breaks (bool): When TRUE, converts <br> to "\n" and </p> to
 *   "\n\n" before stripping tags. When FALSE, removes all line breaks from the
 *   output, replacing them with spaces. Default TRUE.
 * - collapse_whitespace (bool): When TRUE, collapses multiple spaces and
 *   normalizes line breaks (if preserved). Default TRUE.
 */
#[DatasetTransform(
  id: 'strip_html',
  fields: TRUE,
)]
final class StripHtml extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'preserve_line_breaks' => TRUE,
      'collapse_whitespace' => TRUE,
      // When TRUE, convert <h1>-<h4> to <b>...</b> before sanitizing.
      'convert_headings_to_b' => FALSE,
      // When TRUE, sanitize HTML to keep only <p>, <b>, <strong>, <i>, <em>
      // tags (others removed) using Xss filter. When FALSE, produce plain
      // text output with no tags.
      'keep_sanitized_html' => FALSE,
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $record = parent::doTransformField($field_name, $record);

    if (!$record->offsetExists($field_name)) {
      return $record;
    }

    $value = $record[$field_name];

    if (!is_string($value)) {
      // Handle different data types safely.
      if (is_array($value)) {
        // Convert array to JSON string for processing.
        $value = json_encode($value, JSON_UNESCAPED_UNICODE);
      }
      elseif (is_object($value)) {
        // Convert object to JSON string for processing.
        $value = json_encode($value, JSON_UNESCAPED_UNICODE);
      }
      elseif (is_numeric($value)) {
        // Convert numeric values to string.
        $value = (string) $value;
      }
      elseif (is_bool($value)) {
        // Convert boolean to string.
        $value = $value ? '1' : '0';
      }
      elseif (is_null($value)) {
        // Handle null values.
        $value = '';
      }
      else {
        // Fallback for other types (resource, etc.).
        $value = '';
      }
    }

    $preserve = (bool) ($this->configuration['preserve_line_breaks'] ?? TRUE);
    $collapse = (bool) ($this->configuration['collapse_whitespace'] ?? TRUE);
    $convertHeadings = (bool) ($this->configuration['convert_headings_to_b'] ?? FALSE);
    $sanitizeHtml = (bool) ($this->configuration['keep_sanitized_html'] ?? FALSE);

    if ($preserve) {
      // Normalize common block separators to line breaks before stripping.
      $value = (string) preg_replace('/<\\s*br\\s*\/?>/i', "\n", $value);
      // Only convert paragraph endings to line breaks
      // if we're not sanitizing HTML (keeping tags).
      if (!$sanitizeHtml) {
        $value = (string) preg_replace('/<\/\\s*p\\s*>/i', "\n\n", $value);
      }
      // Only convert div to line breaks if we're not sanitizing HTML.
      if (!$sanitizeHtml) {
        $value = (string) preg_replace('/<\/\\s*div\\s*>/i', "\n\n", $value);
      }
      $value = (string) preg_replace('/<\/\\s*li\\s*>/i', "\n", $value);
    }

    if ($convertHeadings) {
      // Replace heading tags with <b> while preserving
      // inner text/inline markup.
      $value = (string) preg_replace('/<h[1-4][^>]*>(.*?)<\/h[1-4]>/is', '<b>$1</b>', $value);
    }

    if ($sanitizeHtml || $convertHeadings) {
      // Sanitize to allow only <p>, <b>, <strong>, <i>, <em>, and basic <br>
      // tags; strip attributes.
      $allowed = ['p', 'b', 'strong', 'i', 'em', 'br'];
      $sanitized = Xss::filter($value, $allowed);
      $text = $sanitized;
    }
    else {
      // Plain text mode: strip all tags and decode entities.
      $text = strip_tags($value);
      $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    // If not preserving line breaks, remove them entirely.
    if (!$preserve) {
      // Replace all line breaks with spaces.
      $text = (string) preg_replace("/\\R+/u", " ", $text);
    }

    if ($collapse) {
      // Collapse runs of spaces/tabs around text. Keep existing <p>/<b>/<br>.
      $text = (string) preg_replace('/[\\x{00a0}\\t ]+/u', ' ', $text);

      if ($preserve) {
        // Only normalize line breaks if we're preserving them.
        // Normalize line breaks and collapse 3+ to max 2.
        $text = (string) preg_replace("/\\R+/u", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);
      }
    }

    $record[$field_name] = trim($text);

    return $record;
  }

}
