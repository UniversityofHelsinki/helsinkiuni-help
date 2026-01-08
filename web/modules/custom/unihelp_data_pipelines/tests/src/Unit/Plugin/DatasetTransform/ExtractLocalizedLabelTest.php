<?php

declare(strict_types=1);

namespace Drupal\Tests\unihelp_data_pipelines\Unit\Plugin\DatasetTransform;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;
use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ExtractLocalizedLabel;

/**
 * @file
 * Unit tests for the ExtractLocalizedLabel dataset transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * ExtractLocalizedLabel plugin, which extracts language-specific labels
 * from structured multilingual data arrays.
 *
 * Covered scenarios:
 * - Extracts labels for specified language from array of objects.
 * - Uses fallback language when primary language is not available.
 * - Skips items without the specified language when no fallback is set.
 * - Handles missing language configuration gracefully.
 * - Handles empty or non-array field values.
 * - Handles mixed data types in arrays.
 *
 * Purpose:
 * These tests ensure the plugin correctly processes multilingual taxonomy
 * and reference data, preventing data loss or incorrect language extraction.
 *
 * @group unihelp_data_pipelines
 */

/**
 * Tests for the ExtractLocalizedLabel transform plugin.
 *
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ExtractLocalizedLabel
 */
class ExtractLocalizedLabelTest extends UnitTestCase {

  /**
   * Creates a mock logger for testing.
   */
  private function createMockLogger(): LoggerChannelInterface {
    return $this->createMock(LoggerChannelInterface::class);
  }

  /**
   * Creates an ExtractLocalizedLabel plugin instance.
   */
  private function createPlugin(array $configuration = []): ExtractLocalizedLabel {
    return new ExtractLocalizedLabel(
      $configuration,
      'extract_localized_label',
      ['fields' => TRUE],
      $this->createMockLogger()
    );
  }

  /**
   * Tests successful extraction of Finnish labels.
   *
   * @covers ::transformField
   */
  public function testExtractFinnishLabels(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka ja tietojenkäsittely',
          'sv' => 'Matematik, statistik och datavetenskap',
          'en' => 'Mathematics, statistics and computer sciences',
        ],
        [
          'id' => 'taxonomy_term:844',
          'fi' => 'Luonnontieteet',
          'sv' => 'Naturvetenskap',
          'en' => 'Natural sciences',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    $expected = [
      'Matematiikka ja tietojenkäsittely',
      'Luonnontieteet',
    ];

    $this->assertEquals($expected, $result['educational_theme']);
  }

  /**
   * Tests extraction of Swedish labels.
   *
   * @covers ::transformField
   */
  public function testExtractSwedishLabels(): void {
    $plugin = $this->createPlugin(['language' => 'sv']);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka ja tietojenkäsittely',
          'sv' => 'Matematik, statistik och datavetenskap',
          'en' => 'Mathematics, statistics and computer sciences',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    $this->assertEquals(['Matematik, statistik och datavetenskap'], $result['educational_theme']);
  }

  /**
   * Tests extraction with fallback language.
   *
   * @covers ::transformField
   */
  public function testExtractWithFallbackLanguage(): void {
    $plugin = $this->createPlugin([
      'language' => 'sv',
      'fallback_language' => 'en',
    ]);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka',
          'sv' => 'Matematik',
          'en' => 'Mathematics',
        ],
        [
          'id' => 'taxonomy_term:847',
          'fi' => 'Fysiikka',
          'en' => 'Physics',
          // Missing 'sv' - should use fallback.
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    $expected = [
      'Matematik',
      'Physics',
    ];

    $this->assertEquals($expected, $result['educational_theme']);
  }

  /**
   * Tests behavior when language configuration is missing.
   *
   * @covers ::transformField
   */
  public function testMissingLanguageConfiguration(): void {
    $plugin = $this->createPlugin([]);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka',
          'en' => 'Mathematics',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    // Should remain unchanged.
    $this->assertEquals($record['educational_theme'], $result['educational_theme']);
  }

  /**
   * Tests behavior when field doesn't exist.
   *
   * @covers ::transformField
   */
  public function testMissingField(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'other_field' => 'some value',
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    // Should add no field if it doesn't exist.
    $this->assertFalse(isset($result['educational_theme']));
  }

  /**
   * Tests behavior when field is not an array.
   *
   * @covers ::transformField
   */
  public function testNonArrayField(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'educational_theme' => 'This is a string, not an array',
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    // Should remain unchanged.
    $this->assertEquals('This is a string, not an array', $result['educational_theme']);
  }

  /**
   * Tests behavior with empty array.
   *
   * @covers ::transformField
   */
  public function testEmptyArray(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'educational_theme' => [],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    // Should return empty array.
    $this->assertEquals([], $result['educational_theme']);
  }

