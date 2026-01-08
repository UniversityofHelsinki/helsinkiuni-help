import Fastify from 'fastify';
import cors from '@fastify/cors';
import querystring from 'qs';
import search from './services/search.js';
import { sanitizeFilters, sanitizeQuery } from './utils/input.js';
import answer from './services/answer.js';
import ensureAnalyticsIndex from './utils/indexSetup.js';
import getAnalyticsData from './services/analytics.js';
import { replayAnalyticsEventByHash } from './utils/searchAnalytics.js';
import formatAnalyticsAsCsv from './utils/csvFormatter.js';
import config from './config.js';
import getAllFilters from './services/filters.js';
import detectLanguage from './utils/languageDetection.js';
import { getCache } from './utils/cache.js';
import { loadJsonFromUrl } from './utils/dataCache.js';

/**
 * An object representing the supported language codes.
 *
 * @readonly
 * @enum {string}
 */
const SUPPORTED_LANGUAGES = {
  FI: 'fi',
  SV: 'sv',
  EN: 'en',
};

/**
 * Checks if the provided language is included in the list of supported languages.
 *
 * @param {string} language - The language code to validate.
 * @returns {boolean} True if the language is supported, false otherwise.
 */
function isValidLanguage(language) {
  return Object.values(SUPPORTED_LANGUAGES).includes(language);
}

/**
 * Fetches excluded URLs from a remote configuration.
 *
 * @returns {Promise<Array<string>>} Array of excluded URLs.
 */
async function getExcludedUrls() {
  try {
    const json = await loadJsonFromUrl(
      process.env.EXCLUDED_URLS_API,
      'excluded-urls',
    );

    return json.excluded_urls || [];
  } catch (error) {
    console.error('Failed to load excluded URLs:', error);
    return [];
  }
}

const fastify = Fastify({
  logger: true,
  querystringParser: (str) => {
    return querystring.parse(str);
  },
})
  // Register caching plugin with the cache instance.
  .register(import('@fastify/caching'), { cache: getCache() });

// @todo, restrict CORS in production.
// @todo, evaluate other authentication methods.
await fastify.register(cors, {
  origin: '*',
});

// Initialize search analytics index on startup
try {
  await ensureAnalyticsIndex();
} catch (error) {
  // Log warning but continue startup - analytics shouldn't block the service
  fastify.log.warn('Failed to initialize search analytics index:', error);
}

/**
 * Health Check Endpoint
 *
 * GET /
 *
 * A simple endpoint to verify that the service is running.
 * Returns a JSON object with a status message.
 */
fastify.get('/', async function handler() {
  return { status: 'ok' };
});

/**
 * Filter Categories Endpoint.
 *
 * Returns available filter categories for a specified language.
 * Used to populate initial filter options in the search UI.
 *
 * GET /api/filters/:language
 *
 * @route GET /api/filters/:language
 * @param {object} request - Fastify request object.
 * @param {object} reply - Fastify reply object.
 * @returns {Promise<{ filters: <object> }>} Object containing filter categories.
 */
fastify.get('/api/filters/:language', async function handler(request, reply) {
  const { language } = request.params;

  // Validate language parameter
  if (!isValidLanguage(language)) {
    return reply.code(400).send({
      error: 'Invalid language parameter',
    });
  }

  // Check the cache for existing filters.
  const cachedFilters = await fastify.cache.get(`filters:${language}`);

  // Return cached filters if available.
  if (cachedFilters) {
    return cachedFilters?.item;
  }

  const filterCategories = await getAllFilters({ language });

  // Cache the filter categories for 1 minute.
  await fastify.cache.set(`filters:${language}`, filterCategories, 1000 * 60);

  return filterCategories;
});

/**
 * Search Endpoint
 *
 * GET /api/search/:language
 *
 * Performs a search query against the specified Elasticsearch index.
 *
 * @route GET /api/search/:language
 * @param {object} request - Fastify request object.
 * @param {object} reply - Fastify reply object.
 * @returns {Promise<{ results: Array<object> }>} Array of search results.
 */
