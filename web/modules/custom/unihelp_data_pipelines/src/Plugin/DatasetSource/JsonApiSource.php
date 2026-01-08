<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetSource;

use Drupal\Component\Utility\NestedArray;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\data_pipelines\Attribute\DatasetSource;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Plugin\DatasetSource\SourceDeriver;
use Drupal\data_pipelines\Source\DatasetSourceBase;
use Drupal\data_pipelines\Traits\FieldValueTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a DatasetSource plugin that uses json:api as a data source.
 *
 * This class implements functionality to retrieve and process data from
 * endpoints that conform to the json:api specification.
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetSource
 */
#[DatasetSource(
  id: 'json_api',
  label: new TranslatableMarkup('JSON:API'),
  deriver: SourceDeriver::class,
)]
class JsonApiSource extends DatasetSourceBase {

  /**
   * The source resource.
   *
   * @var \Drupal\unihelp_data_pipelines\Source\Resource\JsonApiUri
   */
  protected $sourceResource;

  use FieldValueTrait;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      // Replace the source resource plugin with a modified version.
      $container->get('unihelp_data_pipelines.source_resource.json_api_uri'),
      $container->get('logger.channel.data_pipelines')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function extractDataFromDataSet(DatasetInterface $dataset): \Generator {
    try {
      yield from $this->fetchAndYieldData($dataset);
    }
    catch (\Exception $e) {
      $this->loggerChannel->critical($e->getMessage());
      yield from [];
    }
  }

  /**
   * Fetch data from the JSON:API endpoint and yield DatasetData objects.
   *
   * @param \Drupal\data_pipelines\Entity\DatasetInterface $dataset
   *   The dataset entity.
   *
   * @return \Generator
   *   A generator yielding DatasetData objects.
   */
  protected function fetchAndYieldData(DatasetInterface $dataset): \Generator {
    $offset = 0;
    do {
        // Get the set of JSON:API items indicated from the offset.
        $this->sourceResource->setOffset($offset);
        $json = $this->getJsonFromResource($dataset);

        if (!empty($json['data']) && is_array($json['data'])) {
            foreach ($json['data'] as $record) {
                if (!empty($record['attributes']) && is_array($record['attributes'])) {
                  // Flatten the record to prevent nested fields.
                  $data = NestedArray::mergeDeep([
                    'id' => $record['id'],
                    'type' => $record['type']
                  ], $record['attributes']);
                } else {
                  // The record has been flattened. Use the whole record.
                  // This is usually the case when using "json:api include".
                  $data = $record;
                }
                // Yield a single record as a dataset data item.
                yield new DatasetData($data);
            }
        }

        // Retrieve the next offset.
        $next_offset = $this->getOffsetFromNextPage($json['links']['next']['href'] ?? '');
        $offset = $next_offset > $offset ? $next_offset : 0;
    } while ($next_offset > 0);
  }

  /**
   * Get the json of the resource.
   *
   * @param \Drupal\data_pipelines\Entity\DatasetInterface $dataset
   *   The dataset entity.
   *
   * @return mixed
   *   The decoded JSON data or NULL if not found.
   */
  protected function getJsonFromResource(DatasetInterface $dataset): mixed {
    $resource = $this->getResource($dataset);
    $json = json_decode(stream_get_contents($resource), TRUE);
    fclose($resource);
    return $json;
  }

  /**
   * Get the offset from the next page URL.
   *
   * @param string $nextPageUrl
   *   The next page URL.
   *
   * @return int
   *   The offset value.
   */
  protected function getOffsetFromNextPage(string $nextPageUrl): int {
    $parts = UrlHelper::parse($nextPageUrl);
    return (int) ($parts['query']['page']['offset'] ?? 0);
  }
}