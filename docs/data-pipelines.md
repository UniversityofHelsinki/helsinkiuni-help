# Data Pipeline

## Overview

This data pipeline automates the extraction, transformation, and loading (ETL) of data from various external sources into an Elasticsearch datastore. By leveraging the data-pipelines Drupal module, the pipeline facilitates data ingestion, processing, and indexing, ensuring that data remains updated and readily available for search and AI applications.

## Data pipelines workflow diagram

The following diagram illustrates the data pipeline workflow:

```
┌─────────────────────────────────────────────────────────────────────────────────┐
│                              DATA PIPELINE WORKFLOW                             │
└─────────────────────────────────────────────────────────────────────────────────┘

Step 1: Data Extraction
┌─────────────────┐    ┌─────────────────┐    ┌─────────────────────┐
│   External APIs │───▶│  Source Plugin  │───▶│  Raw Data Retrieval │
└─────────────────┘    └─────────────────┘    └─────────────────────┘
                                                          │
                                                          ▼
Step 2: Sequential Processing
┌─────────────────────────────────────────────────────────────────────────────────┐
│                      Individual Item Processing                                 │
└─────────────────────────────────────────────────────────────────────────────────┘
                                          │
                                          ▼
Step 3: Data Transformation
┌─────────────────────┐    ┌─────────────────────────────────┐
│  Transform Plugins  │───▶│  Business Logic & Formatting    │
└─────────────────────┘    └─────────────────────────────────┘
                                          │
                                          ▼
Step 4: Queue Management
┌─────────────────────────────────────────────────────────────────────────────────┐
│                    Asynchronous Queue Processing                                │
│                     (Transformed data sent to queued)                           │
└─────────────────────────────────────────────────────────────────────────────────┘
                                          │
                                          ▼
Step 5: Enrichment
┌─────────────────────────────────────────────────────────────────────────────────┐
│                       AI Embedding Generation                                   │
│                       (Queue items processed)                                   │
└─────────────────────────────────────────────────────────────────────────────────┘
                                          │
                                          ▼
Step 6: Persistence
┌─────────────────────────────────────────────────────────────────────────────────┐
│                     Elasticsearch Indexing & Storage                            │
│                       (Search & retrieval ready)                                │
└─────────────────────────────────────────────────────────────────────────────────┘
```

### Workflow Steps

1. **Data Extraction**: Source plugins retrieve raw data from external APIs or data sources
2. **Sequential Processing**: Items from the source are processed individually
3. **Data Transformation**: Transform plugins apply business logic and formatting rules to each data item
4. **Queue Management**: Transformed data is queued for asynchronous processing to the destination
5. **Enrichment**: Queue items are processed, AI-generated embeddings are generated for each item
6. **Persistence**: Processed data is indexed and stored in Elasticsearch for search and retrieval

## Setting Up Data Pipelines

Follow these steps to add new data pipelines. Detailed instructions for each step are provided in the sections below:

1. Add a new pipeline.
2. Add a new dataset.
3. Export the dataset configuration.

### Adding a New Pipeline

Pipelines are defined in YML files within the `unihelp_data_pipelines` module. Each pipeline specifies its label, field transformations, validation rules, and destination settings.

To add a new pipeline, edit the `unihelp_data_pipelines.data_pipelines.yml` file and append a new pipeline configuration.

Here is an example of a pipeline configuration:

```yaml
studies_helsinki_pipeline:
  label: 'Studies Helsinki Pipeline'
  transforms:
    field:
      path:
        - plugin: extract_array_value
          field: 'alias'
      body:
        - plugin: extract_array_value
          field: 'processed'
  destinationSettings:
    elasticsearch:
      settings:
        analysis:
          analyzer:
            plain_text_analyzer:
              tokenizer: keyword
              char_filter:
                - html_strip
      mappings:
        properties:
          body:
            type: text
            analyzer: plain_text_analyzer
```

After adding a new pipeline, clear the Drupal cache by running the following command:

```bash
ddev drush cr
```

### Adding a New Dataset

A dataset defines the configuration that links a pipeline to its source and destination plugins.

To add a new dataset:

1. Navigate to the dataset management page in the Drupal administration section (`/admin/content/datasets`) and click "Add dataset."
2. Select a source type (e.g., JSON:API URI).
3. Choose the related pipeline.
4. Select the destination (Elasticsearch).
5. Provide the required source configuration, such as the Remote URL.

### Exporting the Dataset Configurations

Datasets are entities and are not automatically exported as configuration. They must be exported as YML definitions to ensure synchronization across remote environments.

To export a specific dataset to a YML definition, use the following Drush command:

```bash
ddev drush dcde data_pipelines
```

Commit the resulting YML configuration to version control.

### Importing the Dataset Configurations

The dataset configurations are automatically imported during deployment.

