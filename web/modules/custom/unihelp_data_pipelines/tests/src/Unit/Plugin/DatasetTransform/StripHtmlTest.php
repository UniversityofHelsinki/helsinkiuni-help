<?php

declare(strict_types=1);

namespace Drupal\Tests\unihelp_data_pipelines\Unit\Plugin\DatasetTransform;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\data_pipelines\DatasetData;
use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\StripHtml;
use Drupal\Tests\UnitTestCase;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * Tests the StripHtml dataset transform plugin.
 *
 * @group unihelp_data_pipelines
 */
final class StripHtmlTest extends UnitTestCase {

  use ProphecyTrait;

  /**
   * Creates a mock logger for testing.
   */
  private function createMockLogger(): LoggerChannelInterface {
    return $this->prophesize(LoggerChannelInterface::class)->reveal();
  }

  /**
   * Creates a StripHtml plugin instance with default configuration.
   */
  private function createPlugin(array $configuration = []): StripHtml {
    return new StripHtml($configuration, 'strip_html', [], $this->createMockLogger());
  }

  /**
   * Helper method to call the protected doTransformField method.
   *
   * @param \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\StripHtml $plugin
   *   The plugin instance.
   * @param string $field_name
   *   The field name to transform.
   * @param \Drupal\data_pipelines\DatasetData $record
   *   The dataset record.
   *
   * @return \Drupal\data_pipelines\DatasetData
   *   The transformed record.
   */
  private function callDoTransformField(StripHtml $plugin, string $field_name, DatasetData $record): DatasetData {
    $reflection = new \ReflectionMethod($plugin, 'doTransformField');
    $reflection->setAccessible(TRUE);
    return $reflection->invoke($plugin, $field_name, $record);
  }

