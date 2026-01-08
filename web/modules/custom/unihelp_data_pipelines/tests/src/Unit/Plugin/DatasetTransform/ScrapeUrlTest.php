<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetTransform;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ScrapeUrl;
use Drupal\data_pipelines\DatasetData;
use Drupal\Tests\UnitTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * @file
 * Unit tests for the ScrapeUrl plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * ScrapeUrl plugin, which is responsible for transforming a field by
 * scraping a URL and processing its content.
 *
 * Covered scenarios:
 * - Scrape and transform a valid URL field.
 * - Leave the field unchanged if the value is not a valid URL.
 * - Handle 'spread' configuration options.
 * - Handle 'as' configuration option.
 *
 * Purpose:
 * These tests ensure the plugin correctly processes URL fields and handles
 * edge cases such as invalid URLs and missing field configurations.
 */

/**
 * Unit test for the ScrapeUrl plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ScrapeUrl
 */
class ScrapeUrlTest extends UnitTestCase {

  /**
   * The plugin instance.
   *
   * @var \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ScrapeUrl
   */
  protected ScrapeUrl $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->plugin = $this->getMockBuilder(ScrapeUrl::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['defaultConfiguration', 'getPageContent'])
      ->getMock();

    $reflection = new \ReflectionClass($this->plugin);
    $property = $reflection->getProperty('logger');
    $property->setAccessible(TRUE);
    $property->setValue($this->plugin, $this->createMock(LoggerChannelInterface::class));

