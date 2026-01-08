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
 * Provides a resource class for fetching data from a JSON URI.
 *
 * This class retrieves remote dataset content using timestamp-based
 * pagination. It supports caching, API key authentication, and configurable
 * batch size. The resource is returned as a PHP stream for processing.
 *
 * @package Drupal\unihelp_data_pipelines\Source\Resource
 */
final class JsonUriTimestamp extends SourceResourceBase {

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
   * The current timestamp for paginated requests.
   *
   * Used as a starting point to fetch items from the API.
   * Items with timestamps >= this value will be returned.
   *
   * @var int
   */
  protected $timestamp;

  /**
   * The maximum number of items to fetch per request.
   *
   * @var int
   */
  protected $limit;

  /**
   * Constructs a JsonUriTimestamp resource object.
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
    $this->timestamp = 0;
    $this->limit = Settings::get('data_pipelines_items_per_batch', 10);
  }

  /**
   * Sets the timestamp for fetching resources.
   *
   * This determines the starting timestamp for the result set when making
   * paginated requests to the API endpoint.
   *
   * @param int $timestamp
   *   The timestamp from which to start fetching items.
   */
  public function setTimestamp(int $timestamp): void {
    $this->timestamp = $timestamp;
  }

  /**
   * Sets the limit for fetching resources.
   *
   * This determines the maximum number of items to fetch per request.
   *
   * @param int $limit
   *   The maximum number of items to fetch per request.
   */
  public function setLimit(int $limit): void {
    $this->limit = $limit;
  }

  /**
   * {@inheritdoc}
   *
   * Defines the base field for storing the remote JSON endpoint URL.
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
   * Retrieves dataset resource from a remote JSON endpoint. Operations:
   * - Checks cache for previously fetched data (timestamp and limit).
   * - Adds pagination parameters (timestamp and limit) to the URI.
   * - Authenticates using a pipeline-specific API key if configured.
   * - Fetches the data via HTTP GET request.
   * - Caches the response for subsequent requests.
   * - Converts the response data to a PHP stream resource.
   *
   * API key configuration:
   * The method looks for a settings variable named
   * 'x_api_key_{pipeline_name}' where {pipeline_name} is the machine name
   * of the data pipeline. This allows different pipelines to use different
   * API keys for authentication.
   *
   * @param \Drupal\data_pipelines\Entity\DatasetInterface $dataset
   *   The dataset entity containing the source URI and configuration.
   * @param string $field_name
   *   The field name containing the URI value.
   *
   * @return resource|null
   *   A PHP stream resource containing fetched data, or NULL on failure.
   */
  public function getResource(DatasetInterface $dataset, string $field_name): mixed {
    if (!empty($uri = self::getFieldValue($dataset, $field_name))) {
      // Generate cache ID based on dataset, timestamp, and limit.
      $cid = sprintf('dataset:%s_%d_%d', $dataset->getMachineName(), $this->timestamp, $this->limit);

      // Return cached data if available to avoid redundant HTTP requests.
      if ($cached = $this->cacheBackend->get($cid)) {
        return $this->getResourceFromData($cached->data);
      }

      try {
        // Add pagination parameters to the URI.
        $uri = $this->setUriPaging($uri);
        $options = [];

        // Set a longer timeout for slow APIs (5 minutes).
        $options['timeout'] = 300;
        $options['connect_timeout'] = 30;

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
            $message = 'No API key found for pipeline: @pipeline. ';
            $message .= 'This might be intentional if the pipeline is ';
            $message .= 'not configured to use an API key.';
            \Drupal::logger('unihelp_data_pipelines')->debug($message, [
              '@pipeline' => $pipeline_machine_name,
            ]);
          }
        }

        // Log the request start time and URL.
        $request_start = microtime(TRUE);
        \Drupal::logger('unihelp_data_pipelines')->debug('[HTTP Request] Fetching: @uri', [
          '@uri' => $uri,
        ]);

        // Perform HTTP GET request to fetch the remote data.
        $response = $this->client->request('GET', $uri, $options);
        $data = (string) $response->getBody();

        // Log request completion time.
        $request_time = round((microtime(TRUE) - $request_start) * 1000);
        \Drupal::logger('unihelp_data_pipelines')->debug('[HTTP Request] Completed in @time ms, received @size bytes', [
          '@time' => $request_time,
          '@size' => strlen($data),
        ]);

        // Cache the fetched data with tags for cache invalidation.
        $cache_expire = $this->time->getCurrentTime() + $this->cacheLifetime;
        $this->cacheBackend->set(
          $cid,
          $data,
          $cache_expire,
          $dataset->getCacheTags()
        );

        return $this->getResourceFromData($data);
      }
      catch (BadResponseException $e) {
        // Log HTTP-specific errors with status code and reason phrase.
        $response = $e->getResponse();
        $error_msg = sprintf(
          'Error fetching %s: %s - %s',
          $uri,
          $response->getStatusCode(),
          $response->getReasonPhrase()
        );
        $dataset->addLogMessage($error_msg);
        \Drupal::logger('unihelp_data_pipelines')->error('[HTTP Request] @error', [
          '@error' => $error_msg,
        ]);
      }
      catch (GuzzleException $e) {
        // Log general HTTP client errors (including timeouts).
        $error_msg = sprintf(
          'Error fetching %s: %s',
          $uri,
          $e->getMessage()
        );
        $dataset->addLogMessage($error_msg);

        // Check if it's a timeout error.
        if (strpos($e->getMessage(), 'timed out') !== FALSE ||
            strpos($e->getMessage(), 'timeout') !== FALSE) {
          \Drupal::logger('unihelp_data_pipelines')->warning('[HTTP Request] Timeout error after 300s: @uri', [
            '@uri' => $uri,
          ]);
        }
        else {
          \Drupal::logger('unihelp_data_pipelines')->error('[HTTP Request] @error', [
            '@error' => $error_msg,
          ]);
        }
      }
    }

    // @phpstan-ignore return.type
    return NULL;
  }

  /**
   * Sets or modifies the paging query parameters of the URI.
   *
   * This method adds timestamp and limit pagination parameters to the URI.
   * It parses the existing URI, adds or updates the query parameters,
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

    // Add timestamp-based pagination parameters to the query.
    $parts['query']['timestamp'] = $this->timestamp;
    $parts['query']['limit'] = $this->limit;

    // Rebuild the query string from the modified query array.
    $query = UrlHelper::buildQuery($parts['query'] ?? []);

    // Reconstruct and return the complete URI with the updated query string.
    return $parts['path'] . (!empty($query) ? '?' . $query : '');
  }

  /**
   * Converts string data into a PHP stream resource.
   *
   * This method creates a temporary in-memory stream resource and writes
   * the provided data to it. The stream pointer is rewound to the
   * beginning so the data can be read from the start. This is useful for
   * creating a file-like resource that can be passed to stream-based
   * processors.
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