fastify.get('/api/search/:language', async function handler(request, reply) {
  const { language } = request.params;
  const { query, offset, limit, role, filter, bm25 } = request.query;

  const safeFilters = sanitizeFilters(filter);

  const excludedUrls = await getExcludedUrls();

  // Validate language parameter
  if (!isValidLanguage(language)) {
    return reply.code(400).send({
      error: 'Invalid language parameter',
    });
  }

  const safeQuery = sanitizeQuery(query);

  const parsedOffset = Number.isNaN(Number(offset)) ? 0 : Number(offset);
  const parsedLimit = Number.isNaN(Number(limit)) ? 10 : Number(limit);

  // Validate offset and limit parameters
  if (parsedOffset < 0) {
    return reply.code(400).send({
      error: 'Invalid offset parameter',
    });
  }

  if (parsedLimit < 1 || parsedLimit > 150) {
    return reply.code(400).send({
      error: 'Invalid limit parameter',
    });
  }

  const bm25Enabled = bm25 === 'on';

  // Extract geo headers for analytics
  const geoContinent = request.headers['client-geo-continent'];
  const geoCountry = request.headers['client-geo-country'];

  const { results, filters, total, hash } = await search(
    safeQuery,
    safeFilters,
    language,
    parsedOffset,
    parsedLimit,
    role || '',
    bm25Enabled,
    excludedUrls,
    geoContinent || '',
    geoCountry || '',
  );

  return { results, filters, total, hash };
});

/**
 * Completion Endpoint
 *
 * GET /api/answer/:language
 *
 * Performs an LLM based query with automatic language detection.
 *
 * This endpoint performs automatic language detection on the user's query using
 * the franc library (see search-service/utils/languageDetection.js).
 * If the detected language differs from the provided language parameter, a
 * language mismatch response is returned instead of generating an AI answer.
 *
 * Language Detection Logic:
 * - Uses franc library to detect language from query text
 * - Only detects Finnish (fi), Swedish (sv), and English (en)
 * - Requires minimum query length of 10 characters for reliable detection
 * - Returns null if detection fails or language is unsupported
 * - Only triggers mismatch if detection is confident and differs from provided language
 *
 * Response Structure:
 * - Normal response: { answer, hasInformation, references }
 * - Mismatch response: { languageMismatch: true, detectedLanguage, answer: '', hasInformation: false, references: {} }
 *
 * The frontend React component (web/themes/custom/unihelp/src/js/search/Search.jsx)
 * handles the mismatch response by displaying a notification with a link to
 * search in the correct language instead of showing the AI summary.
 */
fastify.get('/api/answer/:language', async function handler(request, reply) {
  const { language } = request.params;
  const { query, role } = request.query;

  // Validate language parameter
  if (!isValidLanguage(language)) {
    return reply.code(400).send({
      error: 'Invalid language parameter',
    });
  }

  const excludedUrls = await getExcludedUrls();

  const safeQuery = sanitizeQuery(query);

  // Detect language from query using franc library
  // See search-service/utils/languageDetection.js for implementation details
  const detectedLanguage = detectLanguage(safeQuery);

  // Check for language mismatch
  // Only trigger mismatch if all of the following are true:
  // 1. Detection was successful (detectedLanguage is not null)
  // 2. The detected language is one of our supported languages
  // 3. The detected language differs from the provided language
  if (detectedLanguage && detectedLanguage !== language) {
    // Return language mismatch response
    return {
      languageMismatch: true,
      detectedLanguage,
      answer: '',
      hasInformation: false,
      references: {},
    };
  }

  // Extract geo headers for analytics
  const geoContinent = request.headers['client-geo-continent'];
  const geoCountry = request.headers['client-geo-country'];

  // Normal flow: proceed with answer generation
  const completion = await answer(
    safeQuery,
    language,
    role || '',
    excludedUrls,
    geoContinent || '',
    geoCountry || '',
  );

  return completion;
});

