<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipPattern;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;
use Drupal\data_pipelines\Exception\TransformSkipRecordException;
use Drupal\Core\Logger\LoggerChannelInterface;

/**
 * @file
 * Unit tests for the SkipPattern dataset transform plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * SkipPattern plugin, which is responsible for skipping records when a
 * configured field value matches a given regex pattern.
 *
 * Covered scenarios:
 * - Skips records if the URL field matches a path prefix pattern.
 * - Does not skip records if the URL field does not match the pattern.
 * - Does not skip records if skip_matched is FALSE,
 *   even if the pattern matches.
 * - Skips records if skip_matched is FALSE and none of the patterns matches.
 *
 * Purpose:
 * These tests guard against regressions in record skipping logic. Since the
 * plugin can prevent records from being processed, any unnoticed change could
 * result in missing or incomplete data. The tests document and enforce the
 * expected conservative behavior.
 */

/**
 * Tests for the SkipPattern transform plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipPattern
 */
class SkipPatternTest extends UnitTestCase {

  /**
   * Helper to call protected doTransformField method.
   *
   * This allows testing the plugin's internal transformation logic directly.
   *
   * @param \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\SkipPattern $plugin
   *   The plugin instance.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record.
   *
   * @return \Drupal\data_pipelines\DatasetData
   *   The transformed record or exception if skipped.
   */
  private function callDoTransformField(SkipPattern $plugin, DatasetData $record) {
    $reflection = new \ReflectionMethod($plugin, 'doTransformRecord');
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($plugin, $record);
  }

  /**
   * Test skip on pattern match.
   *
   * Skip when the URL matches any pattern and skip_when_no_matches is FALSE.
   *
   * @covers ::doTransformRecord
   */
  public function testSkipOnUrlPathPrefixMatch(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $plugin = new SkipPattern([
      'field' => 'url',
      'patterns' => ['#/some-category/#'],
      'skip_when_no_matches' => FALSE,
    ], 'skip_pattern', [], $logger);

    $record = new DatasetData(['url' => 'https://example.com/some-category/page']);

    $this->expectException(TransformSkipRecordException::class);
    $this->callDoTransformField($plugin, $record);
  }

  /**
   * Test no skip on pattern no match.
   *
   * @covers ::doTransformRecord
   */
  public function testNoSkipOnUrlPathPrefixMismatch(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $plugin = new SkipPattern([
      'field' => 'url',
      'patterns' => ['#/some-category/#'],
      'skip_when_no_matches' => FALSE,
    ], 'skip_pattern', [], $logger);

    $record = new DatasetData(['url' => 'https://example.com/other-category/page']);

    $result = $this->callDoTransformField($plugin, $record);
    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('https://example.com/other-category/page', $result['url']);
  }

  /**
   * Test skip on pattern match and skip_when_no_matches is True.
   *
   * @covers ::doTransformRecord
   */
  public function testSkipWhenNoMatchesTrue(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $plugin = new SkipPattern([
      'field' => 'url',
      'patterns' => ['#/some-category/#'],
      'skip_when_no_matches' => TRUE,
    ], 'skip_pattern', [], $logger);

    $record = new DatasetData(['url' => 'https://example.com/other-category/page']);

    $this->expectException(TransformSkipRecordException::class);
    $this->callDoTransformField($plugin, $record);
  }

  /**
   * Test non-skipping when skip_when_no_matches is TRUE.
   *
   * @covers ::doTransformRecord
   */
  public function testNoSkipWhenNoMatchesTrueButPatternMatches(): void {
    $logger = $this->createMock(LoggerChannelInterface::class);
    $plugin = new SkipPattern([
      'field' => 'url',
      'patterns' => ['#/some-category/#'],
      'skip_when_no_matches' => TRUE,
    ], 'skip_pattern', [], $logger);

    $record = new DatasetData(['url' => 'https://example.com/some-category/page']);

    $result = $this->callDoTransformField($plugin, $record);
    $this->assertInstanceOf(DatasetData::class, $result);
    $this->assertEquals('https://example.com/some-category/page', $result['url']);
  }

}
