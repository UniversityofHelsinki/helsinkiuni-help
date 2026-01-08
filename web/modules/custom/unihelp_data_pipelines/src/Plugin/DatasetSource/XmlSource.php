<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetSource;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\data_pipelines\Attribute\DatasetSource;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Plugin\DatasetSource\SourceDeriver;
use Drupal\data_pipelines\Source\DatasetSourceBase;
use Drupal\data_pipelines\Traits\FieldValueTrait;

/**
 * Provides a dataset source plugin for XML data.
 *
 * This class allows XML resources to be used as a data source within the
 * Unihelp Data Pipelines module. It handles the loading and parsing
 * of XML content for further processing.
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetSource
 */
#[DatasetSource(
  id: 'xml',
  label: new TranslatableMarkup('XML'),
  deriver: SourceDeriver::class,
)]
class XmlSource extends DatasetSourceBase {
  use FieldValueTrait;

  /**
   * {@inheritdoc}
   */
  public function extractDataFromDataSet(DatasetInterface $dataset): \Generator {
    $resource = $this->getResource($dataset);
    $xml = stream_get_contents($resource);
    $parsed = simplexml_load_string($xml);
    fclose($resource);

    yield from $this->extractChildren($parsed);
  }

  /**
   * Extract the children from the XML element.
   *
   * @param \SimpleXMLElement $xml
   *   The XML element to extract children from.
   *
   * @return \Generator
   *   A generator that yields the extracted child elements.
   */
  private function extractChildren(\SimpleXMLElement $xml): \Generator {
    foreach ($xml->children() as $child) {
      yield new DatasetData((array) $child);
    }
  }

}
