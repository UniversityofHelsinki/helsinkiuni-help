<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Tests\Unit\Plugin\DatasetSource;

use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\unihelp_data_pipelines\Plugin\DatasetSource\JsonApiSource;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Source\Resource\SourceResourceBase;
use Drupal\Tests\UnitTestCase;
use ReflectionClass;

/**
 * @file
 * Unit tests for the JsonApiSource plugin.
 *
 * This test class verifies the core behavior and edge cases of the
 * JsonApiSource plugin, which is responsible for fetching and processing
 * data from a JSON:API endpoint.
 *
 * Covered scenarios:
 *   - Yielding dataset data from source
 *   - Fetching next page of dataset data
 *
 * Purpose:
 * These tests ensure the plugin correctly processes data from JSON:API
 * endpoints and handles edge cases such as missing data, invalid responses,
 * and pagination.
 */

/**
 * Unit test for the JsonApiSource plugin.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\Plugin\DatasetSource\JsonApiSource
 */
class JsonApiSourceTest extends UnitTestCase {

  /**
   * The plugin instance.
   *
   * @var \PHPUnit\Framework\MockObject\MockObject|\Drupal\unihelp_data_pipelines\Plugin\DatasetSource\JsonApiSource
   */
  protected $plugin;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->plugin = $this->getMockBuilder(JsonApiSource::class)
      ->disableOriginalConstructor()
      ->onlyMethods(['getResource', 'getJsonFromResource'])
      ->getMock();

    $reflection = new \ReflectionClass(JsonApiSource::class);
    $reflectionProperty = $reflection->getProperty('sourceResource');
    $reflectionProperty->setAccessible(true);

    // Use fake sourceResource plugin because we could not mock a final class.
    $reflectionProperty->setValue($this->plugin, new class extends SourceResourceBase {
      public function setOffset($offset) {
        return $this;
      }

      public function getResource(DatasetInterface $dataset, string $field_name): mixed
      {
        $resource = fopen('php://temp', 'r+');
        return $resource;
      }

      public function getResourceBaseFieldDefinition(array $source_plugin_definition): BaseFieldDefinition {
        return BaseFieldDefinition::create('string')
          ->setLabel('Dummy field')
          ->setDescription('A dummy field for testing purposes.');
      }
    });
  }

  /**
   * Tests the fetchAndYieldData method.
   *
   * @covers ::fetchAndYieldData
   */
  public function testFetchAndYieldData(): void {
    $dataset = $this->createMock(DatasetInterface::class);

    $this->plugin->method('getJsonFromResource')
      ->willReturn([
        "jsonapi" =>  [
          "version" =>  "1.0",
          "meta" => [
              "links" => [
                  "self" => [
                      "href" => "http://jsonapi.org/format/1.0/"
                  ]
              ],
          ],
          "parsed" => true
        ],
        'data' => [
          [
            'id' => '1',
            'type' => 'type1',
            'attributes' => [
              'field' => 'value',
            ],
          ],
        ],
      ]);

    $result = iterator_to_array($this->invokeProtectedMethod('fetchAndYieldData', [$dataset]));

    $expected = [
      new DatasetData([
        'id' => '1',
        'type' => 'type1',
        'field' => 'value',
      ]),
    ];

    $this->assertEquals($expected, $result);
  }

  /**
   * Test getOffsetFromNextPage method.
   *
   * @covers ::getOffsetFromNextPage
   */
  public function testGetOffsetFromNextPage(): void {
    $url = 'http://example.com/api/resource?page[offset]=10&page[limit]=5';
    $result = $this->invokeProtectedMethod('getOffsetFromNextPage', [$url]);
    $this->assertEquals(10, $result);

    $url_no_offset = 'http://example.com/api/resource?page[limit]=5';
    $result_no_offset = $this->invokeProtectedMethod('getOffsetFromNextPage', [$url_no_offset]);
    $this->assertEquals(0, $result_no_offset);

    $url_no_params = 'http://example.com/api/resource';
    $result_no_params = $this->invokeProtectedMethod('getOffsetFromNextPage', [$url_no_params]);
    $this->assertEquals(0, $result_no_params);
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
    $reflection = new \ReflectionClass(JsonApiSource::class);
    $method = $reflection->getMethod($methodName);
    $method->setAccessible(true);

    return $method->invokeArgs($this->plugin, $parameters);
  }

}
