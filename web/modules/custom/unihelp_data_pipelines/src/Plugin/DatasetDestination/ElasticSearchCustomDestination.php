<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetDestination;

use Drupal\ai\OperationType\Embeddings\EmbeddingsInput;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\data_pipelines\Attribute\DatasetDestination;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines_elasticsearch\Plugin\DatasetDestination\ElasticSearchDestination;

/**
 * A class for providing elasticsearch endpoint as an output.
 *
 * Provides a custom implementation of the elasticsearch destination plugin
 * with modifications to the indexing and cleanup methods.
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetDestination
 */
#[DatasetDestination(
  id: 'unihelp_elasticsearch',
  label: new TranslatableMarkup('Elasticsearch Unihelp'),
  description: new TranslatableMarkup('Writes datasets to a elasticsearch index'),
)]
class ElasticSearchCustomDestination extends ElasticSearchDestination implements ContainerFactoryPluginInterface {

  /**
   * The AI provider plugin manager that provides methods for loading provider.
   *
   * @var \Drupal\ai\AiProviderPluginManager|null
   */
  protected static $aiProviderPluginManager = NULL;

  /**
   * Gets the AI provider plugin manager.
   *
   * @return \Drupal\ai\AiProviderPluginManager
   *   The AI provider plugin manager service.
   */
  protected function getAiProviderManager() {
    if (!isset(self::$aiProviderPluginManager)) {
      self::$aiProviderPluginManager = \Drupal::service('ai.provider');
    }
    return self::$aiProviderPluginManager;
  }

  /**
   * {@inheritdoc}
   */
  public function processChunk(DatasetInterface $dataset, array $chunk): bool {
    $aiProviderManager = $this->getAiProviderManager();

    $index_id = ($this->configuration['prefix'] ?? '') . $dataset->getMachineName();

    try {
      $bulk = [
        'index' => $index_id,
        'body' => [],
      ];
      foreach ($chunk as $item) {
        if (!$item instanceof DatasetData) {
          continue;
        }

        $item_data = $item->getArrayCopy();

        if (!empty($item_data['embeddings'])) {
          if (Settings::get('disable_vector_embeddings_generation', FALSE)) {
            // Disable embedding generation for testing or other debug purposes.
            $item_data['embeddings'] = [];
          }
          else {
            $item_data['embeddings'] = $this->processEmbeddingChunks($item_data['embeddings'], $aiProviderManager);
          }
        }

        $bulk['body'][] = [
          'index' => [
            '_id' => $item_data['_id'],
          ],
        ];

        unset($item_data['_id']);

        $bulk['body'][] = $item_data;
      }
      if (count($bulk['body']) > 0) {
        $this->processBulkRequest($bulk);
      }
      return TRUE;
    }
    catch (\Exception $e) {
      $this->logger->error("The dataset data could not be indexed due to @message", [
        '@message' => $e->getMessage(),
      ]);
    }
    return FALSE;
  }

  /**
   * Process the embedding chunks and generate vectors for each of them.
   *
   * @param array $embeddingChunks
   *   The embedding chunks to process.
   * @param \Drupal\ai\AiProviderPluginManager $aiProviderManager
   *   The AI provider plugin manager.
   *
   * @return array
   *   The processed embedding chunks with vectors.
   */
  protected function processEmbeddingChunks(array $embeddingChunks, $aiProviderManager) {
    [
      'provider_id' => $provider_id,
      'model_id' => $model_id,
    ] = $aiProviderManager
      ->getDefaultProviderForOperationType('embeddings');

    /** @var \Drupal\ai_provider_azure\Plugin\AiProvider\AzureProvider $provider_instance */
    $provider_instance = $aiProviderManager->createInstance($provider_id);

    $this->logger->info('Fetching embedding vectors for @n chunks', ['@n' => count($embeddingChunks)]);

    foreach ($embeddingChunks as $key => $item) {
      if (!is_array($item) || !isset($item['text']) || !empty($item['embedding_vector'])) {
        continue;
      }

      $input = new EmbeddingsInput($item['text']);

      try {
        // Generate embeddings using the provider's API.
        $output = $provider_instance
          ->embeddings($input, $model_id);

        $embeddingChunks[$key]['embedding_vector'] = $output->getNormalized();
      }
      catch (\Exception $e) {
        $this->logger->error("Error generating embeddings for chunk: @message", ['@message' => $e->getMessage()]);
      }
    }

    $this->logger->info('Done fetching embedding vectors for @n chunks', ['@n' => count($embeddingChunks)]);

    return $embeddingChunks;
  }

  /**
   * Process the bulk request to Elasticsearch.
   *
   * @param array $body
   *   The body of the bulk request.
   */
  protected function processBulkRequest(array $body): void {
    $this->getClient()->bulk($body);
  }

  /**
   * {@inheritdoc}
   */
  public function processCleanup(DatasetInterface $dataset, array $invalidDeltas): bool {
    // @todo Find a way to pass invalid document ids instead of deltas.
    // @todo Implement deletion of invalidated documents from Elasticsearch.
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function getLastDelta(DatasetInterface $dataset): int {
    // We are using bulk data indexing approach for this destination therefore,
    // delta tracking is not implemented for this destination type.
    return 0;
  }

}