To import manually in local environment, use the following Drush command:

```bash
ddev drush dcdi
```

## Processing Data Pipelines

```bash
ddev drush udpr <pipeline machine name>
```

## Organization Type Field

The `organization_type` field is used to categorize documents in Elasticsearch based on the organization they belong to. This field is automatically populated for documents that match specific URL patterns.

### Field Population

The `organization_type` field is populated using the Drush command `unihelp_data_pipelines:generate_organization_type` (alias: `udpgo`). This command processes all documents in a dataset and sets the field value based on URL pattern matching.

### Detection Types

Currently, there is one matching pattern implemented for detecting organization types. Additional detection patterns may be added in the future to support other organization types or matching criteria.

#### URL Pattern Matching for Open University

Documents are assigned `organization_type: "open university"` when their `url` field contains any of the following patterns (case-insensitive):

- `open-university`
- `oppna-universitetet`
- `avoin-yliopisto`

### Usage

The command can be run interactively or with a dataset machine name:

```bash
# Interactive mode - prompts to select a dataset
ddev drush udpgo

# Direct mode - process specific dataset
ddev drush udpgo <dataset_machine_name>
```

The command processes all documents in the dataset, allowing it to be re-run when matching rules change. It shows progress during execution and provides a summary of processed, updated, and failed documents upon completion.

## Timestamp-based Pagination

Some datasets (like the www.helsinki.fi datasets) use timestamp-based pagination instead of the standard JSON:API offset-based pagination. These datasets use a custom source plugin called `json_uri_timestamp` that automatically handles incremental data loading.

### How It Works

The timestamp-based pagination system:

1. Starts from timestamp 0 (Unix epoch) on the first run
2. Fetches items in batches of 50 from the API
3. Tracks the highest timestamp from each batch
4. Uses `highest_timestamp + 1` for the next request
5. Stores the last processed timestamp in Drupal state
6. On subsequent runs, continues from the last stored timestamp
7. Continues until all items up to the current time are loaded

### State Management

The last processed timestamp for each dataset is stored in Drupal state using the key pattern:

```
data_pipelines.{dataset_machine_name}.last_timestamp
```

For example:

- `data_pipelines.www_helsinki_fi_dataset_fi.last_timestamp`
- `data_pipelines.www_helsinki_fi_dataset_sv.last_timestamp`
- `data_pipelines.www_helsinki_fi_dataset_en.last_timestamp`

### Resetting Pagination

To reset pagination and re-import all data from the beginning, delete the state variable:

```bash
# Reset a specific dataset
ddev drush state:delete data_pipelines.www_helsinki_fi_dataset_fi.last_timestamp

# View current timestamp
ddev drush state:get data_pipelines.www_helsinki_fi_dataset_fi.last_timestamp
```

After deleting the state, the next pipeline run will start from timestamp 0.

### Incremental Updates

The timestamp-based approach is ideal for incremental updates:

- Initial run: Loads all historical data from timestamp 0
- Subsequent runs: Only load new/updated items since the last run
- No duplicate processing: Items are never fetched twice
- Efficient: Only fetches what's needed

## Adding Custom Dataset Source Plugins

The data-pipelines module provides default dataset sources, such as CSV and JSON, which are sufficient for most use cases.

To add a custom dataset source plugin:

1. Create a new Dataset Source Plugin class in `web/modules/custom/unihelp_data_pipelines/src/Plugin/DatasetSource`.
2. Extend the `DatasetSourceBase` class.
3. Implement a method named `extractDataFromDataSet`.

Example:

```php
<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetSource;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\data_pipelines\Attribute\DatasetSource;
use Drupal\data_pipelines\Entity\DatasetInterface;
use Drupal\data_pipelines\Plugin\DatasetSource\SourceDeriver;
use Drupal\data_pipelines\Source\DatasetSourceBase;
use Drupal\data_pipelines\Traits\FieldValueTrait;

/**
 * A class for providing json:api as a source.
 */
#[DatasetSource(
  id: 'my_dataset_source',
  label: new TranslatableMarkup('My Dataset Source'),
  deriver: SourceDeriver::class,
)]
class MyDatasetSource extends DatasetSourceBase {

  use FieldValueTrait;

  /**
   * {@inheritdoc}
   */
  public function extractDataFromDataSet(DatasetInterface $dataset): \Generator {
    // Yield each dataset item.
  }

}
```

### IMPORTANT: Update Hook

**Important:** When introducing a new dataset source plugin (e.g., `sitemap_xml:uri`), you **must** add the corresponding field storage definition in both the `hook_install()` function and a new `hook_update_N()` function in the module's `.install` file. This ensures that:

1. **New installations** have the field available immediately via `hook_install()`
2. **Existing installations** can add the field via the update hook when the module is updated

