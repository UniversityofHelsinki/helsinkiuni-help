<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Form;

use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\Component\Serialization\Json;
use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Entity\Destination;
use Drupal\unihelp_data_pipelines\Plugin\DatasetDestination\ElasticSearchCustomDestination;
use Elastic\Elasticsearch\Client;

/**
 * A class for building and running batch operations to generate summaries.
 *
 * @package Drupal\unihelp_data_pipelines\Form
 */
class GenerateSummariesBatchOperations {

  use StringTranslationTrait;

  /**
   * The AI provider plugin manager that provides methods for loading provider.
   *
   * @var \Drupal\ai\AiProviderPluginManager|null
   */
  protected static $aiProviderPluginManager = NULL;

  /**
   * The number of items to process in each batch operation.
   */
  const BATCH_SIZE = 5;

  /**
   * Minimum length of body text to consider for summary generation.
   */
  const BODY_MIN_LENGTH = 400;

  /**
   * Maximum number of retry attempts for AI API calls.
   *
   * Used when quota/rate limits are exceeded.
   */
  const MAX_RETRY_ATTEMPTS = 3;

  /**
   * Base delay in seconds for exponential backoff when throttling.
   */
  const BASE_DELAY_SECONDS = 5;

  /**
   * Maximum delay in seconds for exponential backoff when throttling.
   */
  const MAX_DELAY_SECONDS = 60;

  /**
   * Gets the AI provider plugin manager.
   *
   * @return \Drupal\ai\AiProviderPluginManager
   *   The AI provider plugin manager service.
   */
  protected static function getAiProviderManager() {
    if (!isset(self::$aiProviderPluginManager)) {
      self::$aiProviderPluginManager = \Drupal::service('ai.provider');
    }
    return self::$aiProviderPluginManager;
  }

  /**
   * Start the batch processing for generating summaries for a dataset.
   *
   * @param \Drupal\data_pipelines\Entity\DatasetInterface $dataset
   *   The dataset entity for which to generate summaries.
   *
   * @return array
   *   The batch definition array.
   */
  public static function batchForSummaryGeneration(DatasetInterface $dataset) {
    if (!$dataset instanceof DatasetInterface) {
      throw new \InvalidArgumentException('Invalid dataset machine name: ' . $dataset->getMachineName());
    }

    $batch = new BatchBuilder();
    $batch->setTitle(t('Generating summaries for UniHelp datasets'))
      ->setInitMessage(t('Starting summary generation...'))
      ->setProgressive(TRUE)
      ->setProgressMessage(t('Processed @current out of @total items.'))
      ->setErrorMessage(t('An error occurred during summary generation.'))
      ->setFinishCallback([self::class, 'batchFinished']);

    $batch->addOperation([self::class, 'batchProcess'], [
      $dataset->getMachineName(),
      $dataset->getDestinations()[0]->id(),
    ]);

    return $batch->toArray();
  }

  /**
   * Update the document's summaries in Elasticsearch.
   *
   * @param \Elastic\Elasticsearch\Client $client
   *   The Elasticsearch client.
   * @param string $index_name
   *   The name of the Elasticsearch index.
   * @param string $document_id
   *   The ID of the document to update.
   * @param array $summary
   *   The summary data containing 'short_summary' and 'long_summary'.
   *
   * @return bool
   *   TRUE if the update was successful, FALSE otherwise.
   */
  public static function updateDocumentSummary(Client $client, string $index_name, string $document_id, array $summary): bool {
    try {
      $client->update([
        'index' => $index_name,
        'id' => $document_id,
        'body' => [
          'doc' => [
            'summaries' => [
              'short_summary' => $summary['short_summary'],
              'long_summary' => $summary['long_summary'],
            ],
          ],
        ],
      ]);
    }
    catch (\Exception $e) {
      \Drupal::logger('generate_summaries_batch')->error('Error updating summary for document ID @id: @message', [
        '@id' => $document_id,
        '@message' => $e->getMessage(),
      ]);
      return FALSE;
    }

    return TRUE;
  }

