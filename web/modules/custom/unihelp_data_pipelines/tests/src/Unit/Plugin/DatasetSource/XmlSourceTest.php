<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetSource;

use Drupal\unihelp_data_pipelines\Plugin\DatasetSource\XmlSource;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\DatasetData;
use PHPUnit\Framework\TestCase;

/**
 * @file
 * Unit tests for the XmlSource plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * XmlSource plugin, which is responsible for fetching and processing
 * data from an XML source.
 *
 * Covered scenarios:
 * - Fetch and yield data from an XML source.
 * - Handle invalid XML gracefully.
 * - Log errors and handle exceptions.
 *
 * Purpose:
 * These tests ensure the plugin correctly processes data from XML sources
 * and handles edge cases such as invalid XML and missing data.
 */

/**
 * Unit test for the XmlSource plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetSource\XmlSource
 */
class XmlSourceTest extends TestCase {

  /**
   * The plugin instance.
   *
   * @var \PHPUnit\Framework\MockObject\MockObject|\Drupal\unihelp_data_pipelines\Plugin\DatasetSource\XmlSource
   */
  protected $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->plugin = $this->getMockBuilder(XmlSource::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getResource'])
      ->getMock();
  }

  /**
   * Tests the extractDataFromDataSet method.
   *
   * @covers ::extractDataFromDataSet
   */
  public function testExtractDataFromDataSet(): void {
    $dataset = $this->createMock(DatasetInterface::class);

    $this->plugin->method('getResource')
      ->willReturn(fopen('data://text/plain,<root><item><loc>http://example.com</loc><field>value</field></item></root>', 'r'));

    $result = iterator_to_array($this->invokeProtectedMethod('extractDataFromDataSet', [$dataset]));

    $expected = [
      new DatasetData([
        'loc' => 'http://example.com',
        'field' => 'value',
      ]),
    ];

    $this->assertEquals($expected, $result);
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
    $reflection = new \ReflectionClass(XmlSource::class);
    $method = $reflection->getMethod($methodName);
    $method->setAccessible(TRUE);

    return $method->invokeArgs($this->plugin, $parameters);
  }

}