The field name follows the pattern: `{source_plugin_id}_uri` (e.g., `sitemap_xml:uri` → `sitemap_xml_uri` field).

Example from `unihelp_data_pipelines.install`:

- `hook_install()` adds all source plugin fields for fresh installs
- `hook_update_8004()` adds the `sitemap_xml_uri` field for existing installations

**Failure to add update hooks will cause the pipeline silently ignore the processing**, as the required database field will not exist.

### Sitemap XML source

The `sitemap_xml` source plugin is a custom dataset source used for crawling
`sitemap.xml` documents. It supports both simple sitemaps and nested sitemap
indexes and yields one record per `<url>` entry.

Key behaviours:

- Loads the sitemap URL from the dataset `xml_uri` field.
- Handles both `<urlset><url>...</url></urlset>` and
  `<sitemapindex><sitemap><loc>...</loc></sitemap></sitemapindex>` structures.
- Recursively follows nested sitemap indexes.
- Yields a flat record containing at least:
  - `loc` – the page URL
  - `lastmod` – the last modified timestamp (when present)
- All URLs from the sitemap are yielded. Use pipeline-level filtering with the
  `skip_pattern` transform plugin to filter URLs if needed.

Example configuration snippet for a dataset using the sitemap XML source:

```yaml
source: sitemap_xml:uri
name: 'www.helsinki.fi sitemap dataset (EN)'
machine_name: www_helsinki_fi_crawler_dataset_en
pipeline: www_helsinki_fi_crawler_en
xml_uri: 'https://www.helsinki.fi/en/sitemap.xml'
```

For filtering URLs, add a `skip_pattern` transform in the pipeline's `record` section:

```yaml
record:
  - plugin: skip_pattern
    field: loc
    skip_when_no_matches: TRUE
    patterns:
      - '~^https://www\.helsinki\.fi/en/.*$~'
```

This dataset can then be paired with the `www_helsinki_fi_crawler_{fi,sv,en}`
pipelines, which use the `scrape_url` transform to fetch and extract page
content (title, body, breadcrumbs) from each URL discovered in the sitemap.

## Adding Custom Dataset Transform Plugins

The data-pipelines module includes several field transform plugins for processing fields.

To add a custom transform plugin:

1. Create a new Transform Plugin class in `web/modules/custom/unihelp_data_pipelines/src/Plugin/DatasetTransform`.
2. Extend the `TransformPluginBase` class.
3. Implement at least one method named `doTransformField`.

Example:

```php
<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;

/**
 * Defines a plugin transforms a field.
 */
#[DatasetTransform(
  id: 'my_transform_plugin',
  fields: TRUE,
)]
class MyTransformPlugin extends TransformPluginBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'field' => '',
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    // Do something with $record
    return $record;
  }

}
```

## Embedding Chunks with Context

The `generate_embedding_chunks` transform plugin generates text chunks for AI embeddings and supports context configuration to improve semantic search accuracy. Context values are prepended to each embedding chunk, providing additional metadata that helps the AI understand the content better.

### Configuration Options

The plugin accepts the following configuration:

- **`fields`** (array, required): List of field names to extract text from for generating embeddings.
- **`context_fields`** (array, optional): List of field names from the record to extract context values from. Values are concatenated with " | " separator.
- **`context_nested_fields`** (array, optional): List of nested field paths using dot notation (e.g., `field_paragraph_title`) to extract context values from. Only string and array values are accepted. Arrays are flattened and their string values are extracted. The extracted string values are concatenated with " | " separator.

### Context Extraction Behavior

When both `context_fields` and `context_nested_fields` are configured, the context will be: record fields (concatenated) followed by nested field values (concatenated). The context is prepended to each embedding chunk as `[context]\n\nchunk`.

For array fields, context is extracted per item:

- Record-level context (from `context_fields` and record-level nested fields) is extracted once
- For each array item, nested field values are extracted from within that item
- The combined context (record-level + item-specific) is used for that item's embedding chunks

### Example Configuration

```yaml
embeddings:
  - plugin: generate_embedding_chunks
    fields:
      - body
      - field_article_paragraph
    context_fields:
      - title
    context_nested_fields:
      - field_paragraph_degree_programme
      - field_paragraph_title
```

In this example:

- Text is extracted from `body` and `field_article_paragraph` fields
- Context includes `title` and `group_title` from the record level
- For each item in `field_article_paragraph` array, context also includes values from `field_paragraph_degree_programme` and `field_paragraph_title` nested within that item
- All context values are concatenated with " | " separator
- Each embedding chunk will have the format: `[title | nested_value1 | nested_value2]\n\nchunk_text`

### Array Value Handling

When `context_nested_fields` points to an array value, the plugin automatically:

- Flattens the array recursively
- Extracts all string values from the array
- Includes them in the context concatenation

This allows you to extract context from complex nested structures without manual flattening.