  /**
   * Batch process callback for generating summaries for indexed documents.
   *
   * This method processes documents in batches, generating summaries for each
   * document that meets the criteria and updating the Elasticsearch index
   * accordingly.
   *
   * @param string $dataset_id
   *   The machine name of the dataset to process.
   * @param string $destination_id
   *   The ID of the destination configuration.
   * @param array $context
   *   The batch context array, used to store progress and results.
   *
   * @throws \InvalidArgumentException
   *   Thrown if the destination plugin is not valid.
   */
  public static function batchProcess(string $dataset_id, string $destination_id, array &$context): void {
    // Initialize the sandbox and plugins on the first run.
    if (empty($context['sandbox'])) {
      $destination_plugin = Destination::load($destination_id)->getDestinationPlugin();

      if (!$destination_plugin instanceof ElasticSearchCustomDestination) {
        throw new \InvalidArgumentException('No valid destination found for dataset: ' . $dataset_id);
      }

      // Get the elasticsearch client from the destination plugin.
      $client = $destination_plugin->getClient();

      // Get the destination index name based on the dataset machine name.
      $index_name = ($destination_plugin->getConfiguration()['prefix'] ?? '') . $dataset_id;

      $context['sandbox']['current'] = 0;
      $context['sandbox']['client'] = $client;
      $context['sandbox']['index_name'] = $index_name;

      $context['sandbox']['pit_id'] = $client->openPointInTime([
        'index' => $index_name,
        'keep_alive' => '1m',
      ])['id'];

      $context['sandbox']['processed'] = 0;
      $context['sandbox']['search_after'] = NULL;
      $context['sandbox']['total'] = $client->count(['index' => $index_name])['count'];

      // Results are used for reporting in the finished callback and progress.
      $context['results'] = [
        'processed' => 0,
        'total' => $context['sandbox']['total'],
        'failed' => 0,
        'skipped' => 0,
        'throttled' => 0,
      ];

      // Initialize throttling tracking.
      $context['sandbox']['throttle_count'] = 0;
      $context['sandbox']['last_throttle_time'] = 0;
    }

    // Get a slice of documents to process from the point-in-time window.
    $query = [
      'size' => self::BATCH_SIZE,
      'body' => [
        'sort' => [
          '_doc',
        ],
        'pit' => [
          'id' => $context['sandbox']['pit_id'],
          'keep_alive' => '1m',
        ],
      ],
    ];

    // Add search_after for pagination if we have it.
    if (!empty($context['sandbox']['search_after'])) {
      $query['body']['search_after'] = $context['sandbox']['search_after'];
    }

    $response = $context['sandbox']['client']->search($query);
    $hits = $response['hits']['hits'];

    // Process each hit to generate summaries.
    foreach ($hits as $hit) {
      // Skip records with empty body or if summaries field already exists.
      if (!isset($hit['_source']['body']) || empty(trim($hit['_source']['body'])) || isset($hit['_source']['summaries'])) {
        $context['results']['skipped']++;
        continue;
      }

      // Skip records with body length less than 400 characters.
      // Strip html from body before checking length.
      $body_text = strip_tags($hit['_source']['body']);
      if (strlen($body_text) < self::BODY_MIN_LENGTH) {
        $context['results']['skipped']++;
        continue;
      }

      // Generate summary for the record.
      $summary = self::getStructureSummary($hit['_source']['body'], $context);

      if ($summary === FALSE || !is_array($summary) || !isset($summary['short_summary'], $summary['long_summary'])) {
        $context['results']['failed']++;
        continue;
      }

      // Update the document in Elasticsearch with the generated summary.
      $update_success = self::updateDocumentSummary(
        $context['sandbox']['client'],
        $context['sandbox']['index_name'],
        $hit['_id'],
        $summary
      );

      // Update success/failure counts.
      if (!$update_success) {
        $context['results']['failed']++;
      }
      else {
        // Increment processed count.
        $context['results']['processed']++;
      }
    }

    $context['sandbox']['processed'] += count($hits);
    $context['sandbox']['current'] = $context['sandbox']['processed'];
    $context['finished'] = $context['sandbox']['processed'] / $context['sandbox']['total'];

    $context['message'] = t('Processed @current out of @total items.', [
      '@current' => $context['sandbox']['processed'],
      '@total' => $context['sandbox']['total'],
    ]);

    if (empty($hits)) {
      // Close the PIT when done.
      $context['sandbox']['client']->closePointInTime(['id' => $context['sandbox']['pit_id']]);
      $context['finished'] = 1;
      return;
    }

    // Update search_after for the next batch.
    $context['sandbox']['search_after'] = end($hits)['sort'];
  }