  /**
   * Tests skipping items without the specified language.
   *
   * @covers ::transformField
   */
  public function testSkipItemsWithoutSpecifiedLanguage(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka',
          'en' => 'Mathematics',
        ],
        [
          'id' => 'taxonomy_term:847',
          'sv' => 'Fysik',
          'en' => 'Physics',
          // Missing 'fi' - should be skipped.
        ],
        [
          'id' => 'taxonomy_term:848',
          'fi' => 'Kemia',
          'en' => 'Chemistry',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    $expected = [
      'Matematiikka',
      'Kemia',
    ];

    $this->assertEquals($expected, $result['educational_theme']);
  }

  /**
   * Tests handling of empty string values.
   *
   * @covers ::transformField
   */
  public function testEmptyStringValues(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => '',
          'en' => 'Mathematics',
        ],
        [
          'id' => 'taxonomy_term:847',
          'fi' => 'Fysiikka',
          'en' => 'Physics',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    // Empty strings should be skipped.
    $expected = [
      'Fysiikka',
    ];

    $this->assertEquals($expected, $result['educational_theme']);
  }

  /**
   * Tests handling of null values.
   *
   * @covers ::transformField
   */
  public function testNullValues(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => NULL,
          'en' => 'Mathematics',
        ],
        [
          'id' => 'taxonomy_term:847',
          'fi' => 'Fysiikka',
          'en' => 'Physics',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    // Null values should be skipped.
    $expected = [
      'Fysiikka',
    ];

    $this->assertEquals($expected, $result['educational_theme']);
  }

  /**
   * Tests handling of non-array items in the array.
   *
   * @covers ::transformField
   */
  public function testNonArrayItemsInArray(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka',
          'en' => 'Mathematics',
        ],
        'this is a string item',
        42,
        [
          'id' => 'taxonomy_term:847',
          'fi' => 'Fysiikka',
          'en' => 'Physics',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    // Non-array items should be skipped.
    $expected = [
      'Matematiikka',
      'Fysiikka',
    ];

    $this->assertEquals($expected, $result['educational_theme']);
  }

  /**
   * Tests fallback with all items missing primary language.
   *
   * @covers ::transformField
   */
  public function testAllItemsUseFallback(): void {
    $plugin = $this->createPlugin([
      'language' => 'sv',
      'fallback_language' => 'en',
    ]);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka',
          'en' => 'Mathematics',
          // No 'sv'.
        ],
        [
          'id' => 'taxonomy_term:847',
          'fi' => 'Fysiikka',
          'en' => 'Physics',
          // No 'sv'.
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    $expected = [
      'Mathematics',
      'Physics',
    ];

    $this->assertEquals($expected, $result['educational_theme']);
  }

  /**
   * Tests behavior when neither primary nor fallback language exists.
   *
   * @covers ::transformField
   */
  public function testNoLanguageAvailable(): void {
    $plugin = $this->createPlugin([
      'language' => 'sv',
      'fallback_language' => 'en',
    ]);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka',
          // No 'sv' or 'en'.
        ],
        [
          'id' => 'taxonomy_term:847',
          'fi' => 'Fysiikka',
          'sv' => 'Fysik',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    // Should only include items with available languages.
    $expected = [
      'Fysik',
    ];

    $this->assertEquals($expected, $result['educational_theme']);
  }

  /**
   * Tests default configuration.
   *
   * @covers ::defaultConfiguration
   */
  public function testDefaultConfiguration(): void {
    $plugin = $this->createPlugin([]);
    $config = $plugin->defaultConfiguration();

    $this->assertArrayHasKey('language', $config);
    $this->assertNull($config['language']);
    $this->assertArrayHasKey('fallback_language', $config);
    $this->assertNull($config['fallback_language']);
  }

  /**
   * Tests extraction with single item.
   *
   * @covers ::transformField
   */
  public function testSingleItemExtraction(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka',
          'sv' => 'Matematik',
          'en' => 'Mathematics',
        ],
      ],
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    $this->assertEquals(['Matematiikka'], $result['educational_theme']);
  }

  /**
   * Tests that plugin preserves other fields in record.
   *
   * @covers ::transformField
   */
  public function testOtherFieldsPreserved(): void {
    $plugin = $this->createPlugin(['language' => 'fi']);

    $record = new DatasetData([
      'id' => 'article:123',
      'title' => 'Test Article',
      'educational_theme' => [
        [
          'id' => 'taxonomy_term:846',
          'fi' => 'Matematiikka',
          'en' => 'Mathematics',
        ],
      ],
      'body' => 'Test content',
    ]);

    $result = $plugin->transformField('educational_theme', $record);

    $this->assertEquals('article:123', $result['id']);
    $this->assertEquals('Test Article', $result['title']);
    $this->assertEquals('Test content', $result['body']);
    $this->assertEquals(['Matematiikka'], $result['educational_theme']);
  }

}
