<?php

namespace Drupal\unihelp_data_pipelines\Drush\Commands;

use Consolidation\AnnotatedCommand\Hooks\HookManager;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\data_pipelines\Entity\Dataset;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Form\DatasetBatchOperations;
use Drupal\unihelp_data_pipelines\Form\GenerateSummariesBatchOperations;
use Drupal\unihelp_data_pipelines\Plugin\DatasetDestination\ElasticSearchCustomDestination;
use Elastic\Elasticsearch\Client;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Drush\Commands\DrushCommands;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Drush commands for managing Unihelp data pipelines.
 *
 * Provides commands for reindexing datasets and generating document summaries.
 * Includes both non-interactive and interactive reindexing options.
 */
final class UnihelpDataPipelinesCommands extends DrushCommands {

  use AutowireTrait;

  /**
   * Scroll size used for Elasticsearch update_by_query audience updates.
   *
   * Kept intentionally low to reduce memory and queue pressure on large
   * indices when generating audience values.
   *
   * @var int
   */
  private const AUDIENCE_SCROLL_SIZE = 50;

  /**
   * Throttle for Elasticsearch update_by_query in requests per second.
   *
   * Lower values reduce load on the Elasticsearch cluster at the cost of
   * longer execution time for the audience generation command.
   *
   * @var int
   */
  private const AUDIENCE_REQUESTS_PER_SECOND = 5;

  /**
   * Number of slices to use when running update_by_query for audience.
   *
   * Slicing splits the work into smaller tasks inside Elasticsearch and
   * helps avoid rejections on very large indices. Set to 1 to disable
   * effective slicing while still using a unified code path.
   *
   * @var int
   */
  private const AUDIENCE_SLICES = 10;

  /**
   * Creates a UnihelpDataPipelinesCommands object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly StateInterface $state,
  ) {
    parent::__construct();
  }

  /**
   * Reindexes one or more unihelp datasets.
   *
   * Processes the specified datasets through their configured pipelines
   * and updates the destination indexes. Supports multiple datasets
   * specified as a comma-delimited list. Optionally runs audience
   * generation for the same datasets after reindexing completes.
   *
   * @param string $machine_names
   *   A comma-delimited list of dataset machine names to reindex.
   * @param array $options
   *   An associative array of options. Supported options:
   *   - generate-audience: When TRUE, audience generation is executed
   *     for each reindexed dataset after the batch has finished.
   *
   * @usage drush udpr dataset1,dataset2
   *   Reindexes multiple datasets.
   * @usage drush udpr dataset1,dataset2 --generate-audience
   *   Reindexes multiple datasets and then generates audience values.
   */
  #[CLI\Command(name: 'unihelp_data_pipelines:reindex', aliases: ['udpr'])]
  #[CLI\Argument(name: 'machine_names', description: 'A comma delimited list of datasets.')]
  #[CLI\Option(name: 'generate-audience', description: 'Run audience generation after reindexing.')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:reindex <dataset_machine_names>', description: 'Reindexes one or more datasets')]
  public function reindexPipeline($machine_names, array $options = ['generate-audience' => FALSE]) {
    // Determine whether audience generation should be executed after
    // the reindex batch has completed for the selected datasets.
    $generate_audience = !empty($options['generate-audience']);

    $datasets = explode(',', $machine_names);
    $datasets = array_map('trim', $datasets);
    $dataset_entities = [];
    foreach ($datasets as $dataset) {
      $dataset_entity = Dataset::loadByMachineName($dataset);
      assert($dataset_entity instanceof DatasetInterface);
      $dataset_entities[] = $dataset_entity;
    }
    $this->processReindex($dataset_entities, $generate_audience);
  }