  /**
   * Batch finished callback for the Generate Summaries batch operation.
   *
   * This method is called when the batch process completes. It displays a
   * message to the user summarizing the results and logs the outcome.
   * If the batch was not successful, it reports the error and the arguments
   * of the failed operation.
   *
   * @param bool $success
   *   TRUE if the batch completed successfully, FALSE otherwise.
   * @param array $results
   *   An associative array containing the batch results:
   *   - 'processed': The number of items processed.
   *   - 'total': The total number of items.
   *   - 'failed': The number of items that failed to process.
   * @param array $operations
   *   The remaining operations that were not processed if an error occurred.
   * @param string $elapsed
   *   The elapsed time for the batch operation.
   */
  public static function batchFinished(bool $success, array $results, array $operations, string $elapsed): void {
    $messenger = \Drupal::messenger();
    if ($success) {
      $messenger->addMessage(t("\nTotal: @total\nProcessed: @processed\nFailed: @failed\nSkipped: @skipped\nThrottled: @throttled\nElapsed: @elapsed", [
        '@processed' => $results['processed'],
        '@total' => $results['total'],
        '@failed' => $results['failed'],
        '@skipped' => $results['skipped'],
        '@throttled' => $results['throttled'] ?? 0,
        '@elapsed' => $elapsed,
      ]));

      \Drupal::logger('generate_summaries_batch')->info(
        "\nTotal: @total\nProcessed: @processed\nFailed: @failed\nSkipped: @skipped\nThrottled: @throttled\nElapsed: @elapsed", [
          '@processed' => $results['processed'],
          '@total' => $results['total'],
          '@failed' => $results['failed'],
          '@skipped' => $results['skipped'],
          '@throttled' => $results['throttled'] ?? 0,
          '@elapsed' => $elapsed,
        ]);
    }
    else {
      // An error occurred. $operations contains the operations that remained
      // unprocessed. Pick the last operation and report on what happened.
      $error_operation = reset($operations);
      if ($error_operation) {
        $message = t('An error occurred while processing %error_operation with arguments: @arguments', [
          '%error_operation' => print_r($error_operation[0]),
          '@arguments' => print_r($error_operation[1], TRUE),
        ]);
        $messenger->addError($message);
      }
    }
  }

  /**
   * Get the system prompt for summary generation from configuration.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatMessage
   *   The system prompt chat message.
   */
  protected static function createSystemPrompt(): ChatMessage {
    // Get the system prompt for summary_generation_prompt from configuration.
    $config = \Drupal::config('unihelp_data_pipelines.settings');

    // Prepare system prompt.
    $system_prompt = $config->get('summary_generation_prompt') ?? '';

    return new ChatMessage('system', $system_prompt);
  }

  /**
   * Get the user prompt for summary generation.
   *
   * @param string $text
   *   The text to summarize.
   *
   * @return \Drupal\ai\OperationType\Chat\ChatMessage
   *   The user prompt chat message.
   */
  protected static function createUserPrompt(string $text): ChatMessage {
    $user_prompt = 'This is the content to summarize: \n' . $text;

    return new ChatMessage('user', $user_prompt);
  }

