<?php

declare(strict_types=1);

// phpcs:ignore PHPCompatibility.Keywords.ForbiddenNamesAsDeclared.resourceFound
namespace Drupal\unihelp_data_pipelines\Source\Resource;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Source\Resource\SourceResourceBase;
use Drupal\link\LinkItemInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Provides a resource class for fetching data from a JSON:API URI.
 *
 * This class retrieves remote dataset content from a JSON:API endpoint using
 * HTTP requests. It supports caching, pagination, and configurable batch size.
 * The resource is returned as a PHP stream for further processing.
 *
 * @package Drupal\unihelp_data_pipelines\Source\Resource
 */
final class JsonApiUri extends SourceResourceBase {

  /**
   * The HTTP client for making remote requests.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected $client;

  /**
   * The cache backend service for storing fetched data.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected $cacheBackend;

  /**
   * The time service for calculating cache expiration times.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * The cache lifetime in seconds.
   *
   * @var int
   */
  protected $cacheLifetime;

  /**
   * The current offset for paginated requests.
   *
   * Used in the JSON:API page[offset] query parameter to skip a number
   * of items in the result set.
   *
   * @var int
   */
  protected $offset;

  /**
   * The maximum number of items to fetch per request.
   *
   * Used in the JSON:API page[limit] query parameter. Defaults to the
   * value of the 'data_pipelines_items_per_batch' setting.
   *
   * @var int
   */
  protected $limit;

  /**
   * Constructs a JsonApiUri resource object.
   *
   * @param \GuzzleHttp\ClientInterface $client
   *   The HTTP client service for making remote requests.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   The cache backend service for storing fetched data.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service for calculating cache expiration.
   * @param int $cache_lifetime
   *   The cache lifetime in seconds for storing remote data.
   */
  public function __construct(ClientInterface $client, CacheBackendInterface $cache_backend, TimeInterface $time, int $cache_lifetime) {
    $this->client = $client;
    $this->cacheBackend = $cache_backend;
    $this->time = $time;
    $this->cacheLifetime = $cache_lifetime;
    $this->offset = 0;
    $this->limit = Settings::get('data_pipelines_items_per_batch', 10);
  }

  /**
   * Sets the pagination offset for fetching resources.
   *
   * This determines the starting position in the result set when making
   * paginated requests to the JSON:API endpoint.
   *
   * @param int $offset
   *   The number of items to skip from the beginning of the result set.
   */
  public function setOffset(int $offset): void {
    $this->offset = $offset;
  }

  /**
   * {@inheritdoc}
   *
   * Defines the base field for storing the remote JSON:API endpoint URL.
   * This creates a link field that only accepts external URLs (no internal
   * Drupal paths) and disables the title field since it's not needed for
   * API endpoints.
   */
  public function getResourceBaseFieldDefinition(array $source_plugin_definition): BaseFieldDefinition {
    return BaseFieldDefinition::create('link')
      ->setLabel(new TranslatableMarkup('Remote URL'))
      ->setDescription(new TranslatableMarkup('The URL of the remote dataset.'))
      ->setRequired(TRUE)
      ->setSettings([
        'link_type' => LinkItemInterface::LINK_EXTERNAL,
        'title' => DRUPAL_DISABLED,
      ])
      ->setDisplayOptions('form', [
        'type' => 'link_default',
      ]);
  }

