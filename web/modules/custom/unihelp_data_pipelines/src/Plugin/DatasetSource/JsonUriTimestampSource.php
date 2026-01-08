<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetSource;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\data_pipelines\Attribute\DatasetSource;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Plugin\DatasetSource\SourceDeriver;
use Drupal\data_pipelines\Source\DatasetSourceBase;
use Drupal\data_pipelines\Traits\FieldValueTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a DatasetSource plugin using timestamp-based pagination.
 *
 * This class implements functionality to retrieve and process data from
 * endpoints that use timestamp-based pagination. It loads all items starting
 * from timestamp 0, using the dataset's batch_size for pagination.
 *
 * IMPORTANT: The API treats the timestamp parameter as "after" (exclusive),
 * meaning it returns items with timestamps greater than the provided value.
 * This is an unusual API design - most APIs use "greater than or equal" (>=).
 * Because of this, we use the highest timestamp directly (not +1) for the
 * next request, as the API already handles the exclusion internally.
 *
 * CACHING REQUIREMENT:
 * This implementation includes caching (30-minute TTL) because the Data
 * Pipelines framework calls extractDataFromDataSet() multiple times during
 * processing:
 * 1. Queueing phase: The framework iterates through all data to create queue
 *    items for batch processing (Dataset::queueProcessing()).
 * 2. Processing phase: The framework iterates through data again to process
 *    queued items (Dataset::process()).
 * 3. Additional iterations: TransformValidDataIterator may iterate multiple
 *    times for validation and transformation.
 *
 * Since PHP generators cannot be rewound, each call to extractDataFromDataSet()
 * creates a new generator that fetches all data from the API. Without caching,
 * this would result in redundant API calls (e.g., 9+ identical requests as
 * observed in logs). The cache ensures that subsequent calls within the TTL
 * period return cached data instead of making redundant API requests.
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetSource
 */
#[DatasetSource(
  id: 'json_uri_timestamp',
  label: new TranslatableMarkup('JSON URI (Timestamp)'),
  deriver: SourceDeriver::class,
)]
class JsonUriTimestampSource extends DatasetSourceBase {

  /**
   * The source resource.
   *
   * @var \Drupal\unihelp_data_pipelines\Source\Resource\JsonUriTimestamp
   */
  protected $sourceResource;

  /**
   * The state service for storing last timestamp.
   *
   * @var \Drupal\Core\State\StateInterface
   *
   * @todo Re-implement incremental updates using state to store last processed
   *   timestamp once content importing is confirmed to be working correctly
   *   without it. This will allow resuming from the last processed timestamp
   *   instead of always starting from 0, improving performance for large
   *   datasets.
   */
  protected StateInterface $state;

  /**
   * The cache backend service for storing fetched data.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected CacheBackendInterface $cacheBackend;

  /**
   * The time service for calculating cache expiration times.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected TimeInterface $time;

  /**
   * Cache lifetime in seconds (30 minutes).
   *
   * @var int
   */
  protected const CACHE_LIFETIME = 1800;

