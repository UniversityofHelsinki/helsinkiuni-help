<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetSource;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\data_pipelines\Attribute\DatasetSource;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Plugin\DatasetSource\SourceDeriver;
use Drupal\data_pipelines\Source\DatasetSourceBase;
use Drupal\data_pipelines\Traits\FieldValueTrait;

/**
 * Provides a dataset source plugin for sitemap XML data.
 *
 * This source plugin is designed specifically for crawling `sitemap.xml`
 * resources. It supports both simple sitemaps and nested sitemap indexes and
 * yields one dataset record per `<url>` entry.
 *
 * The sitemap XML is expected to use one or both of the following standard
 * structures:
 * - `<urlset><url><loc>...</loc><lastmod>...</lastmod></url></urlset>`
 * - `<sitemapindex><sitemap><loc>...</loc></sitemap></sitemapindex>`
 *
   * Behaviour:
   * - The initial sitemap URL is provided by the `sitemap_xml_uri` field
   *   configured on the dataset (derived from source format: sitemap_xml:uri).
 * - The source loads the root sitemap via the standard resource mechanism
 *   (`getResource($dataset)`), parses it with `simplexml_load_string`, and
 *   then recursively follows nested sitemap indexes.
 * - Each discovered `<url>` entry is converted into a `DatasetData` object
 *   containing at least `loc` and `lastmod` fields.
 * - All URLs from the sitemap are yielded. Use pipeline-level filtering with
 *   the `skip_pattern` transform plugin to filter URLs if needed.
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetSource
 */
#[DatasetSource(
  id: 'sitemap_xml',
  label: new TranslatableMarkup('Sitemap XML'),
  deriver: SourceDeriver::class,
)]
class SitemapXmlSource extends DatasetSourceBase {

  use FieldValueTrait;

  /**
   * Set the plugin configuration.
   *
   * This helper allows tests and calling code to provide a full configuration
   * array without going through the plugin manager.
   *
   * @param array $configuration
   *   The configuration array for the plugin instance.
   *
   * @return $this
   *   The called plugin instance.
   */
  public function setConfiguration(array $configuration): static {
    $this->configuration = $configuration;

    return $this;
  }

  /**
   * Get a field value from a content entity in a sitemap‑safe way.
   *
   * This overrides the static trait helper for this plugin so that we can
   * safely read the `sitemap_xml_uri` link field even when its runtime
   * representation is an array (for example when the entity has been hydrated
   * from a HAL/REST export). For all other fields this mirrors the default
   * trait behaviour.
   *
   * @param \Drupal\Core\Entity\ContentEntityInterface $entity
   *   The entity that contains the field.
   * @param string $field_name
   *   The field name to read.
   * @param string|null $main_property_name
   *   Optional override for the main property on the field item.
   *
   * @return mixed
   *   The resolved field value or NULL if it cannot be determined.
   */
  public function getFieldValue(ContentEntityInterface $entity, string $field_name, ?string $main_property_name = NULL) {
    // When the entity is a real fieldable entity (the normal case), its field
    // is a FieldItemList object that exposes getFieldDefinition(). However,
    // when the entity has been constructed from an exported array, the
    // property may be a plain PHP array instead. In that case we fall back
    // to reading from the raw array structure.
    $field = $entity->{$field_name} ?? NULL;

    // Handle the "array" representation first (e.g. HAL/REST data).
    if (is_array($field)) {
      $first = reset($field);
      if (is_array($first)) {
        // Link fields (like xml_uri) store the URI under the "uri" key.
        if (isset($first['uri'])) {
          return $first['uri'];
        }
        // Fallback for other field types that follow the "value" convention.
        if (isset($first['value'])) {
          return $first['value'];
        }
      }

      return NULL;
    }

    // Default behaviour for normal entity field objects, mirroring the
    // original FieldValueTrait implementation.
    /** @var \Drupal\Core\Field\BaseFieldDefinition $field_definition */
    $field_definition = $field->getFieldDefinition();
    $main_property_name = $main_property_name ?? $field_definition->getMainPropertyName();

    return $field->{$main_property_name};
  }