    // Mock the client response.
    $this->plugin->method('getPageContent')
      ->willReturn('<html><head><title>Test</title><script>alert("test");</script></head><body><p>Test content</p><style>body{color:red;}</style><noscript>No JS</noscript></body></html>');
  }

  /**
   * Tests the doTransformField method with a valid URL.
   *
   * @covers ::doTransformField
   * @covers ::scrapePage
   */
  public function testDoTransformFieldWithValidUrl(): void {
    $record = new DatasetData([
      'url_field' => 'https://example.com',
    ]);

    $result = $this->invokeProtectedMethod('doTransformField', ['url_field', $record]);

    $this->assertEquals(new DatasetData([
      'url_field' => [
        'title' => 'Test',
        'body' => 'Test content',
        'url' => 'https://example.com',
        'breadcrumbs' => [],
      ],
    ]), $result);
  }

  /**
   * Tests the doTransformField method with an invalid URL.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithInvalidUrl(): void {
    $record = new DatasetData([
      'url_field' => 'not-a-valid-url',
    ]);

    $result = $this->invokeProtectedMethod('doTransformField', ['url_field', $record]);

    $this->assertEquals('not-a-valid-url', $result['url_field']);
  }

  /**
   * Tests the doTransformField method with the 'spread' configuration option.
   *
   * @covers ::doTransformField
   * @covers ::scrapePage
   */
  public function testDoTransformFieldWithSpreadConfig(): void {
    $this->setMockConfiguration([
      'spread' => TRUE,
    ]);

    $record = new DatasetData([
      'url_field' => 'https://example.com',
    ]);

    $result = $this->invokeProtectedMethod('doTransformField', ['url_field', $record]);

    $this->assertEquals(new DatasetData([
      'title' => 'Test',
      'body' => 'Test content',
      'url' => 'https://example.com',
      'breadcrumbs' => [],
    ]), $result);
  }

  /**
   * Tests the doTransformField method with the 'as' configuration option.
   *
   * @covers ::doTransformField
   */
  public function testDoTransformFieldWithAsConfig(): void {
    $this->setMockConfiguration([
      'as' => 'custom_alias',
      'spread' => FALSE,
    ]);

    $record = new DatasetData([
      'url_field' => 'https://example.com',
    ]);

    $result = $this->invokeProtectedMethod('doTransformField', ['url_field', $record]);

    $this->assertEquals(new DatasetData([
      'custom_alias' => [
        'title' => 'Test',
        'body' => 'Test content',
        'url' => 'https://example.com',
        'breadcrumbs' => [],
      ],
    ]), $result);
  }

  /**
   * Tests breadcrumb extraction when selectors are configured.
   *
   * This verifies that the plugin correctly extracts breadcrumb items from
   * a configured breadcrumb container and item selector and returns them as
   * a simple array of labels.
   *
   * @covers ::extractBreadcrumbs
   */
  public function testExtractBreadcrumbsWithConfiguredSelectors(): void {
    $html = '<html>
      <head>
        <title>Ignored title</title>
      </head>
      <body>
        <nav aria-label="Breadcrumb" class="breadcrumb">
          <ol>
            <li><a class="item link breadcrumb-item" href="/">Home</a></li>
            <li><a class="item link breadcrumb-item" href="/section">Section</a></li>
            <li><a class="item link breadcrumb-item" href="/section/page">Current page</a></li>
          </ol>
        </nav>
        <h1>Page title</h1>
        <main>
          <p>Main content</p>
        </main>
      </body>
    </html>';

    $crawler = new Crawler($html);

    $reflection = new \ReflectionClass(ScrapeUrl::class);
    $method = $reflection->getMethod('extractBreadcrumbs');
    $method->setAccessible(TRUE);

    $result = $method->invoke(
      $this->plugin,
      $crawler,
      '.breadcrumb',
      '.breadcrumb-item'
    );

    $this->assertEquals([
      'Home',
      'Section',
      'Current page',
    ], $result);
  }

  /**
   * Tests getNodesAsText returns combined text from multiple nodes.
   *
   * @covers ::getNodesAsText
   */
  public function testGetNodesAsText(): void {
    $html = '<div><p>First</p><p>Second</p></div>';
    $crawler = new Crawler($html);
    $nodes = $crawler->filter('p');

    $reflection = new \ReflectionClass(ScrapeUrl::class);
    $method = $reflection->getMethod('getNodesAsText');
    $method->setAccessible(TRUE);
    $result = $method->invoke($this->plugin, $nodes);

    $this->assertEquals('First\nSecond', $result);
  }

  /**
   * Tests getNodesAsText skips all configured node types.
   *
   * @covers ::getNodesAsText
   */
  public function testGetNodesAsTextSkipsAllConfiguredTypes(): void {
    $html = '<div id="test-div">
      <p>First paragraph</p>
      <script>console.log("script");</script>
      <style>.test { color: blue; }</style>
      <p>Second paragraph</p>
      <noscript>No JavaScript</noscript>

      <div>
        <script>console.log("inner script");</script>
        <span>Inner span</span>
      </div>

      <span>Span text</span>
    </div>
    <div>Not included</div>';
    $crawler = new Crawler($html);
    $nodes = $crawler->filter('#test-div');

    $reflection = new \ReflectionClass(ScrapeUrl::class);
    $method = $reflection->getMethod('getNodesAsText');
    $method->setAccessible(TRUE);
    $result = $method->invoke($this->plugin, $nodes);

    // Should only include p and span elements, skipping script, style, and
    // noscript.
    $this->assertEquals('First paragraph Second paragraph Inner span Span text', $result);
  }

  /**
   * Helper method to set the configuration mock property.
   *
   * @param array $configuration
   *   The configuration array to set.
   */
  protected function setMockConfiguration(array $configuration): void {
    $reflection = new \ReflectionClass($this->plugin);
    $property = $reflection->getProperty('configuration');
    $property->setAccessible(TRUE);
    $property->setValue($this->plugin, $configuration);
  }

  /**
   * Helper method to invoke protected methods.
   *
   * @param string $methodName
   *   The name of the method to invoke.
   * @param array $parameters
   *   The parameters to pass to the method.
   *
   * @return mixed
   *   The result of the method invocation.
   */
  protected function invokeProtectedMethod(string $methodName, array $parameters) {
    $reflection = new \ReflectionClass(ScrapeUrl::class);
    $method = $reflection->getMethod($methodName);
    $method->setAccessible(TRUE);

    return $method->invokeArgs($this->plugin, $parameters);
  }

}