  use FieldValueTrait;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('unihelp_data_pipelines.source_resource.json_uri_timestamp'),
      $container->get('logger.channel.data_pipelines')
    );
    $instance->state = $container->get('state');
    $instance->cacheBackend = $container->get('cache.default');
    $instance->time = $container->get('datetime.time');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function extractDataFromDataSet(DatasetInterface $dataset): \Generator {
    try {
      // Check cache first to avoid redundant API calls.
      $cache_id = $this->getCacheId($dataset);
      $cached = $this->cacheBackend->get($cache_id);

      if ($cached && $cached->data) {
        $this->loggerChannel->info('Returning cached data for dataset @id', [
          '@id' => $dataset->id(),
        ]);
        // Yield cached items.
        foreach ($cached->data as $item_data) {
          yield new DatasetData($item_data);
        }
        return;
      }

      // Cache miss - fetch data from API.
      $all_items = [];
      foreach ($this->fetchAndYieldData($dataset) as $item) {
        $all_items[] = $item->getArrayCopy();
        yield $item;
      }

      // Store in cache for subsequent calls.
      if (!empty($all_items)) {
        $cache_expire = $this->time->getCurrentTime() + self::CACHE_LIFETIME;
        $this->cacheBackend->set(
          $cache_id,
          $all_items,
          $cache_expire,
          $dataset->getCacheTags()
        );
        $this->loggerChannel->info('Cached @count items for dataset @id (TTL: @ttl minutes)', [
          '@count' => count($all_items),
          '@id' => $dataset->id(),
          '@ttl' => self::CACHE_LIFETIME / 60,
        ]);
      }
    }
    catch (\Exception $e) {
      $this->loggerChannel->critical($e->getMessage());
      yield from [];
    }
  }

  /**
   * Fetch data from the JSON endpoint and collect all items.
   *
   * This method implements timestamp-based pagination to load all items:
   * - Starts from timestamp 0.
   * - Fetches data in batches using the dataset's batch_size as limit.
   * - Extracts the highest timestamp from returned items.
   * - Uses highest_timestamp directly (not +1) for the next request.
   *   NOTE: The API treats timestamp as "after" (exclusive), so it already
   *   excludes items with that exact timestamp. Adding +1 would skip items.
   * - Continues until no items are returned.
   * - Collects all items in memory and yields them at the end.
   *
   * @param \Drupal\data_pipelines\Entity\DatasetInterface $dataset
   *   The dataset entity.
   *
   * @return \Generator
   *   A generator that yields DatasetData objects.
   */
  protected function fetchAndYieldData(DatasetInterface $dataset): \Generator {
    // Get batch size from dataset configuration.
    $batch_size = (int) ($dataset->get('batch_size')->value ?? 10);
    $this->sourceResource->setLimit($batch_size);

    // Get base URI from dataset.
    $base_uri = $this->getFieldValue($dataset, 'json_uri_timestamp_uri');
    if (empty($base_uri)) {
      yield from [];
      return;
    }

    // Start from timestamp 0.
    // @todo Once content importing is confirmed working, restore incremental
    //   updates by reading last processed timestamp from state:
    //   $state_key = 'data_pipelines.' . $dataset->getMachineName() .
    //   '.last_timestamp';
    //   $current_timestamp = $this->state->get($state_key, 0);
    $current_timestamp = 0;
    $all_items = [];

    // Pagination loop to collect all items.
    do {
      // Set the current timestamp for this request.
      $this->sourceResource->setTimestamp($current_timestamp);

      // Construct URL for logging.
      $url = $this->buildUrl($base_uri, $current_timestamp, $batch_size);
      $this->loggerChannel->info('Requested URL: @url', [
        '@url' => $url,
      ]);

      // Fetch the JSON data from the resource.
      $json = $this->getJsonFromResource($dataset);

      // Track the highest timestamp from this batch.
      $highest_timestamp = $current_timestamp;
      $item_count = 0;

      // Process the response if it contains data.
      if (!empty($json) && is_array($json)) {
        // Reduce the response payload into a flat list of entity records.
        $records = $this->extractRecords($json);

        // Track if any items have timestamps for pagination.
        $items_with_timestamps = 0;
        // Process each item in the response.
        foreach ($records as $record) {
          if (is_array($record)) {
            // Extract timestamp from the record.
            if (isset($record['timestamp'])) {
              $items_with_timestamps++;
              $item_timestamp = (int) $record['timestamp'];
              if ($item_timestamp > $highest_timestamp) {
                $highest_timestamp = $item_timestamp;
              }
            }

            // Collect item in memory.
            $all_items[] = new DatasetData($record);
            $item_count++;
          }
        }

        // Log item count received.
        $this->loggerChannel->info('Received @count items', [
          '@count' => $item_count,
        ]);

        // Prepare for the next iteration.
        // IMPORTANT: The API treats timestamp parameter as "after" (exclusive),
        // meaning it returns items with timestamp > provided_value.
        // Therefore, we use highest_timestamp directly (not +1) because the
        // API already excludes items with that exact timestamp. Adding +1
        // would cause us to skip items that should be fetched.
        //
        // Safety check: If highest_timestamp didn't increase, this could mean:
        // 1. Items don't have timestamp fields (can't paginate properly)
        // 2. All timestamps are <= current_timestamp (violates API spec)
        //
        // In both cases, we increment to make progress and avoid infinite loop.
        // However, if NO items have timestamps, we should break after this
        // batch since we can't paginate without timestamps.
        if ($highest_timestamp <= $current_timestamp) {
          if ($items_with_timestamps === 0 && $item_count > 0) {
            // No items have timestamps - we can't paginate properly.
            // Log warning and break to avoid infinite loop.
            $this->loggerChannel->warning(
              'Received @count items but none have timestamp fields. Cannot paginate further. Stopping.',
              [
                '@count' => $item_count,
              ]
            );
            break;
          }
          else {
            // Items have timestamps but none are > current_timestamp.
            // This shouldn't happen per API spec, but increment to make
            // progress.
            $this->loggerChannel->warning(
              'No timestamp progression detected (current: @current, highest: @highest, items with timestamps: @with_ts). Incrementing to avoid infinite loop.',
              [
                '@current' => $current_timestamp,
                '@highest' => $highest_timestamp,
                '@with_ts' => $items_with_timestamps,
              ]
            );
            $current_timestamp = $current_timestamp + 1;
          }
        }
        else {
          $current_timestamp = $highest_timestamp;
        }

        // Stop if no items were returned.
        if ($item_count === 0) {
          break;
        }
      }
      else {
        $this->loggerChannel->debug('Total items collected: @count', [
          '@count' => count($all_items),
        ]);
        // No data returned, stop pagination.
        break;
      }
    } while (TRUE);

    // @todo Once incremental updates are restored, store the highest
    //   processed timestamp in state after successful processing:
    //   $state_key = 'data_pipelines.' . $dataset->getMachineName()
    //   . '.last_timestamp';
    //   $this->state->set($state_key, $highest_timestamp);
    // Yield all collected items.
    foreach ($all_items as $item) {
      yield $item;
    }
  }

  /**
   * Build URL with timestamp and limit query parameters.
   *
   * @param string $base_uri
   *   The base URI from the dataset.
   * @param int $timestamp
   *   The timestamp parameter.
   * @param int $limit
   *   The limit parameter.
   *
   * @return string
   *   The constructed URL with query parameters.
   */
  protected function buildUrl(string $base_uri, int $timestamp, int $limit): string {
    // Parse the URI into components.
    $parts = UrlHelper::parse($base_uri);

    // Add timestamp and limit pagination parameters to the query.
    $parts['query']['timestamp'] = $timestamp;
    $parts['query']['limit'] = $limit;

    // Rebuild the query string from the modified query array.
    $query = UrlHelper::buildQuery($parts['query'] ?? []);

    // Reconstruct and return the complete URI with the updated query string.
    return $parts['path'] . (!empty($query) ? '?' . $query : '');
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
    if ($resource === NULL) {
      return NULL;
    }
    $json = json_decode(stream_get_contents($resource), TRUE);
    fclose($resource);
    return $json;
  }

  /**
   * Normalize the API response into a list of entity records.
   *
   * The API update introduced an `entities` array that wraps each record.
   * Older responses returned a flat object keyed by entity ID. This helper
   * extracts the entities for both formats so the rest of the pipeline can
   * iterate over a consistent structure.
   *
   * @param array $response
   *   The decoded API response payload.
   *
   * @return array
   *   A numerically indexed array of entity records.
   */
  protected function extractRecords(array $response): array {
    if (isset($response['entities']) && is_array($response['entities'])) {
      return array_values(array_filter($response['entities'], 'is_array'));
    }

    unset($response['parameters']);

    $records = [];
    foreach ($response as $record) {
      if (is_array($record)) {
        $records[] = $record;
      }
    }

    return $records;
  }

  /**
   * Generate a cache ID for the dataset.
   *
   * @param \Drupal\data_pipelines\Entity\DatasetInterface $dataset
   *   The dataset entity.
   *
   * @return string
   *   The cache ID.
   */
  protected function getCacheId(DatasetInterface $dataset): string {
    $base_uri = $this->getFieldValue($dataset, 'json_uri_timestamp_uri');
    $batch_size = (int) ($dataset->get('batch_size')->value ?? 10);
    // Include dataset ID, URI, and batch size in cache key to ensure
    // different datasets or configurations get different cache entries.
    return sprintf(
      'unihelp_data_pipelines:json_uri_timestamp:%d:%s:%d',
      $dataset->id(),
      md5($base_uri),
      $batch_size,
    );
  }

}