  /**
   * Interactive hook for dataset selection.
   *
   * Prompts the user to select a dataset from a list of available datasets
   * if no machine name was provided as an argument. Includes a cancellation
   * option to allow users to exit without selecting a dataset.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The input interface.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   */
  #[CLI\Hook(type: HookManager::INTERACT, target: 'unihelp_data_pipelines:reindex-interactive')]
  public function reindexPipelineInteractiveInteract(InputInterface $input, OutputInterface $output): void {
    $datasets = $this->entityTypeManager->getStorage('data_pipelines')->loadMultiple();
    $choices = [];
    foreach ($datasets as $dataset) {
      assert($dataset instanceof DatasetInterface);
      $choices[$dataset->getMachineName()] = $dataset->label();
    }
    if (empty($choices)) {
      // @phpstan-ignore-next-line
      $this->io()->error('No datasets found.');
      return;
    }
    // Add cancellation option.
    $choices[''] = dt('[Cancel and exit]');
    // @phpstan-ignore-next-line
    $choice = $this->io()->choice(dt('Which dataset would you like to reindex'), $choices);
    if ($choice === '') {
      // User selected cancel, set a special marker value.
      $input->setArgument('machine_name', '__CANCEL__');
      return;
    }
    $input->setArgument('machine_name', $choice);
  }

  /**
   * Interactively reindexes a unihelp dataset.
   *
   * Provides an interactive interface for selecting and reindexing datasets.
   * If no machine name is provided, the user will be prompted to select
   * from a list of available datasets. For www_helsinki_fi datasets,
   * automatically resets the last execution timestamp before reindexing
   * to ensure a full reindex.
   *
   * @param string|null $machine_name
   *   Optional dataset machine name. If not provided, user will be
   *   prompted to select from available datasets. Special value
   *   '__CANCEL__' indicates the user cancelled the operation.
   * @param array $options
   *   An associative array of options. Supported options:
   *   - generate-audience: When TRUE, audience generation is executed
   *     for the selected dataset after the batch has finished.
   *
   * @usage drush udpri
   *   Prompts user to select a dataset interactively.
   * @usage drush udpri www_helsinki_fi_dataset_fi
   *   Reindexes the specified dataset with automatic timestamp reset.
   * @usage drush udpri www_helsinki_fi_dataset_fi --generate-audience
   *   Reindexes the specified dataset and then generates audience values.
   */
  #[CLI\Command(name: 'unihelp_data_pipelines:reindex-interactive', aliases: ['udpri'])]
  #[CLI\Argument(name: 'machine_name', description: 'A dataset machine name (optional, will prompt if not provided).')]
  #[CLI\Option(name: 'generate-audience', description: 'Run audience generation after reindexing.')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:reindex-interactive', description: 'Interactively reindexes a dataset')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:reindex-interactive <dataset_machine_name>', description: 'Reindexes the specified dataset')]
  public function reindexPipelineInteractive($machine_name = NULL, array $options = ['generate-audience' => FALSE]) {
    // Determine whether audience generation should be executed after
    // the reindex batch has completed for the selected dataset.
    $generate_audience = !empty($options['generate-audience']);

    if (empty($machine_name)) {
      // @phpstan-ignore-next-line
      $this->io()->error('No dataset machine name provided.');
      return;
    }
    // Handle cancellation from interactive selection.
    if ($machine_name === '__CANCEL__') {
      // @phpstan-ignore-next-line
      $this->io()->note('Operation cancelled.');
      return;
    }
    $dataset = Dataset::loadByMachineName($machine_name);
    if (!$dataset instanceof DatasetInterface) {
      // @phpstan-ignore-next-line
      $this->io()->error(sprintf('Dataset with machine name "%s" not found.', $machine_name));
      return;
    }
    // Reset timestamp for www_helsinki_fi datasets to ensure full reindex.
    // This clears the last execution timestamp stored in Drupal state,
    // allowing the pipeline to process all data from the beginning.
    if (str_starts_with($machine_name, 'www_helsinki_fi_dataset_')) {
      $state_key = 'data_pipelines.' . $machine_name . '.last_timestamp';
      $this->state->delete($state_key);
      $this->logger()->info('Reset timestamp for dataset: @dataset', ['@dataset' => $machine_name]);
      // @phpstan-ignore-next-line
      $this->io()->note(sprintf('Reset timestamp for dataset: %s', $machine_name));
    }
    $this->processReindex([$dataset], $generate_audience);
  }