  /**
   * Tests that array values are safely converted to strings.
   */
  public function testArrayValueConversion(): void {
    $plugin = $this->createPlugin();
    $record = new DatasetData(['content' => ['key' => 'value', 'nested' => ['data' => 'test']]]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertIsString($result['content']);
    $this->assertStringContainsString('"key":"value"', $result['content']);
    $this->assertStringContainsString('"nested":{"data":"test"}', $result['content']);
  }

  /**
   * Tests that object values are safely converted to strings.
   */
  public function testObjectValueConversion(): void {
    $plugin = $this->createPlugin();
    $object = new \stdClass();
    $object->property = 'test value';
    $record = new DatasetData(['content' => $object]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertIsString($result['content']);
    $this->assertStringContainsString('"property":"test value"', $result['content']);
  }

  /**
   * Tests that boolean values are converted to strings.
   */
  public function testBooleanValueConversion(): void {
    $plugin = $this->createPlugin();

    // Test true value.
    $record = new DatasetData(['content' => TRUE]);
    $result = $this->callDoTransformField($plugin, 'content', $record);
    $this->assertEquals('1', $result['content']);

    // Test false value.
    $record = new DatasetData(['content' => FALSE]);
    $result = $this->callDoTransformField($plugin, 'content', $record);
    $this->assertEquals('0', $result['content']);
  }

  /**
   * Tests that null values are handled safely.
   */
  public function testNullValueConversion(): void {
    $plugin = $this->createPlugin();
    $record = new DatasetData(['content' => NULL]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertEquals('', $result['content']);
  }

  /**
   * Tests that numeric values are converted to strings.
   */
  public function testNumericValueConversion(): void {
    $plugin = $this->createPlugin();

    // Test integer.
    $record = new DatasetData(['content' => 42]);
    $result = $this->callDoTransformField($plugin, 'content', $record);
    $this->assertEquals('42', $result['content']);

    // Test float.
    $record = new DatasetData(['content' => 3.14]);
    $result = $this->callDoTransformField($plugin, 'content', $record);
    $this->assertEquals('3.14', $result['content']);
  }

  /**
   * Tests that string values are processed normally.
   */
  public function testStringValueProcessing(): void {
    $plugin = $this->createPlugin();
    $record = new DatasetData(['content' => '<p>Test <b>HTML</b> content</p>']);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertIsString($result['content']);
    $this->assertStringNotContainsString('<p>', $result['content']);
    $this->assertStringNotContainsString('<b>', $result['content']);
    $this->assertStringContainsString('Test HTML content', $result['content']);
  }

  /**
   * Tests basic HTML tag stripping functionality.
   */
  public function testBasicHtmlStripping(): void {
    $plugin = $this->createPlugin();
    $html = '<div><p>Hello <strong>world</strong>!</p><br/>New line</div>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringNotContainsString('<div>', $result['content']);
    $this->assertStringNotContainsString('<p>', $result['content']);
    $this->assertStringNotContainsString('<strong>', $result['content']);
    $this->assertStringNotContainsString('<br/>', $result['content']);
    $this->assertStringContainsString('Hello world!', $result['content']);
    $this->assertStringContainsString('New line', $result['content']);
  }

  /**
   * Tests line break preservation functionality.
   */
  public function testLineBreakPreservation(): void {
    $plugin = $this->createPlugin(['preserve_line_breaks' => TRUE]);
    $html = '<p>First paragraph</p><br/><p>Second paragraph</p>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('First paragraph', $result['content']);
    $this->assertStringContainsString('Second paragraph', $result['content']);
    // Should have line breaks between paragraphs.
    $this->assertStringContainsString("\n", $result['content']);
  }

  /**
   * Tests line break preservation disabled.
   */
  public function testLineBreakPreservationDisabled(): void {
    $plugin = $this->createPlugin(['preserve_line_breaks' => FALSE]);
    $html = '<p>First paragraph</p><br/><p>Second paragraph</p>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('First paragraph', $result['content']);
    $this->assertStringContainsString('Second paragraph', $result['content']);
    // Should not have line breaks when disabled.
    $this->assertStringNotContainsString("\n", $result['content']);
  }

  /**
   * Tests whitespace collapsing functionality.
   */
  public function testWhitespaceCollapsing(): void {
    $plugin = $this->createPlugin(['collapse_whitespace' => TRUE]);
    $html = '<p>Multiple    spaces   and   tabs</p>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('Multiple spaces and tabs', $result['content']);
    $this->assertStringNotContainsString('   ', $result['content']);
  }

  /**
   * Tests whitespace collapsing disabled.
   */
  public function testWhitespaceCollapsingDisabled(): void {
    $plugin = $this->createPlugin(['collapse_whitespace' => FALSE]);
    $html = '<p>Multiple    spaces   and   tabs</p>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('Multiple    spaces   and   tabs', $result['content']);
  }

  /**
   * Tests heading conversion to bold functionality.
   */
  public function testHeadingConversionToBold(): void {
    $plugin = $this->createPlugin(['convert_headings_to_b' => TRUE]);
    $html = '<h1>Main Title</h1><h2>Subtitle</h2><p>Content</p>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('<b>Main Title</b>', $result['content']);
    $this->assertStringContainsString('<b>Subtitle</b>', $result['content']);
    $this->assertStringContainsString('Content', $result['content']);
    $this->assertStringNotContainsString('<h1>', $result['content']);
    $this->assertStringNotContainsString('<h2>', $result['content']);
  }

  /**
   * Tests HTML sanitization functionality.
   */
  public function testParagraphPreservation(): void {
    $plugin = $this->createPlugin(['keep_sanitized_html' => TRUE]);
    $html = '<p>First paragraph</p><div>Div content</div><b>Bold text</b>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('<p>First paragraph</p>', $result['content']);
    $this->assertStringContainsString('<b>Bold text</b>', $result['content']);
    $this->assertStringNotContainsString('<div>', $result['content']);
    $this->assertStringContainsString('Div content', $result['content']);
  }

  /**
   * Tests inline formatting tags preservation.
   */
  public function testInlineFormattingTagsPreservation(): void {
    $plugin = $this->createPlugin(['keep_sanitized_html' => TRUE]);
    $html = '<p>Text with <b>bold</b>, <strong>strong</strong>, <i>italic</i>, and <em>emphasis</em></p><div class="test">Removed div</div>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('<p>', $result['content']);
    $this->assertStringContainsString('<b>bold</b>', $result['content']);
    $this->assertStringContainsString('<strong>strong</strong>', $result['content']);
    $this->assertStringContainsString('<i>italic</i>', $result['content']);
    $this->assertStringContainsString('<em>emphasis</em>', $result['content']);
    $this->assertStringNotContainsString('<div>', $result['content']);
    $this->assertStringContainsString('Removed div', $result['content']);
  }

  /**
   * Tests HTML entity decoding.
   */
  public function testHtmlEntityDecoding(): void {
    $plugin = $this->createPlugin();
    $html = '<p>Hello &amp; welcome to &quot;our site&quot; &lt;3</p>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('Hello & welcome to "our site" <3', $result['content']);
    $this->assertStringNotContainsString('&amp;', $result['content']);
    $this->assertStringNotContainsString('&quot;', $result['content']);
    $this->assertStringNotContainsString('&lt;', $result['content']);
  }

  /**
   * Tests complex HTML with multiple tags.
   */
  public function testComplexHtmlProcessing(): void {
    $plugin = $this->createPlugin();
    $html = '<div class="container"><h1>Title</h1><p>Paragraph with <em>emphasis</em> and <a href="#">link</a></p><ul><li>Item 1</li><li>Item 2</li></ul></div>';
    $record = new DatasetData(['content' => $html]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertStringContainsString('Title', $result['content']);
    $this->assertStringContainsString('Paragraph with emphasis and link', $result['content']);
    $this->assertStringContainsString('Item 1', $result['content']);
    $this->assertStringContainsString('Item 2', $result['content']);
    $this->assertStringNotContainsString('<div', $result['content']);
    $this->assertStringNotContainsString('<h1>', $result['content']);
    $this->assertStringNotContainsString('<p>', $result['content']);
    $this->assertStringNotContainsString('<em>', $result['content']);
    $this->assertStringNotContainsString('<a ', $result['content']);
    $this->assertStringNotContainsString('<ul>', $result['content']);
    $this->assertStringNotContainsString('<li>', $result['content']);
  }

  /**
   * Tests empty string handling.
   */
  public function testEmptyStringHandling(): void {
    $plugin = $this->createPlugin();
    $record = new DatasetData(['content' => '']);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertEquals('', $result['content']);
  }

  /**
   * Tests whitespace-only string handling.
   */
  public function testWhitespaceOnlyStringHandling(): void {
    $plugin = $this->createPlugin();
    $record = new DatasetData(['content' => '   ']);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertEquals('', $result['content']);
  }

  /**
   * Tests that non-existent field is not processed.
   */
  public function testNonExistentField(): void {
    $plugin = $this->createPlugin();
    $record = new DatasetData(['other_field' => 'value']);

    $result = $this->callDoTransformField($plugin, 'non_existent_field', $record);

    $this->assertFalse($result->offsetExists('non_existent_field'));
  }

  /**
   * Tests default configuration values.
   */
  public function testDefaultConfiguration(): void {
    $plugin = $this->createPlugin();
    $config = $plugin->getConfiguration();

    $this->assertTrue($config['preserve_line_breaks']);
    $this->assertTrue($config['collapse_whitespace']);
    $this->assertFalse($config['convert_headings_to_b']);
    $this->assertFalse($config['keep_sanitized_html']);
  }

  /**
   * Tests custom configuration values.
   */
  public function testCustomConfiguration(): void {
    $config = [
      'preserve_line_breaks' => FALSE,
      'collapse_whitespace' => FALSE,
      'convert_headings_to_b' => TRUE,
      'keep_sanitized_html' => TRUE,
    ];
    $plugin = $this->createPlugin($config);
    $result_config = $plugin->getConfiguration();

    $this->assertFalse($result_config['preserve_line_breaks']);
    $this->assertFalse($result_config['collapse_whitespace']);
    $this->assertTrue($result_config['convert_headings_to_b']);
    $this->assertTrue($result_config['keep_sanitized_html']);
  }

  /**
   * Tests resource type fallback handling.
   */
  public function testResourceTypeFallback(): void {
    $plugin = $this->createPlugin();
    // Create a resource (file handle) to test fallback.
    $resource = fopen('php://memory', 'r');
    $record = new DatasetData(['content' => $resource]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertEquals('', $result['content']);
    fclose($resource);
  }

  /**
   * Tests JSON encoding with special characters.
   */
  public function testJsonEncodingWithSpecialCharacters(): void {
    $plugin = $this->createPlugin();
    $array = [
      'text' => 'Special chars: éñüñ',
      'unicode' => 'Unicode: 🚀🌟',
      'quotes' => 'Text with "quotes" and \'apostrophes\'',
    ];
    $record = new DatasetData(['content' => $array]);

    $result = $this->callDoTransformField($plugin, 'content', $record);

    $this->assertIsString($result['content']);
    $this->assertStringContainsString('éñüñ', $result['content']);
    $this->assertStringContainsString('🚀🌟', $result['content']);
    $this->assertStringContainsString('"quotes"', $result['content']);
    $this->assertStringContainsString("'apostrophes'", $result['content']);
  }

}
