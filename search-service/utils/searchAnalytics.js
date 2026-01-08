import crypto from 'crypto';
import getEsClient from './esClient.js';
import config from '../config.js';

/**
 * Shared analytics writer for all search-service events.
 *
 * This module is responsible for writing structured analytics documents
 * into a single Elasticsearch index (`config.searchAnalyticsIndex`).
 * Events are classified by `event_type` so multiple event families
 * (e.g. `search`, `answer`, future `click`, `feedback`) can safely
 * coexist in the same index while remaining easy to filter in queries.
 *
 * The writer uses a fire-and-forget pattern: failures are logged but
 * never thrown, so analytics can never break user-facing functionality.
 * All wrappers in this file should preserve that behavior.
 */

/**
 * Recursively normalizes a value for deterministic hashing by
 * sorting object keys and preserving array order.
 *
 * @param {unknown} value - Arbitrary JSON-serializable value.
 * @returns {unknown} Normalized value with stable key ordering.
 */
const normalizeForHash = (value) => {
  if (Array.isArray(value)) {
    return value.map((item) => normalizeForHash(item));
  }

  if (value && typeof value === 'object') {
    const normalized = {};

    Object.keys(value)
      .sort()
      .forEach((key) => {
        normalized[key] = normalizeForHash(value[key]);
      });

    return normalized;
  }

  return value;
};

/**
 * Computes a deterministic hash for an analytics payload. The hash
 * is based on the logical contents of the event (event_type + payload)
 * and explicitly excludes transient metadata like `@timestamp` or
 * the `hash` field itself.
 *
 * The hash is not required to be cryptographically collision-proof,
 * but SHA-256 truncated to 16 hex characters provides a good balance
 * between uniqueness and storage size.
 *
 * @param {string} eventType - Logical event type identifier.
 * @param {Object} payload - Event-specific payload fields.
 * @returns {string} Deterministic hash string for the event.
 */
const computeAnalyticsHash = (eventType, payload) => {
  const base = {
    event_type: eventType,
    ...payload,
  };

  // Remove undefined values before hashing so that documents which only
  // differ by missing/undefined fields still share the same hash.
  Object.keys(base).forEach((key) => {
    if (base[key] === undefined) {
      delete base[key];
    }
  });

  const normalized = normalizeForHash(base);
  const serialized = JSON.stringify(normalized);

  return crypto
    .createHash('sha256')
    .update(serialized)
    .digest('hex')
    .slice(0, 16);
};

/**
 * Writes a single analytics event document into Elasticsearch.
 *
 * This function is intentionally not exported. It provides a minimal,
 * reusable core that higher level helpers (e.g. `recordSearchEvent`,
 * `recordAnswerEvent`) can call with event-specific payloads.
 *
 * The hash is always computed locally, even when analytics indexing is
 * disabled, so callers can still use it as a stable key for replay logic.
 *
 * @param {string} eventType - Logical event type identifier (e.g. 'search', 'answer').
 * @param {Object} payload - Event-specific payload fields to merge into the document.
 *   The payload should only contain serializable data and no circular references.
 * @returns {string} The computed hash for the event payload.
 */
const writeAnalyticsEvent = (eventType, payload) => {
  const hash = computeAnalyticsHash(eventType, payload);

  // Build base document shared across all event types.
  const doc = {
    '@timestamp': new Date().toISOString(),
    event_type: eventType,
    ...payload,
    hash,
  };

  // Remove undefined values so the index schema stays clean and compact.
  Object.keys(doc).forEach((key) => {
    if (doc[key] === undefined) {
      delete doc[key];
    }
  });

  // Respect configuration flag so analytics can be disabled centrally.
  // The hash is still returned to the caller even when indexing is disabled.
  if (!config.searchAnalyticsEnabled) {
    return hash;
  }

  // Fire-and-forget: do not await the index operation and never throw.
  getEsClient()
    .index({
      index: config.searchAnalyticsIndex,
      document: doc,
    })
    .catch((error) => {
      // Log error but never throw - analytics should never break core flows.
      console.warn('Failed to record analytics event:', error.message);
    });

  return hash;
};