  /**
   * Processes reindexing for one or more datasets.
   *
   * Loads destination plugins and sets up batch operations for each dataset.
   * Ensures custom destination plugins are properly loaded to use custom
   * indexing logic instead of default behavior.
   *
   * @param \Drupal\data_pipelines\Entity\DatasetInterface[] $datasets
   *   Array of dataset entities to reindex.
   * @param bool $generate_audience
   *   When TRUE, audience generation is executed for each dataset
   *   after the reindex batch has completed.
   */
  private function processReindex(array $datasets, bool $generate_audience = FALSE): void {
    // Prepare and register batch operations for each dataset so that the
    // data pipelines module can reindex them using its batch system.
    foreach ($datasets as $dataset) {
      assert($dataset instanceof DatasetInterface);
      foreach ($dataset->getDestinations() as $destination) {
        // Call this to fully load the custom destination plugin.
        // Otherwise the default destination will be used which bypasses
        // the custom indexing logic.
        $destination->getDestinationPlugin();
      }
      batch_set(DatasetBatchOperations::batchForDataset($dataset));
    }
    drush_backend_batch_process();

    // Optionally run audience generation for each dataset once the
    // reindex batch has fully completed. This allows operators to
    // perform end-to-end maintenance (reindex + audience update)
    // using a single Drush invocation.
    if ($generate_audience) {
      foreach ($datasets as $dataset) {
        assert($dataset instanceof DatasetInterface);
        $machine_name = $dataset->getMachineName();

        // @phpstan-ignore-next-line
        $this->io()->note(sprintf(
          'Running audience generation after reindex for dataset: %s',
          $machine_name
        ));

        $this->generateAudience($machine_name);
      }
    }
  }

  /**
   * Generates summary text for indexed documents in a dataset.
   *
   * Processes all documents in the specified dataset and generates
   * summary text using batch operations.
   *
   * @param string $machine_name
   *   The machine name of the dataset to generate summaries for.
   *
   * @usage drush udpgs dataset_name
   *   Generates summaries for all documents in the specified dataset.
   */
  #[CLI\Command(name: 'unihelp_data_pipelines:generate_summaries', aliases: ['udpgs'])]
  #[CLI\Argument(name: 'machine_name', description: 'A dataset machine name')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:generate_summaries <dataset_machine_name>', description: 'Generate summaries for indexed documents.')]
  public function generateDocumentSummaries($machine_name) {
    $dataset = Dataset::loadByMachineName($machine_name);
    assert($dataset instanceof DatasetInterface);
    batch_set(GenerateSummariesBatchOperations::batchForSummaryGeneration($dataset));
    drush_backend_batch_process();
  }

  /**
   * Interactive hook for dataset selection.
   *
   * Prompts the user to select a dataset from a list of available datasets
   * if no machine name was provided as an argument. Includes a cancellation
   * option to allow users to exit without selecting a dataset.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The input interface.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The output interface.
   */
  #[CLI\Hook(type: HookManager::INTERACT, target: 'unihelp_data_pipelines:generate_audience')]
  public function generateAudienceInteract(InputInterface $input, OutputInterface $output): void {
    $datasets = $this->entityTypeManager->getStorage('data_pipelines')->loadMultiple();
    $choices = [];
    foreach ($datasets as $dataset) {
      assert($dataset instanceof DatasetInterface);
      $choices[$dataset->getMachineName()] = $dataset->label();
    }
    if (empty($choices)) {
      // @phpstan-ignore-next-line
      $this->io()->error('No datasets found.');
      return;
    }
    // Add cancellation option.
    $choices[''] = dt('[Cancel and exit]');
    // @phpstan-ignore-next-line
    $choice = $this->io()->choice(dt('Which dataset would you like to process'), $choices);
    if ($choice === '') {
      // User selected cancel, set a special marker value.
      $input->setArgument('machine_name', '__CANCEL__');
      return;
    }
    $input->setArgument('machine_name', $choice);
  }