  /**
   * Generate summaries for a given text.
   *
   * @param string $text
   *   The text content of the record.
   * @param array $context
   *   The batch context array for tracking throttling state.
   *
   * @return array|bool
   *   An array containing the generated summaries or an error message.
   */
  protected static function getStructureSummary(string $text, ?array &$context = NULL): array|bool {
    if (empty(trim($text))) {
      return FALSE;
    }

    // Check if we've been throttled recently and add progressive delay.
    if ($context && isset($context['sandbox']['throttle_count']) && $context['sandbox']['throttle_count'] > 0) {
      $time_since_throttle = time() - $context['sandbox']['last_throttle_time'];
      $progressive_delay = min($context['sandbox']['throttle_count'] * 2, 30);

      if ($time_since_throttle < $progressive_delay) {
        $additional_delay = $progressive_delay - $time_since_throttle;
        \Drupal::logger('generate_summaries_batch')->info(
          'Applying progressive throttle delay of @delay seconds (throttle count: @count)',
          ['@delay' => $additional_delay, '@count' => $context['sandbox']['throttle_count']]
        );
        sleep($additional_delay);
      }
    }

    $ai_provider_manager = self::getAiProviderManager();

    [
      'provider_id' => $provider_id,
      'model_id' => $model_id,
    ] = $ai_provider_manager->getDefaultProviderForOperationType('chat');

    /** @var \Drupal\ai_provider_azure\Plugin\AiProvider\AzureProvider $provider_instance */
    $provider_instance = $ai_provider_manager->createInstance($provider_id);

    $input = new ChatInput([
      self::createSystemPrompt(),
      self::createUserPrompt($text),
    ]);

    $input->setChatStructuredJsonSchema([
      'name' => 'SummarySchema',
      'strict' => TRUE,
      'schema' => [
        'type' => 'object',
        'properties' => [
          'short_summary' => [
            'type' => 'string',
            'maxLength' => 1000,
          ],
          'long_summary' => [
            'type' => 'string',
            'maxLength' => 8000,
          ],
        ],
        'required' => ['short_summary', 'long_summary'],
        'additionalProperties' => FALSE,
      ],
    ]);

    // Retry logic with exponential backoff for quota/rate limit errors.
    $attempt = 0;

    while ($attempt < self::MAX_RETRY_ATTEMPTS) {
      try {
        $chat_output = $provider_instance->chat($input, $model_id, ['summary_generation_tag']);
        $output = $chat_output->getNormalized();
        return Json::decode($output->getText());
      }
      catch (\Exception $e) {
        $is_quota_error = self::isQuotaOrRateLimitError($e);

        if ($is_quota_error) {
          $attempt++;

          // Calculate exponential backoff delay.
          // Delay: 5, 10, 20 seconds, capped at MAX_DELAY_SECONDS.
          $delay = min(
            self::BASE_DELAY_SECONDS * (2 ** ($attempt - 1)),
            self::MAX_DELAY_SECONDS
          );

          // Update throttling context if available.
          if ($context) {
            $context['sandbox']['throttle_count']++;
            $context['sandbox']['last_throttle_time'] = time();
            $context['results']['throttled']++;
          }

          \Drupal::logger('generate_summaries_batch')->warning(
            'AI API quota/rate limit exceeded. Retrying in @delay seconds (attempt @attempt/@max): @message',
            [
              '@delay' => $delay,
              '@attempt' => $attempt,
              '@max' => self::MAX_RETRY_ATTEMPTS,
              '@message' => $e->getMessage(),
            ]
          );

          sleep($delay);
          continue;
        }

        \Drupal::logger('generate_summaries_batch')->error('Error generating summary for record: @message', [
          '@message' => $e->getMessage(),
        ]);

        return FALSE;
      }
    }

    return FALSE;
  }

  /**
   * Determines if an exception represents a quota or rate limit error.
   *
   * @param \Exception $exception
   *   The exception to check.
   *
   * @return bool
   *   TRUE if the exception represents a quota or rate limit error.
   */
  protected static function isQuotaOrRateLimitError(\Exception $exception): bool {
    $message = strtolower($exception->getMessage());

    if (strpos($message, 'request rate limit has been exceeded') !== FALSE) {
      return TRUE;
    }

    if (strpos($message, 'rate limit exceeded') !== FALSE) {
      return TRUE;
    }

    return FALSE;
  }

}