/**
 * Records a search event to the analytics index.
 *
 * Uses fire-and-forget pattern to ensure analytics failures never impact
 * search functionality. Filters out undefined values before indexing and
 * enriches the payload with a sanitized copy of search results.
 *
 * @param {Object} eventData - The search event data to record.
 * @param {string} eventData.query - The search query string.
 * @param {string} eventData.langcode - The language code (e.g., 'fi', 'sv', 'en').
 * @param {string} eventData.role - The user's role/profile (optional).
 * @param {number} eventData.offset - The pagination offset.
 * @param {number} eventData.totalResults - The total number of filtered results.
 * @param {Array<Object>} [eventData.results] - Sanitized subset of results returned to the client.
 * @param {Object} [eventData.filters] - Applied filters (e.g., { site: ['value'], faculty: ['value'] }).
 *   Only filter names defined in the index mapping ('site', 'faculty', 'degree_programme') are recorded.
 * @param {string} [eventData.geoContinent] - Geographic continent from client-geo-continent header (optional).
 * @param {string} [eventData.geoCountry] - Geographic country from client-geo-country header (optional).
 * @returns {string} Deterministic hash for the recorded analytics event.
 */
export const recordSearchEvent = (eventData) => {
  const payload = {
    query: eventData.query,
    langcode: eventData.langcode,
    role: eventData.role || '',
    offset: eventData.offset,
    total_results: eventData.totalResults,
    results: eventData.results,
    geo_continent: eventData.geoContinent,
    geo_country: eventData.geoCountry,
  };

  // Add filters if provided. Only include filter names that are defined
  // in the index mapping to ensure proper indexing.
  if (eventData.filters && typeof eventData.filters === 'object') {
    const allowedFilterKeys = ['site', 'faculty', 'degree_programme'];
    const validatedFilters = {};

    Object.entries(eventData.filters).forEach(([key, values]) => {
      if (allowedFilterKeys.includes(key)) {
        validatedFilters[key] = values;
      }
    });

    // Only add filters to payload if there are any validated filters.
    if (Object.keys(validatedFilters).length > 0) {
      payload.filters = validatedFilters;
    }
  }

  return writeAnalyticsEvent('search', payload);
};

/**
 * Records an answer event to the analytics index.
 *
 * This event captures the full answer text, whether sufficient information
 * was available, and which reference URLs were used to construct the answer.
 *
 * @param {Object} eventData - The answer event data to record.
 * @param {string} eventData.query - The original user query.
 * @param {string} eventData.langcode - The locale / language code.
 * @param {string} eventData.role - The user's role/profile (optional).
 * @param {boolean} eventData.hasInformation - Whether the system had enough information.
 * @param {string} eventData.answer - The full answer text returned to the client.
 * @param {Array<string>} eventData.references - Array of referenced URLs used in the answer.
 * @param {string} [eventData.geoContinent] - Geographic continent from client-geo-continent header (optional).
 * @param {string} [eventData.geoCountry] - Geographic country from client-geo-country header (optional).
 * @returns {string} Deterministic hash for the recorded analytics event.
 */
export const recordAnswerEvent = (eventData) => {
  return writeAnalyticsEvent('answer', {
    query: eventData.query,
    langcode: eventData.langcode,
    role: eventData.role || '',
    has_information: eventData.hasInformation,
    answer: eventData.answer,
    references: eventData.references,
    geo_continent: eventData.geoContinent,
    geo_country: eventData.geoCountry,
  });
};

/**
 * Replays the latest analytics event for a given hash by cloning the most
 * recent document and writing a new one with an updated timestamp.
 *
 * This is used when a client receives a CDN-cached response and needs to
 * backfill analytics for that interaction without changing the original
 * payload. The same hash is preserved so logically identical events can
 * still be grouped together in analytics.
 *
 * @param {string} hash - Deterministic hash of the analytics payload.
 * @returns {Promise<{found: boolean}>} Whether a matching document was found.
 */
export const replayAnalyticsEventByHash = async (hash) => {
  if (!hash || typeof hash !== 'string') {
    return { found: false };
  }

  const esClient = getEsClient();

  try {
    const searchResult = await esClient.search({
      index: config.searchAnalyticsIndex,
      size: 1,
      body: {
        query: {
          term: {
            hash,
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
    });

    const hit = searchResult?.hits?.hits?.[0];

    if (!hit || !hit._source) {
      return { found: false };
    }

    const source = hit._source;

    const newDoc = {
      ...source,
      '@timestamp': new Date().toISOString(),
    };

    await esClient.index({
      index: config.searchAnalyticsIndex,
      document: newDoc,
    });

    return { found: true };
  } catch (error) {
    // Log error but do not throw - replay failures must never break the service.
    // eslint-disable-next-line no-console
    console.warn('Failed to replay analytics event by hash:', error.message);

    return { found: false };
  }
};

// Preserve the existing default export for backwards compatibility.
export default recordSearchEvent;