  /**
   * Generates audience field for indexed documents in a dataset.
   *
   * Processes all documents in the specified dataset and populates
   * the audience field based on data source and URL patterns using
   * Elasticsearch update_by_query API with Painless script for
   * efficient server-side processing. Processes all documents to
   * allow re-running when rules change. If no machine name is provided,
   * the user will be prompted to select from available datasets.
   *
   * @param string|null $machine_name
   *   Optional dataset machine name. If not provided, user will be prompted
   *   to select from available datasets. Special value '__CANCEL__' indicates
   *   the user cancelled the operation.
   *
   * @usage drush udpga
   *   Prompts user to select a dataset interactively.
   * @usage drush udpga dataset_name
   *   Generates audience for all documents in the specified dataset.
   */
  #[CLI\Command(name: 'unihelp_data_pipelines:generate_audience', aliases: ['udpga'])]
  #[CLI\Argument(name: 'machine_name', description: 'A dataset machine name (optional, will prompt if not provided).')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:generate_audience', description: 'Interactively generate audience for indexed documents.')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:generate_audience <dataset_machine_name>', description: 'Generate audience for indexed documents.')]
  public function generateAudience($machine_name = NULL) {
    if (empty($machine_name)) {
      // @phpstan-ignore-next-line
      $this->io()->error('No dataset machine name provided.');
      return;
    }
    // Handle cancellation from interactive selection.
    if ($machine_name === '__CANCEL__') {
      // @phpstan-ignore-next-line
      $this->io()->note('Operation cancelled.');
      return;
    }
    $dataset = Dataset::loadByMachineName($machine_name);
    if (!$dataset instanceof DatasetInterface) {
      // @phpstan-ignore-next-line
      $this->io()->error(sprintf('Dataset with machine name "%s" not found.', $machine_name));
      return;
    }

    $destinations = $dataset->getDestinations();
    if (empty($destinations)) {
      // @phpstan-ignore-next-line
      $this->io()->error(sprintf('No destinations found for dataset: %s', $machine_name));
      return;
    }

    $destination = $destinations[0];
    $destination_plugin = $destination->getDestinationPlugin();

    if (!$destination_plugin instanceof ElasticSearchCustomDestination) {
      // @phpstan-ignore-next-line
      $this->io()->error(sprintf('No valid Elasticsearch destination found for dataset: %s', $machine_name));
      return;
    }

    $client = $destination_plugin->getClient();
    $index_name = ($destination_plugin->getConfiguration()['prefix'] ?? '') . $machine_name;

    // Determine data source from machine name.
    $data_source = $this->determineDataSourceFromMachineName($machine_name);

    // Get total document count.
    try {
      $total = $client->count(['index' => $index_name])['count'];
    }
    catch (\Exception $e) {
      $this->logger()->error('Error counting documents: @message', ['@message' => $e->getMessage()]);
      // @phpstan-ignore-next-line
      $this->io()->error(sprintf('Error counting documents: %s', $e->getMessage()));
      return;
    }

    if ($total === 0) {
      // @phpstan-ignore-next-line
      $this->io()->note('No documents found in index.');
      return;
    }

    // @phpstan-ignore-next-line
    $this->io()->note(sprintf('Processing %d documents using Elasticsearch update_by_query...', $total));

    // Ensure the audience field mapping is set to keyword type for existing
    // indices.
    try {
      $this->ensureAudienceFieldMapping($client, $index_name);
    }
    catch (\Exception $e) {
      $this->logger()->warning('Could not update mapping (may already be correct): @message', [
        '@message' => $e->getMessage(),
      ]);
      // Continue anyway - the field might already be correctly mapped.
    }

    // Build Painless script for audience determination.
    $script = $this->buildAudiencePainlessScript();

    // Aggregate statistics across slices (or a single run when slicing is
    // disabled) so we can report meaningful totals to the user.
    $total_updated = 0;
    $total_processed = 0;
    $all_failures = [];

    // Ensure we always have at least one slice. Setting AUDIENCE_SLICES to 1
    // means we still use the same code path, but the slice covers the whole
    // index as a single logical chunk.
    $slices = max(1, self::AUDIENCE_SLICES);

    try {
      // Execute update_by_query with Painless script using slicing. We always
      // run at least one slice; with AUDIENCE_SLICES = 1 the single slice
      // still covers the full index.
      for ($slice_id = 0; $slice_id < $slices; $slice_id++) {
        $response = $client->updateByQuery([
          'index' => $index_name,
          'body' => [
            'script' => [
              'source' => $script,
              'lang' => 'painless',
              'params' => [
                'data_source' => $data_source,
              ],
            ],
            'slice' => [
              'id' => $slice_id,
              'max' => $slices,
            ],
          ],
          'wait_for_completion' => TRUE,
          'scroll_size' => self::AUDIENCE_SCROLL_SIZE,
          'requests_per_second' => self::AUDIENCE_REQUESTS_PER_SECOND,
        ]);

        $updated = $response['updated'] ?? 0;
        $processed = $response['total'] ?? 0;
        $failures = $response['failures'] ?? [];

        $total_updated += $updated;
        $total_processed += $processed;

        if (!empty($failures)) {
          $all_failures = array_merge($all_failures, $failures);
        }

        // @phpstan-ignore-next-line
        $this->io()->note(sprintf(
          'Slice %d/%d: Updated %d out of %d documents',
          $slice_id + 1,
          $slices,
          $updated,
          $processed
        ));
      }

      $failure_count = count($all_failures);

      // @phpstan-ignore-next-line
      $this->io()->success(sprintf(
        'Completed: Updated %d out of %d documents%s',
        $total_updated,
        $total_processed,
        $failure_count > 0 ? sprintf(' (%d failures)', $failure_count) : ''
      ));

      if ($failure_count > 0) {
        $this->logger()->warning('Update_by_query had @count failures', [
          '@count' => $failure_count,
        ]);
      }

      $this->logger()->info('Audience generation completed: Updated @updated out of @total', [
        '@updated' => $updated,
        '@total' => $total_processed,
      ]);
    }
    catch (\Exception $e) {
      $error_message = $e->getMessage();
      $this->logger()->error('Error executing update_by_query: @message', ['@message' => $error_message]);

      // Check if it's a 429 error (rate limiting / too large operation).
      if (str_contains($error_message, '429') || str_contains($error_message, 'rejected execution')) {
        // @phpstan-ignore-next-line
        $this->io()->error('Elasticsearch rejected the operation due to size limits.');
        // @phpstan-ignore-next-line
        $this->io()->warning('The index is too large to process in a single operation.');
        // @phpstan-ignore-next-line
        $this->io()->note('Consider processing in smaller batches or using async mode.');
        // @phpstan-ignore-next-line
        $this->io()->note('You can try reducing scroll_size or requests_per_second in the code.');
      }
      else {
        // @phpstan-ignore-next-line
        $this->io()->error(sprintf('Error executing update_by_query: %s', $error_message));
      }
      return;
    }
  }

