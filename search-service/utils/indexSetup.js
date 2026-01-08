import getEsClient from './esClient.js';
import config from '../config.js';

/**
 * Base mappings for the search analytics index.
 *
 * This definition is shared between index creation and mapping updates so that
 * adding new fields here will both:
 *  - be applied when a new index is created, and
 *  - be added to existing indices via putMapping (without changing existing types).
 *
 * Note: Elasticsearch only allows adding new fields via putMapping. Changing
 * existing field types requires reindexing into a new index.
 */
const analyticsMappings = {
  dynamic: false,
  properties: {
    '@timestamp': {
      type: 'date',
    },
    query: {
      type: 'text',
      fields: {
        raw: {
          type: 'keyword',
          ignore_above: 512,
        },
      },
    },
    langcode: {
      type: 'keyword',
    },
    role: {
      type: 'keyword',
    },
    offset: {
      type: 'integer',
    },
    total_results: {
      type: 'integer',
    },
    filters: {
      type: 'object',
      enabled: true,
      properties: {
        site: {
          type: 'keyword',
        },
        faculty: {
          type: 'keyword',
        },
        degree_programme: {
          type: 'keyword',
        },
      },
    },
    event_type: {
      type: 'keyword',
    },
    has_information: {
      type: 'boolean',
    },
    results: {
      type: 'object',
      properties: {
        title: {
          type: 'keyword',
        },
        url: {
          type: 'keyword',
        },
        site: {
          type: 'keyword',
        },
        score: {
          type: 'half_float',
        },
      },
    },
    references: {
      type: 'keyword',
    },
    geo_continent: {
      type: 'keyword',
    },
    geo_country: {
      type: 'keyword',
    },
    // Identify duplicate events by hashing the data payload
    // except for the hash field itself and the timestamp.
    hash: {
      type: 'keyword',
    },
  },
};

/**
 * Ensures the search analytics index exists with proper mappings.
 *
 * - If the index does not exist, it is created with the base mappings.
 * - If the index already exists, putMapping is used to add any new fields from
 *   the base mappings (existing field types are not changed).
 *
 * Uses cluster defaults for shards and replicas. Sets dynamic: false to prevent
 * accidental PII field creation.
 *
 * @returns {Promise<void>} Resolves when index is ensured (or errors are handled).
 */
const ensureAnalyticsIndex = async () => {
  const esClient = getEsClient();
  const indexName = config.searchAnalyticsIndex;

  try {
    // Check if index exists.
    const indexExists = await esClient.indices.exists({
      index: indexName,
    });

    if (!indexExists) {
      // Create index with base mappings when it does not yet exist.
      await esClient.indices.create({
        index: indexName,
        mappings: analyticsMappings,
      });

      // eslint-disable-next-line no-console
      console.log(
        `Search analytics index "${indexName}" created successfully.`,
      );

      return;
    }

    // For an existing index, ensure mappings are up to date by adding any new
    // fields defined in analyticsMappings. This is safe for additions but will
    // not change existing field types.
    await esClient.indices.putMapping({
      index: indexName,
      body: analyticsMappings,
    });

    // eslint-disable-next-line no-console
    console.log(`Search analytics index "${indexName}" mapping ensured.`);
  } catch (error) {
    // Log error but don't throw - analytics failures shouldn't break the service.
    // eslint-disable-next-line no-console
    console.warn(
      `Failed to ensure search analytics index "${indexName}":`,
      error.message,
    );
  }
};

export default ensureAnalyticsIndex;