/**
 * Analytics Export Endpoint
 *
 * GET /api/analytics
 *
 * Exports search analytics data as CSV for a specified date range.
 * Requires API key authentication via X-API-Key header or api_key query parameter.
 *
 * @route GET /api/analytics
 * @param {object} request - Fastify request object.
 * @param {object} reply - Fastify reply object.
 * @returns {Promise<string>} CSV formatted analytics data.
 */
fastify.get('/api/analytics', async function handler(request, reply) {
  // Check API key authentication
  const apiKey = request.headers['x-api-key'] || request.query.api_key;
  const expectedApiKey = config.analyticsApiKey;

  if (!expectedApiKey) {
    return reply.code(500).send({
      error: 'Analytics API key not configured',
    });
  }

  if (!apiKey || apiKey !== expectedApiKey) {
    return reply.code(401).send({
      error: 'Unauthorized: Invalid or missing API key',
    });
  }

  // Parse and validate date parameters
  let fromDate = request.query.from;
  let toDate = request.query.to;

  // Default to last 7 days if not provided
  if (!fromDate || !toDate) {
    const today = new Date();
    const sevenDaysAgo = new Date(today);
    sevenDaysAgo.setDate(today.getDate() - 7);

    if (!toDate) {
      [toDate] = today.toISOString().split('T'); // YYYY-MM-DD
    }
    if (!fromDate) {
      [fromDate] = sevenDaysAgo.toISOString().split('T'); // YYYY-MM-DD
    }
  }

  // Validate date format (YYYY-MM-DD)
  const dateRegex = /^\d{4}-\d{2}-\d{2}$/;
  if (!dateRegex.test(fromDate) || !dateRegex.test(toDate)) {
    return reply.code(400).send({
      error: 'Invalid date format. Use YYYY-MM-DD (e.g., 2024-01-15)',
    });
  }

  // Validate that fromDate is before toDate
  const from = new Date(fromDate);
  const to = new Date(toDate);
  if (from > to) {
    return reply.code(400).send({
      error: 'from date must be before or equal to to date',
    });
  }

  try {
    // Fetch analytics data
    const data = await getAnalyticsData(fromDate, toDate);

    // Format as CSV
    const csv = formatAnalyticsAsCsv(data);

    // Set CSV response headers
    const filename = `search-analytics-${fromDate}-to-${toDate}.csv`;
    return reply
      .code(200)
      .header('Content-Type', 'text/csv; charset=utf-8')
      .header('Content-Disposition', `attachment; filename="${filename}"`)
      .send(csv);
  } catch (error) {
    fastify.log.error('Error exporting analytics:', error);
    return reply.code(500).send({
      error: 'Failed to export analytics data',
      message: error.message,
    });
  }
});

/**
 * Analytics replay endpoint.
 *
 * POST /api/rp
 *
 * This endpoint is used by the frontend when it receives a CDN-cached
 * response (identified via the X-Cache HTTP header). The client sends
 * the analytics hash from the cached response body, and the backend
 * clones the latest analytics document with that hash, writing a new
 * document with the current timestamp.
 *
 * The operation is best-effort and should never block or break the
 * main search or answer flows.
 */
fastify.post('/api/rp', async function handler(request, reply) {
  const { hash } = request.body || {};

  if (typeof hash !== 'string' || hash.trim().length === 0) {
    return reply.code(400).send({
      error: 'Invalid hash parameter',
    });
  }

  const trimmedHash = hash.trim();

  const result = await replayAnalyticsEventByHash(trimmedHash);

  if (!result.found) {
    return reply.code(404).send({
      status: 'not_found',
    });
  }

  return reply.code(202).send({
    status: 'accepted',
  });
});

try {
  fastify.listen({ port: process.env.PORT || 3000, host: '0.0.0.0' });
} catch (err) {
  fastify.log.error(err);
  process.exit(1);
}