  /**
   * Ensures the audience field mapping is set to keyword type.
   *
   * Updates the mapping for existing indices to ensure the audience field
   * is treated as a keyword field. This is necessary because dynamic templates
   * only apply to new indices.
   *
   * @param \Elastic\Elasticsearch\Client $client
   *   The Elasticsearch client.
   * @param string $index_name
   *   The name of the Elasticsearch index.
   */
  private function ensureAudienceFieldMapping(Client $client, string $index_name): void {
    // Update the mapping to ensure audience field is keyword type.
    $client->indices()->putMapping([
      'index' => $index_name,
      'body' => [
        'properties' => [
          'audience' => [
            'type' => 'keyword',
            'ignore_above' => 256,
          ],
        ],
      ],
    ]);
  }

  /**
   * Determines data source from dataset machine name.
   *
   * @param string $machine_name
   *   The dataset machine name.
   *
   * @return string
   *   The data source identifier.
   */
  private function determineDataSourceFromMachineName(string $machine_name): string {
    // Matching www_helsinki_fi_dataset_* and www_helsinki_fi_crawled_dataset_*.
    if (str_starts_with($machine_name, 'www_helsinki_fi_dataset_') || str_starts_with($machine_name, 'www_helsinki_fi_crawled_dataset_')) {
      return 'www.helsinki.fi';
    }
    // Matching studies_helsinki_articles_dataset_*.
    if (str_starts_with($machine_name, 'studies_helsinki_articles_dataset_')) {
      return 'studies.helsinki.fi';
    }
    // Matching flamma_dataset_*.
    if (str_starts_with($machine_name, 'flamma_dataset_')) {
      return 'flamma';
    }
    // Default fallback.
    return 'unknown';
  }

