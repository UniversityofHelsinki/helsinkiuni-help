import getEsClient from '../utils/esClient.js';
import config from '../config.js';

/**
 * High-level analytics reader for the unified search-service analytics index.
 *
 * The underlying index (`config.searchAnalyticsIndex`) now stores multiple
 * event types (for example `search` and `answer` events) distinguished by
 * an `event_type` field. This function intentionally does not assume a
 * specific schema beyond the presence of `@timestamp`, making it safe to
 * extend the stored analytics payloads over time without changing readers.
 *
 * Retrieves analytics documents from Elasticsearch for a given date range
 * using the scroll API and returns all matching documents sorted by
 * timestamp (newest first).
 *
 * @param {string} fromDate - Start date in ISO 8601 format (YYYY-MM-DD).
 *   Will be set to start of day (00:00:00).
 * @param {string} toDate - End date in ISO 8601 format (YYYY-MM-DD).
 *   Will be set to end of day (23:59:59.999).
 * @returns {Promise<Array<Object>>} Array of analytics documents from Elasticsearch.
 */
const getAnalyticsData = async (fromDate, toDate) => {
  const esClient = getEsClient();
  const indexName = config.searchAnalyticsIndex;

  // Parse dates and set time boundaries
  // fromDate: start of day (00:00:00.000)
  const fromDateTime = new Date(`${fromDate}T00:00:00.000Z`);
  // toDate: end of day (23:59:59.999)
  const toDateTime = new Date(`${toDate}T23:59:59.999Z`);

  // Use scroll API to fetch all results (no size limit)
  const initialResult = await esClient.search({
    index: indexName,
    body: {
      query: {
        range: {
          '@timestamp': {
            gte: fromDateTime.toISOString(),
            lte: toDateTime.toISOString(),
          },
        },
      },
      sort: [
        {
          '@timestamp': {
            order: 'desc',
          },
        },
      ],
    },
    scroll: '1m',
    size: 1000,
  });

  // eslint-disable-next-line no-underscore-dangle
  let scrollId = initialResult._scroll_id;
  let allDocuments = [
    ...(initialResult.hits?.hits?.map((hit) => hit._source) || []),
  ];

  // Continue scrolling until no more results
  // Only continue if we got a full batch (might be more results)
  let hasMore = initialResult.hits?.hits?.length === 1000;
  // eslint-disable-next-line no-await-in-loop -- Required for Elasticsearch scroll API
  while (hasMore && scrollId) {
    // eslint-disable-next-line no-await-in-loop -- Required for Elasticsearch scroll API
    const scrollResponse = await esClient.scroll({
      scroll_id: scrollId,
      scroll: '1m',
    });

    // eslint-disable-next-line no-underscore-dangle
    scrollId = scrollResponse._scroll_id;
    const newDocs = scrollResponse.hits?.hits?.map((hit) => hit._source) || [];
    allDocuments = [...allDocuments, ...newDocs];

    // Continue if we got a full batch, stop if we got fewer
    hasMore = scrollResponse.hits?.hits?.length === 1000;
  }

  // Clear scroll context
  if (scrollId) {
    await esClient.clearScroll({ scroll_id: scrollId }).catch(() => {
      // Ignore errors when clearing scroll
    });
  }

  return allDocuments;
};

export default getAnalyticsData;