  /**
   * {@inheritdoc}
   *
   * Retrieves dataset resource from a remote JSON:API endpoint. Operations:
   * - Checks the cache for previously fetched data based on offset and limit.
   * - Adds pagination parameters to the URI.
   * - Attempts to authenticate using a pipeline-specific API key if configured.
   * - Fetches the data via HTTP GET request.
   * - Caches the response for subsequent requests.
   * - Converts the response data to a PHP stream resource.
   *
   * API key configuration:
   * The method looks for a settings variable named 'x_api_key_{pipeline_name}'
   * where {pipeline_name} is the machine name of the data pipeline. This allows
   * different pipelines to use different API keys for authentication.
   *
   * @param \Drupal\data_pipelines\Entity\DatasetInterface $dataset
   *   The dataset entity containing the source URI and configuration.
   * @param string $field_name
   *   The field name containing the URI value.
   *
   * @return resource|null
   *   A PHP stream resource containing the fetched data, or NULL on failure.
   */
  public function getResource(DatasetInterface $dataset, string $field_name): mixed {
    if (!empty($uri = self::getFieldValue($dataset, $field_name))) {
      // Generate cache ID based on dataset, offset, and limit for pagination.
      $cid = sprintf('dataset:%s_%d_%d', $dataset->getMachineName(), $this->offset, $this->limit);

      // Return cached data if available to avoid redundant HTTP requests.
      if ($cached = $this->cacheBackend->get($cid)) {
        return $this->getResourceFromData($cached->data);
      }

      try {
        // Add pagination parameters to the URI.
        $uri = $this->setUriPaging($uri);
        $options = [];

        // Configure API key authentication if available for this pipeline.
        $pipeline_machine_name = $dataset->get('pipeline')->value;

        if ($pipeline_machine_name) {
          // Construct settings variable name: x_api_key_{pipeline_name}.
          $settings_var_name = 'x_api_key_' . $pipeline_machine_name;

          // Add API key to request headers if configured in settings.
          $api_key = Settings::get($settings_var_name);
          if (!empty($api_key)) {
            $options['headers']['x-api-key'] = $api_key;
          }
          else {
            \Drupal::logger('unihelp_data_pipelines')->debug('No API key found for pipeline: @pipeline_machine_name. This might be intentional if the pipeline is not configured to use an API key.', ['@pipeline_machine_name' => $pipeline_machine_name]);
          }
        }

        // Perform HTTP GET request to fetch the remote data.
        $response = $this->client->request('GET', $uri, $options);
        $data = (string) $response->getBody();

        // Cache the fetched data with appropriate tags for cache invalidation.
        $this->cacheBackend->set($cid, $data, $this->time->getCurrentTime() + $this->cacheLifetime, $dataset->getCacheTags());

        return $this->getResourceFromData($data);
      }
      catch (BadResponseException $e) {
        // Log HTTP-specific errors with status code and reason phrase.
        $response = $e->getResponse();
        $dataset->addLogMessage(sprintf('Error fetching %s: %s - %s', $uri, $response->getStatusCode(), $response->getReasonPhrase()));
      }
      catch (GuzzleException $e) {
        // Log general HTTP client errors.
        $dataset->addLogMessage(sprintf('Error fetching %s: %s', $uri, $e->getMessage()));
      }
    }

    // @phpstan-ignore return.type
    return NULL;
  }

  /**
   * Sets or modifies the paging query parameters of the URI.
   *
   * This method adds JSON:API compliant pagination parameters to the URI
   * using the format: ?page[offset]=X&page[limit]=Y.
   *
   * It parses the existing URI, adds or updates the page query parameters,
   * and reconstructs the URI with the updated query string.
   *
   * @param string $uri
   *   The original URI to modify.
   *
   * @return string
   *   The modified URI with pagination parameters.
   */
  protected function setUriPaging(string $uri): string {
    // Parse the URI into components (path, query, fragment, etc.).
    $parts = UrlHelper::parse($uri);

    // Add JSON:API pagination parameters to the query.
    $parts['query']['page']['offset'] = $this->offset;
    $parts['query']['page']['limit'] = $this->limit;

    // Rebuild the query string from the modified query array.
    $query = UrlHelper::buildQuery($parts['query'] ?? []);

    // Reconstruct and return the complete URI with the updated query string.
    return $parts['path'] . (!empty($query) ? '?' . $query : '');
  }

  /**
   * Converts string data into a PHP stream resource.
   *
   * This method creates a temporary in-memory stream resource and writes
   * the provided data to it. The stream pointer is rewound to the beginning
   * so the data can be read from the start. This is useful for creating
   * a file-like resource that can be passed to stream-based processors.
   *
   * @param string $data
   *   The string data to convert into a stream resource.
   *
   * @return resource|null
   *   A readable PHP stream resource containing the data, or NULL if the
   *   temporary stream could not be created.
   */
  protected function getResourceFromData(string $data) {
    // Create a temporary in-memory stream for the data.
    if ($resource = fopen('php://temp', 'r+')) {
      // Write the data to the stream.
      fwrite($resource, $data);

      // Reset the stream pointer to the beginning for reading.
      rewind($resource);

      return $resource;
    }

    return NULL;
  }

}