  /**
   * Builds the Painless script for audience determination.
   *
   * @return string
   *   The Painless script source code.
   */
  private function buildAudiencePainlessScript(): string {
    // Painless script that evaluates all audience rules.
    return <<<'PAINLESS'
      // Initialize audience array.
      ArrayList audiences = new ArrayList();

      // Get URL field (lowercase for case-insensitive matching).
      String url = '';
      if (ctx._source.containsKey('url') && ctx._source.url != null) {
        url = ctx._source.url.toString().toLowerCase();
      }

      String dataSource = params.data_source;
      boolean isFlamma = dataSource == 'flamma';
      boolean isWwwHelsinki = dataSource == 'www.helsinki.fi';
      boolean isStudiesHelsinki = dataSource == 'studies.helsinki.fi';

      // Rule 1: open university - URL contains specific patterns.
      if (url.contains('open-university') ||
          url.contains('oppna-universitetet') ||
          url.contains('avoin-yliopisto')) {
        audiences.add('open university');
      }

      // Rule 2: employee - all Flamma content gets employee audience.
      if (isFlamma) {
        audiences.add('employee');
      }

      // Rule 3: supervisor - flamma + URL contains "/group/esimiestyo-ja-johtaminen"
      // (in addition to employee).
      if (isFlamma && url.contains('/group/esimiestyo-ja-johtaminen')) {
        audiences.add('supervisor');
      }

      // Rule 4: researcher - flamma + URL contains "/group/tutkimuksen-tuki"
      // (in addition to employee)
      // OR www.helsinki.fi + URL contains research paths.
      if ((isFlamma && url.contains('/group/tutkimuksen-tuki')) ||
          (isWwwHelsinki && (url.contains('/fi/tutkimus') ||
                            url.contains('/en/research') ||
                            url.contains('/sv/forskning')))) {
        audiences.add('researcher');
      }

      // Rule 5: teacher - URL contains "teaching.helsinki.fi" OR
      // (flamma + URL contains "/group/opetuksen-tuki")
      // (in addition to employee for flamma content).
      if (url.contains('teaching.helsinki.fi') ||
          (isFlamma && url.contains('/group/opetuksen-tuki'))) {
        audiences.add('teacher');
      }

      // Rule 6: applicant - www.helsinki.fi OR studies.helsinki.fi.
      if (isWwwHelsinki || isStudiesHelsinki) {
        audiences.add('applicant');
      }

      // Rule 7: student - www.helsinki.fi OR studies.helsinki.fi.
      if (isWwwHelsinki || isStudiesHelsinki) {
        audiences.add('student');
      }

      // Rule 8: sisu - any URL containing "sisu".
      if (url.contains('sisu')) {
        audiences.add('sisu');
      }

      // Rule 9: moodle - any URL containing "moodle".
      if (url.contains('moodle')) {
        audiences.add('moodle');
      }

      // Set the audience field.
      ctx._source.audience = audiences;
PAINLESS;
  }