  /**
   * {@inheritdoc}
   */
  public function extractDataFromDataSet(DatasetInterface $dataset): \Generator {
    // Read the sitemap URL from the sitemap_xml_uri field on the dataset.
    // The field name is derived from the source format:
    // sitemap_xml:uri -> sitemap_xml_uri.
    $root_url = $this->getFieldValue($dataset, 'sitemap_xml_uri');
    if (empty($root_url)) {
      // Dataset is not configured with a sitemap URL, nothing to process.
      yield from [];
      return;
    }

    // Load and parse the root sitemap document using the same HTTP based
    // loader that is used for child sitemaps.
    $root = $this->loadChildSitemap($root_url);
    if (!$root instanceof \SimpleXMLElement) {
      // Failed to load or parse the root sitemap, nothing to yield.
      yield from [];
      return;
    }

    // Recursively traverse the sitemap tree and yield all URL items.
    yield from $this->traverseSitemap($root);
  }

  /**
   * Recursively traverse sitemap and sitemap index structures.
   *
   * This helper processes both `<urlset>` and `<sitemapindex>` structures:
   * - For `<urlset>`, it yields each `<url>` entry.
   * - For `<sitemapindex>`, it follows each `<sitemap><loc>` reference,
   *   loads that child sitemap over HTTP, and recursively traverses it.
   *
   * @param \SimpleXMLElement $xml
   *   The current sitemap XML element.
   *
   * @return \Generator
   *   A generator yielding `DatasetData` objects for each URL.
   */
  protected function traverseSitemap(\SimpleXMLElement $xml): \Generator {
    // Handle regular urlset first: <urlset><url>...</url></urlset>.
    if ($xml->getName() === 'urlset' || isset($xml->url)) {
      foreach ($xml->url as $url_element) {
        $url = (string) ($url_element->loc ?? '');
        if ($url === '') {
          continue;
        }

        $lastmod = (string) ($url_element->lastmod ?? '');

        // Convert the sitemap entry into a flat associative array so that
        // downstream transforms can work with simple string fields.
        $record = [
          'loc' => $url,
          'lastmod' => $lastmod,
        ];

        yield new DatasetData($record);
      }
    }

    // Handle sitemap index: <sitemapindex><sitemap><loc>...</loc></sitemap>.
    if ($xml->getName() === 'sitemapindex' || isset($xml->sitemap)) {
      foreach ($xml->sitemap as $sitemap_element) {
        $child_loc = (string) ($sitemap_element->loc ?? '');
        if ($child_loc === '') {
          continue;
        }

        // Load and parse the child sitemap. Any failures are ignored to
        // ensure that one broken child sitemap does not stop the whole
        // dataset from processing.
        $child_xml = $this->loadChildSitemap($child_loc);
        if ($child_xml instanceof \SimpleXMLElement) {
          yield from $this->traverseSitemap($child_xml);
        }
      }
    }
  }

  /**
   * Load a child sitemap document from the given URL.
   *
   * This method performs a simple GET request using Drupal's HTTP client. It
   * is intentionally minimal and does not implement caching as sitemap files
   * are usually small and infrequently updated compared to the overall
   * pipeline execution schedule.
   *
   * @param string $url
   *   The URL of the child sitemap document.
   *
   * @return \SimpleXMLElement|null
   *   The parsed child sitemap document or NULL on failure.
   */
  protected function loadChildSitemap(string $url): ?\SimpleXMLElement {
    try {
      $client = \Drupal::httpClient();
      $response = $client->request('GET', $url, [
        // In production, certificate verification is enabled. In other
        // environments, it is disabled to simplify local development.
        'verify' => getenv('ENVIRONMENT_NAME') === 'production' ? TRUE : FALSE,
      ]);
      $body = (string) $response->getBody();
      if ($body === '') {
        return NULL;
      }

      $xml = @simplexml_load_string($body);
      return $xml instanceof \SimpleXMLElement ? $xml : NULL;
    }
    catch (\Exception $e) {
      // Log the error but do not interrupt processing for other child
      // sitemaps.
      $this->loggerChannel->error('Failed to load child sitemap @url: @message', [
        '@url' => $url,
        '@message' => $e->getMessage(),
      ]);
      return NULL;
    }
  }

}
