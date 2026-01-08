<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetSource;

use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\unihelp_data_pipelines\Plugin\DatasetSource\SitemapXmlSource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @file
 * Unit tests for the SitemapXmlSource plugin.
 *
 * This test class verifies the behaviour of the sitemap XML dataset source
 * plugin that is responsible for:
 * - Loading a sitemap.xml document from a configured URL.
 * - Recursively following nested sitemap indexes.
 * - Yielding all URL entries from the sitemap.
 */

/**
 * Unit test for the SitemapXmlSource plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetSource\SitemapXmlSource
 */
class SitemapXmlSourceTest extends TestCase {

  /**
   * The plugin instance under test.
   *
   * The plugin is created as a partial mock so that we can override selected
   * methods that would otherwise perform HTTP requests or Drupal-specific
   * operations while still exercising the real implementation of
   * extractDataFromDataSet() and traverseSitemap().
   *
   * @var \Drupal\unihelp_data_pipelines\Plugin\DatasetSource\SitemapXmlSource|\PHPUnit\Framework\MockObject\MockObject
   */
  protected SitemapXmlSource|MockObject $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Mock the plugin and override the HTTP-based sitemap loader as well as
    // the field value accessor so that we can inject test data without
    // performing real HTTP requests or constructing full dataset entities.
    $this->plugin = $this->getMockBuilder(SitemapXmlSource::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['loadChildSitemap', 'getFieldValue'])
      ->getMock();
  }

  /**
   * Tests that nested sitemaps are traversed and all URLs are yielded.
   *
   * This covers the primary happy path where a root sitemap index points to a
   * child sitemap that contains multiple URLs, all of which should be yielded.
   *
   * @covers ::extractDataFromDataSet
   * @covers ::traverseSitemap
   */
  public function testExtractDataFromDataSetWithNestedSitemaps(): void {
    $dataset = $this->createMock(DatasetInterface::class);

    // Configure the sitemap_xml_uri field value via the trait accessor instead
    // of relying on dynamic properties on the dataset mock.
    $this->plugin->method('getFieldValue')
      ->with($dataset, 'sitemap_xml_uri')
      ->willReturn('https://example.com/root-sitemap.xml');

    // Root sitemap index that points to one child sitemap.
    $root_xml = simplexml_load_string(
      '<sitemapindex>
         <sitemap>
           <loc>https://example.com/child-sitemap.xml</loc>
         </sitemap>
       </sitemapindex>'
    );

    // Child sitemap that contains three URL entries, all of which should
    // be yielded.
    $child_xml = simplexml_load_string(
      '<urlset>
         <url>
           <loc>https://www.helsinki.fi/en/page-one</loc>
           <lastmod>2025-01-01</lastmod>
         </url>
         <url>
           <loc>https://www.helsinki.fi/en/page-two</loc>
           <lastmod>2025-01-02</lastmod>
         </url>
         <url>
           <loc>https://example.com/other-page</loc>
           <lastmod>2025-01-03</lastmod>
         </url>
       </urlset>'
    );

    // First call loads the root sitemap, second call loads the child sitemap.
    $this->plugin->method('loadChildSitemap')
      ->willReturnOnConsecutiveCalls($root_xml, $child_xml);

    $result = iterator_to_array($this->plugin->extractDataFromDataSet($dataset));

    $expected = [
      new DatasetData([
        'loc' => 'https://www.helsinki.fi/en/page-one',
        'lastmod' => '2025-01-01',
      ]),
      new DatasetData([
        'loc' => 'https://www.helsinki.fi/en/page-two',
        'lastmod' => '2025-01-02',
      ]),
      new DatasetData([
        'loc' => 'https://example.com/other-page',
        'lastmod' => '2025-01-03',
      ]),
    ];

    $this->assertEquals($expected, $result);
  }

  /**
   * Tests that no data is yielded when the dataset is missing sitemap_xml_uri.
   *
   * @covers ::extractDataFromDataSet
   */
  public function testExtractDataFromDataSetWithEmptyRootUrlYieldsNoResults(): void {
    $dataset = $this->createMock(DatasetInterface::class);

    // Dataset has no configured sitemap_xml_uri, so extractDataFromDataSet()
    // should short-circuit and yield no records.
    $this->plugin->method('getFieldValue')
      ->with($dataset, 'sitemap_xml_uri')
      ->willReturn('');

    $result = iterator_to_array($this->plugin->extractDataFromDataSet($dataset));

    $this->assertSame([], $result);
  }

  /**
   * Tests behaviour when the root sitemap XML cannot be loaded.
   *
   * @covers ::extractDataFromDataSet
   */
  public function testExtractDataFromDataSetWithInvalidRootXmlYieldsNoResults(): void {
    $dataset = $this->createMock(DatasetInterface::class);

    $this->plugin->method('getFieldValue')
      ->with($dataset, 'sitemap_xml_uri')
      ->willReturn('https://example.com/broken-sitemap.xml');

    // Simulate a failure to load or parse the root sitemap document.
    $this->plugin->method('loadChildSitemap')
      ->willReturn(NULL);

    $result = iterator_to_array($this->plugin->extractDataFromDataSet($dataset));

    $this->assertSame([], $result);
  }

  /**
   * Tests that all URLs from the sitemap are yielded.
   *
   * @covers ::extractDataFromDataSet
   * @covers ::traverseSitemap
   */
  public function testExtractDataFromDataSetYieldsAllUrls(): void {
    $dataset = $this->createMock(DatasetInterface::class);

    $this->plugin->method('getFieldValue')
      ->with($dataset, 'sitemap_xml_uri')
      ->willReturn('https://example.com/root-sitemap.xml');

    $root_xml = simplexml_load_string(
      '<urlset>
         <url>
           <loc>https://www.helsinki.fi/en/page-one</loc>
           <lastmod>2025-01-01</lastmod>
         </url>
         <url>
           <loc>https://www.helsinki.fi/en/page-two</loc>
           <lastmod>2025-01-02</lastmod>
         </url>
       </urlset>'
    );

    $this->plugin->method('loadChildSitemap')
      ->willReturn($root_xml);

    $result = iterator_to_array($this->plugin->extractDataFromDataSet($dataset));

    $expected = [
      new DatasetData([
        'loc' => 'https://www.helsinki.fi/en/page-one',
        'lastmod' => '2025-01-01',
      ]),
      new DatasetData([
        'loc' => 'https://www.helsinki.fi/en/page-two',
        'lastmod' => '2025-01-02',
      ]),
    ];

    $this->assertEquals($expected, $result);
  }

}