  /**
   * Drush command to test scraping a page for debugging purposes.
   *
   * Automatically detects the site from the URL and uses appropriate default
   * selectors. All selectors can be overridden via command options.
   */
  #[CLI\Command(name: 'unihelp_data_pipelines:test_scrape_page', aliases: ['udpts'])]
  #[CLI\Argument(name: 'url', description: 'The URL of the page to scrape.')]
  #[CLI\Option(name: 'content-selector', description: 'CSS selector for the main content area.')]
  #[CLI\Option(name: 'title-selector', description: 'CSS selector for the page title.')]
  #[CLI\Option(name: 'breadcrumb-container', description: 'CSS selector for the breadcrumb container.')]
  #[CLI\Option(name: 'breadcrumb-item', description: 'CSS selector for individual breadcrumb items.')]
  #[CLI\Option(name: 'exclude-selectors', description: 'Comma-separated list of CSS selectors for elements to exclude from scraped content.')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:test_scrape_page <url>', description: 'Test scraping a page with auto-detected selectors.')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:test_scrape_page <url> --content-selector="main" --title-selector="h1"', description: 'Test scraping with custom selectors.')]
  #[CLI\Usage(name: 'unihelp_data_pipelines:test_scrape_page <url> --exclude-selectors=".advertisement,.sidebar"', description: 'Test scraping with excluded elements.')]
  public function testScrapePage($url, $options = []) {
    $pipeline_transform_service = \Drupal::service('plugin.manager.data_pipelines_transform');

    /** @var \Drupal\unihelp_data_pipelines\Plugin\DatasetTransform\ScrapeUrl $plugin */
    $plugin = $pipeline_transform_service->createInstance('scrape_url');

    // Auto-detect site from URL and set default selectors if not provided.
    $default_selectors = $this->getDefaultSelectorsForUrl($url);

    // Build selector configuration, using provided options or defaults.
    $selector_config = [
      'content' => $this->getValidSelectorOption($options['content-selector'] ?? NULL, $default_selectors['content']),
      'title' => $this->getValidSelectorOption($options['title-selector'] ?? NULL, $default_selectors['title']),
      'breadcrumb_container' => $this->getValidSelectorOption($options['breadcrumb-container'] ?? NULL, $default_selectors['breadcrumb_container']),
      'breadcrumb_item' => $this->getValidSelectorOption($options['breadcrumb-item'] ?? NULL, $default_selectors['breadcrumb_item']),
    ];

    $plugin_config = [
      'selector' => $selector_config,
    ];

    // Add exclude selectors if provided.
    if (!empty($options['exclude-selectors'])) {
      $exclude_selectors_raw = explode(',', $options['exclude-selectors']);
      $exclude_selectors = [];
      foreach ($exclude_selectors_raw as $selector) {
        $trimmed = trim($selector);
        if (!empty($trimmed)) {
          $exclude_selectors[] = $trimmed;
        }
      }
      if (!empty($exclude_selectors)) {
        $plugin_config['exclude_selectors'] = $exclude_selectors;
      }
    }

    // Add authentication service based on URL defaults. For Flamma URLs,
    // the default selector configuration defines the authentication service.
    $auth_service = $default_selectors['authentication_service'];
    if (!empty($auth_service)) {
      $plugin_config['authentication_service'] = $auth_service;
    }

    $plugin->setConfiguration($plugin_config);

    $scraped = $plugin->scrapePage($url);

    $json = json_encode($scraped, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    $this->output()
      ->writeln($json);
  }

  /**
   * Validates and returns a selector option value, or falls back to default.
   *
   * @param mixed $value
   *   The selector option value to validate.
   * @param string $default
   *   The default selector to use if value is invalid.
   *
   * @return string
   *   A valid non-empty string selector.
   */
  private function getValidSelectorOption(mixed $value, string $default): string {
    return (is_string($value) && $value !== '') ? $value : $default;
  }

  /**
   * Gets default selectors and authentication service based on URL.
   *
   * @param string $url
   *   The URL to analyze.
   *
   * @return array
   *   Array with keys: content, title, breadcrumb_container, breadcrumb_item,
   *   authentication_service.
   */
  private function getDefaultSelectorsForUrl(string $url): array {
    // Detect Flamma URLs.
    if (str_contains($url, 'flamma.helsinki.fi')) {
      return [
        'content' => 'body section[id^="portlet_com_liferay_journal_content_web_portlet"]',
        'title' => 'body h1',
        'breadcrumb_container' => '.breadcrumb',
        'breadcrumb_item' => '.breadcrumb-item',
        'authentication_service' => 'unihelp_data_pipelines.flamma.authentication',
      ];
    }

    // Detect www.helsinki.fi URLs.
    if (str_contains($url, 'www.helsinki.fi')) {
      return [
        'content' => '.hy-region--content .node',
        'title' => 'h1',
        'breadcrumb_container' => '.breadcrumb-container',
        'breadcrumb_item' => '.breadcrumb-item',
        'authentication_service' => NULL,
      ];
    }

    // Default fallback selectors for unknown sites.
    return [
      'content' => 'body',
      'title' => 'title',
      'breadcrumb_container' => '',
      'breadcrumb_item' => '',
      'authentication_service' => NULL,
    ];
  }

}
