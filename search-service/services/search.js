import getEsClient from '../utils/esClient.js';
import getEmbeddings from '../lib/embeddings.js';
import {
  getFilterAggregations,
  processAggregationResponse,
} from '../utils/aggregations.js';
import { buildEmbeddingText, getAudienceEmphasis } from '../utils/role.js';
import SEARCH_TUNING from '../utils/searchConfig.js';
import {
  addAudienceEmphasisClauses,
  applyDeEmphasis,
  buildRescoreFunctions,
  buildKnnFilter,
} from '../utils/queryBuilder.js';
import { recordSearchEvent } from '../utils/searchAnalytics.js';
import { normalizeFinnishUniQuery } from '../utils/queryRewriter.js';
import { reverseFilterMapping } from '../utils/input.js';

// Feature flag to control whether role-aware embedding text rewriting is used
// for search embeddings. When false, embeddings are generated directly from
// the (optionally normalized) query string without additional role/locale
// decorations.
const USE_ROLE_AWARE_EMBEDDING_TEXT = false;

/**
 * Builds Elasticsearch filter queries from the provided filters object.
 *
 * @param {Object} filters - An object where keys are filter names and values are arrays of filter values.
 * @returns {Array<Object>} An array of Elasticsearch filter query objects.
 */
const buildFilterQueries = (filters) => {
  const filterQueries = Object.entries(filters).reduce((acc, [key, values]) => {
    if (values.length > 0) {
      acc.push({
        terms: {
          [key]: values,
        },
      });
    }
    return acc;
  }, []);

  return filterQueries;
};

/**
 * Filters search results using a multi-layered quality control system to identify
 * top relevant items while dynamically adapting to different score distributions.
 *
 * Think of this function like a quality control line with four inspectors. Each
 * search result must pass all four checks. If it fails any check, it's rejected
 * and we stop processing further results (since they'll be even less relevant).
 *
 * HOW IT WORKS:
 * The function processes results in order from highest to lowest score. It
 * always keeps the top result, then evaluates each subsequent result through
 * four filters. The first failure stops the process.
 *
 * THE FOUR FILTERS (in order of application):
 *
 * 1. ABSOLUTE THRESHOLD GATE (Inspector 1: "Is this above our minimum standard?")
 *    - Calculates two thresholds and uses the stricter one:
 *      a) Statistical threshold: Mean score minus (2 × standard deviation)
 *      b) Percentage threshold: Maximum score × 88% (allows 12% drop)
 *    - Rejects results below this minimum quality bar
 *    - Works well across different score distributions
 *
 * 2. CUMULATIVE DROP CHECK (Inspector 2: "How far has quality dropped from the best?")
 *    - Measures: ((maxScore - currentScore) / maxScore) × 100
 *    - Rejects if drop exceeds 12% from the top score
 *    - Catches gradual degradation that step-by-step checks might miss
 *    - Example: If top score is 100, rejects anything below 88
 *
 * 3. STEP-BY-STEP DROP CHECK (Inspector 3: "Did quality drop significantly from previous?")
 *    - Measures: ((previousScore - currentScore) / previousScore) × 100
 *    - Rejects if drop exceeds 5% between consecutive results
 *    - Catches sudden drops indicating a relevance boundary
 *    - Example: If previous was 100, rejects if current is below 95
 *
 * 4. PLATEAU DETECTION (Inspector 4: "Are scores stuck at the same level?")
 *    - Only activates after processing at least 5 results
 *    - Analyzes the last 5 scores to see if they're nearly identical
 *    - Calculates: (range of last 5 scores) / (max of last 5 scores)
 *    - Rejects if ratio is below 4% (scores are too similar = noise floor)
 *    - Example: If last 5 scores are [95, 95, 95, 95, 95], range is 0,
 *      ratio is 0% → plateau detected, stop here
 *
 * REAL-WORLD EXAMPLE:
 * Scores: [100, 98, 96, 94, 90, 88, 87, 87, 87, 87]
 * - Result 1 (100): Always included ✓
 * - Result 2 (98): Passes all filters (2% drop from max) ✓
 * - Result 3 (96): Passes all filters (4% drop from max) ✓
 * - Result 4 (94): Passes all filters (6% drop from max) ✓
 * - Result 5 (90): Fails Filter 2 (10% drop from max > 12% threshold) ✗ STOP
 * Final: Returns results 1-4
 *
 * PLATEAU EXAMPLE:
 * Scores: [100, 99, 98, 97, 96, 95, 95, 95, 95, 95]
 * - Results 1-6: Pass all filters
 * - Result 7: Last 5 scores [97, 96, 95, 95, 95] have range 2, ratio 2.1% > 4% ✓
 * - Result 8: Last 5 scores [96, 95, 95, 95, 95] have range 1, ratio 1.04% < 4% ✗ STOP
 * Final: Returns results 1-7
 *
 * @param {Array} hits - Elasticsearch hits array, expected to be sorted by
 *                       score descending (highest first)
 * @param {number} stdDevMultiplier - Number of standard deviations below mean
 *                                    to use as threshold (default: 2).
 *                                    Higher values = more lenient filtering
 * @param {number} minScoreDropPercentage - Minimum percentage drop between
 *                                          consecutive results to trigger
 *                                          filtering (default: 5%).
 *                                          Lower values = more strict (stops sooner)
 * @param {number} maxCumulativeDropPercentage - Maximum percentage drop from
 *                                               max score allowed (default: 12%).
 *                                               Lower values = more strict.
 *                                               Set to 12% to handle cases where
 *                                               there's a large initial drop but
 *                                               subsequent results are still relevant.
 * @param {number} plateauDetectionWindow - Number of recent scores to check for
 *                                         plateau detection (default: 5).
 *                                         Must process this many results before
 *                                         plateau detection activates.
 * @param {number} plateauThreshold - Maximum variance ratio allowed in recent
 *                                   scores to consider it a plateau (default: 0.04 = 4%).
 *                                   Lower values = more sensitive (stops sooner).
 *                                   Set to 4% to reduce false positives when scores
 *                                   are tightly clustered but still meaningful.
 * @returns {Array} Filtered hits array containing only top relevant items that
 *                 passed all quality filters
 */
const filterByStandardDeviation = (
  hits,
  stdDevMultiplier = 2,
  minScoreDropPercentage = 5,
  maxCumulativeDropPercentage = 12,
  plateauDetectionWindow = 5,
  plateauThreshold = 0.04,
) => {
  // Handle edge cases.
  if (hits.length === 0) {
    return hits;
  }
  if (hits.length === 1) {
    return hits;
  }

  // Extract scores from hits for calculations.
  const scores = hits.map((h) => h._score);
  const maxScore = scores[0]; // First score is always highest in sorted results

  // Calculate statistical measures for threshold determination.
  const mean = scores.reduce((a, b) => a + b, 0) / scores.length;
  const variance =
    scores.reduce((sum, score) => sum + (score - mean) ** 2, 0) / scores.length;
  const stdDev = Math.sqrt(variance);

  // FILTER 1 SETUP: Calculate two quality thresholds and use the stricter one.
  //
  // Threshold A: Statistical approach (works well with varied score distributions)
  // Calculates: Average score minus (2 × how spread out scores are)
  // Example: If average is 80 and scores vary by 5, threshold = 80 - (2 × 5) = 70
  const stdDevThreshold = mean - stdDevMultiplier * stdDev;

  // Threshold B: Percentage approach (works well with tightly clustered scores)
  // Calculates: Top score × (1 - 12%) = Top score × 88%
  // Example: If top score is 100, threshold = 100 × 0.88 = 88
  const maxScoreThreshold = maxScore * (1 - maxCumulativeDropPercentage / 100);

  // Use whichever threshold is higher (stricter) to ensure quality.
  // This adapts automatically:
  // - If scores are spread out → statistical threshold is usually stricter
  // - If scores are tightly clustered → percentage threshold is usually stricter
  const threshold = Math.max(stdDevThreshold, maxScoreThreshold);

  // Always include the top result (highest score).
  const filtered = [hits[0]];

  // Process remaining results sequentially.
  // Stop at the first filtering condition that fails to ensure quality.
  for (let i = 1; i < hits.length; i += 1) {
    const currentScore = hits[i]._score;
    const previousScore = hits[i - 1]._score;

    // FILTER 2 PREPARATION: Calculate how much this result has dropped from the best.
    // Example: If max score is 100 and current is 88, drop = ((100-88)/100) × 100 = 12%
    const cumulativeDropFromMax = ((maxScore - currentScore) / maxScore) * 100;

    // FILTER 1: Absolute Quality Gate - "Is this above our minimum standard?"
    // Checks if the score passes the stricter of our two thresholds (statistical or percentage).
    // This is a hard cutoff that works regardless of how scores are distributed.
    // Example: If threshold is 88 and current score is 85 → REJECT and stop processing.
    if (currentScore < threshold) {
      break;
    }

    // FILTER 2: Cumulative Drop Check - "How far has quality dropped from the best?"
    // Measures total degradation from the top score, not just from the previous result.
    // This catches gradual decline that might not show up in step-by-step comparisons.
    // Example: If max is 100 and current is 87, drop is 13% → exceeds 12% limit → REJECT.
    if (cumulativeDropFromMax > maxCumulativeDropPercentage) {
      break;
    }

    // FILTER 3 & 4: These require comparing to previous score, so only run if valid.
    if (previousScore > 0) {
      // FILTER 3: Step-by-Step Drop Check - "Did quality drop significantly from previous?"
      // Measures the drop between this result and the one immediately before it.
      // Catches sudden drops that indicate we've crossed a relevance boundary.
      // Example: If previous was 100 and current is 94, drop is 6% → exceeds 5% limit → REJECT.
      const scoreDrop = ((previousScore - currentScore) / previousScore) * 100;
      if (scoreDrop > minScoreDropPercentage) {
        break;
      }

      // FILTER 4: Plateau Detection - "Are scores stuck at the same level?"
      // Only activates after we've seen enough results (default: 5) to detect patterns.
      // When scores become nearly identical, it means we've hit the "noise floor" where
      // all remaining results are equally (un)relevant - time to stop.
      if (i >= plateauDetectionWindow) {
        // Look at the last N scores (default: 5) to see if they're all similar.
        const recentScores = scores.slice(
          i - plateauDetectionWindow + 1,
          i + 1,
        );
        const recentMin = Math.min(...recentScores);
        const recentMax = Math.max(...recentScores);
        const recentRange = recentMax - recentMin;
        const recentMaxScore = Math.max(...recentScores);
        // Calculate: (range of last 5 scores) / (max of last 5 scores)
        // If this ratio is very small, scores are too similar = plateau detected.
        const plateauRatio = recentRange / recentMaxScore;

        // Example: Last 5 scores are [95, 95, 95, 95, 95]
        // Range = 0, max = 95, ratio = 0/95 = 0% → below 4% threshold → REJECT (plateau).
        // Example: Last 5 scores are [97, 96, 95, 95, 95]
        // Range = 2, max = 97, ratio = 2/97 = 2.1% → above 4% threshold → CONTINUE.
        if (plateauRatio < plateauThreshold) {
          // Include the current item before stopping at the plateau boundary.
          filtered.push(hits[i]);
          break;
        }
      }
    }

    // If all filters pass, include this result.
    filtered.push(hits[i]);
  }

  return filtered;
};

/**
 * Transforms an Elasticsearch hit into a result object for the API response.
 *
 * If the hit contains a non-empty long_summary in summaries, it will be used
 * as the body value. The long_summary field is excluded from the returned object.
 *
 * @param {Object} hit - Elasticsearch hit object containing _source, _index, _score, and optional highlight.
 * @returns {Object} Transformed result object with source fields, index, score, and optional highlights.
 */
const transformHitToResult = (hit) => {
  const source = { ...hit._source };

  // If long_summary exists and is not empty, use it as body and exclude it from summaries.
  if (
    source.summaries?.long_summary &&
    source.summaries.long_summary.trim().length > 0
  ) {
    source.body = source.summaries.long_summary;

    // Remove long_summary from summaries object.
    const restSummaries = { ...source.summaries };
    delete restSummaries.long_summary;
    source.summaries =
      Object.keys(restSummaries).length > 0 ? restSummaries : undefined;
  }

  return {
    ...source, // All original document fields (with body potentially replaced)
    index: hit._index, // Which index the result came from
    score: hit._score, // Relevance score for debugging/display
    ...(hit.highlight && { highlights: hit.highlight }), // Search term highlights if available
  };
};

/**
 * Performs a search query against Elasticsearch using both keyword
 * and vector (embedding) search.
 *
 * This function implements a hybrid search approach:
 * 1. Keyword search using phrase matching (when bm25Enabled is true)
 * 2. Vector similarity search using embeddings (KNN)
 * 3. Results are scored and filtered using adaptive score-based filtering
 * 4. Filtered results are then paginated for efficient delivery
 *
 * The search uses global filtering (Option 2 pagination strategy) where:
 * - All results are fetched and filtered from the start
 * - Filtering is applied before pagination to ensure consistency
 * - This ensures that page 2 contains results that are equally relevant
 *   to page 1, not just the next items after a drop in relevance
 *
 * @param {string} query - The search query string.
 * @param {Object} filters - The filters to apply to the search.
 * @param {string} language - The language code to filter the index (e.g., 'en', 'fi', 'sv').
 * @param {number} offset - The starting position for pagination (default: 0).
 * @param {number} limit - The maximum number of results to return (default: 10).
 * @param {string} role - The user's role/profile to improve search accuracy (optional).
 * @param {boolean} bm25Enabled - Whether to enable BM25 lexical rescoring (default: false).
 * @param {Array<string>} excludedUrls - List of URLs to exclude from search results (default: []).
 * @param {string} geoContinent - Geographic continent from client-geo-continent header (default: '').
 * @param {string} geoCountry - Geographic country from client-geo-country header (default: '').
 * @returns {Promise<{results: Array<Object>, filters: Object, total: number, hash: string}>} An object containing:
 *          - results: Array of search results with score, highlights, and source data
 *          - filters: Available filter options from aggregations
 *          - total: Total count of filtered results (not Elasticsearch total)
 *          - hash: Deterministic hash referencing the analytics event
 */
const search = async (
  query,
  filters,
  language,
  offset = 0,
  limit = 10,
  role = '',
  bm25Enabled = false,
  excludedUrls = [],
  geoContinent = '',
  geoCountry = '',
) => {
  const esClient = getEsClient();
  // Determine whether we should apply the relaxed, role-aware tuning profile.
  const hasRoleContext = typeof role === 'string' && role.trim().length > 0;
  const tuningProfile = hasRoleContext
    ? SEARCH_TUNING.roleEnhanced
    : SEARCH_TUNING.default;
  const { knn: knnConfig, filters: filterConfig } = tuningProfile;

  // Normalize query for Finnish language (slang/abbreviations → canonical names)
  const normalizedQueryResult =
    language === 'fi' ? normalizeFinnishUniQuery(query) : null;
  const searchQuery = normalizedQueryResult?.normalizedQuery || query;

  // Build texts for different search components using normalized query.
  // The feature flag controls whether we enrich the query with role/locale
  // cues before generating embeddings, or pass the query through as-is.
  const textForEmbedding = USE_ROLE_AWARE_EMBEDDING_TEXT
    ? buildEmbeddingText(searchQuery, role, language)
    : searchQuery;

  // Build audience emphasis/de-emphasis based on role + detected intents.
  // Use original query for intent detection to preserve user's original phrasing
  // and the explicit language parameter instead of unreliable auto-detection.
  const { emphasis: audienceEmphasis, deEmphasis: audienceDeEmphasis } =
    getAudienceEmphasis(role, query, language);

  const combinedDeEmphasis = [audienceDeEmphasis].filter(
    (config) => config !== null,
  );

  // Get embeddings using role-aware rewritten text
  const embeddings = await getEmbeddings(textForEmbedding);

  const allowedSourceFields = [
    'title',
    'body',
    'summaries',
    'url',
    'changed',
    'lastmod',
    'site',
    'summaries',
  ];

  const filterQueries = filters ? buildFilterQueries(filters) : [];

  try {
    // Global filtering strategy: Always fetch from the beginning to ensure
    // consistent filtering regardless of the requested page number.
    // This approach:
    // 1. Fetches enough results to detect score drops beyond the requested page
    // 2. Applies filtering globally (not per-page) for consistency
    // 3. Then paginates from the filtered set
    //
    // Calculate fetch size: requested range + buffer to capture drops beyond.
    // Minimum 100 to ensure adequate data for statistical analysis.
    const buffer = 20; // Extra results to capture score drops beyond requested page
    const fetchSize = Math.max(offset + limit + buffer, 100);

    // Lexical clauses: used later in rescore (BM25/tie-breaker).
    // Use normalized query for better matching (slang → canonical names).
    const lexicalShouldClauses = [
      // Phrase matching across multiple fields with field-specific boosts.
      // Higher boost on title fields indicates title matches are more important.
      {
        multi_match: {
          query: searchQuery,
          fields: [
            'title',
            'body',
            'field_paragraph_title',
            'field_paragraph_body',
          ],
          type: 'phrase', // Exact phrase matching for better precision
          boost: 1, // Overall boost for this query type
        },
      },
      // Exact phrase match in title (highest boost for exact title matches).
      {
        match_phrase: {
          title: {
            query: searchQuery,
            boost: 1.5,
            slop: 1,
          },
        },
      },
      // Exact phrase match in body (moderate boost).
      {
        match_phrase: {
          body: {
            query: searchQuery,
            boost: 1.2,
            slop: 0, // No word reordering allowed
          },
        },
      },
    ];

    // Audience emphasis clauses: used in main query (semantic-first).
    const audienceShouldClauses = [];
    addAudienceEmphasisClauses(audienceShouldClauses, audienceEmphasis);

    // Build base query for semantic search:
    // - if we have audience emphasis, use bool/should
    // - otherwise, just match_all
    let baseQuery;

    if (audienceShouldClauses.length > 0) {
      baseQuery = {
        bool: {
          should: audienceShouldClauses,
          minimum_should_match: 0,
          ...(filterQueries.length > 0 && {
            filter: filterQueries,
          }),
        },
      };
    } else {
      baseQuery =
        filterQueries.length > 0
          ? {
              bool: {
                filter: filterQueries,
                must: { match_all: {} },
              },
            }
          : { match_all: {} };
    }

    // Wrap query in function_score if de-emphasis is needed
    const boolQuery = baseQuery;

    // This applies a multiplier to the final score, not just a clause boost.
    // Note: This affects the query score portion.
    // KNN scores are combined separately.
    // Handles any configured audience-based de-emphasis.
    const finalQuery = applyDeEmphasis(
      boolQuery,
      combinedDeEmphasis.length > 0 ? combinedDeEmphasis : null,
    );

    // Build rescore functions to multiply scores of ANN candidates according to
    // emphasis (boost) and de-emphasis (multiplier) rules. This operates in a
    // second phase and preserves ANN performance of the initial kNN stage.
    const rescoreFunctions = buildRescoreFunctions(
      audienceEmphasis,
      combinedDeEmphasis,
    );

    // Build a strict filter for kNN candidates (role + intent aware)
    const knnFilter = buildKnnFilter(audienceEmphasis);

    // Execute hybrid search query combining semantic (kNN) and keyword search.
    const searchParams = {
      index: `*_${language}`,
      // Keyword search using phrase matching with different field weights.
      // Uses "should" clause so matches are additive (any can match).
      // Wrapped in function_score if de-emphasis is needed.
      query: finalQuery,
      // Always fetch from start (from: 0) for global filtering consistency.
      from: 0,
      size: fetchSize, // Fetch calculated size for filtering analysis
      // KNN (K-Nearest Neighbors) vector search for semantic similarity.
      knn: {
        field: 'embeddings.embedding_vector',
        query_vector: embeddings,
        k: Math.round(knnConfig.k),
        num_candidates: Math.round(knnConfig.numCandidates),
        ...((filterQueries.length > 0 || knnFilter) && {
          // Combine both filters into a single array
          filter: [
            ...filterQueries,
            // Restrict ANN candidates to the emphasised audience
            // where applicable.
            ...(knnFilter ? [knnFilter] : []),
          ],
        }),
      },
      _source: { includes: allowedSourceFields },
      aggs: getFilterAggregations(),
    };

    // Build rescore array so we can apply multiple stages (audience + BM25).
    const rescore = [];

    // First rescore: audience-based multiplicative adjustments.
    if (rescoreFunctions.length > 0) {
      rescore.push({
        window_size: fetchSize,
        query: {
          score_mode: 'multiply',
          query_weight: 1.0,
          rescore_query_weight: 1.0,
          rescore_query: {
            function_score: {
              query: { match_all: {} },
              functions: rescoreFunctions,
              score_mode: 'multiply',
              boost_mode: 'multiply',
            },
          },
        },
      });
    }

    // Second rescore:
    // Very light lexical/BM25 tie-breaker using phrase-based clauses.
    // Only enabled when bm25Enabled is true so that the feature can be
    // toggled via an endpoint query parameter.
    if (bm25Enabled && lexicalShouldClauses.length > 0) {
      rescore.push({
        window_size: fetchSize,
        query: {
          // Use 'total' here so the lexical score is added to the existing
          // base score (semantic + audience adjustments) in a controlled way.
          score_mode: 'total',
          query_weight: 1,
          // Keep lexical influence extremely light so it mainly breaks ties
          // between already good semantic candidates.
          rescore_query_weight: 0.1,
          rescore_query: {
            bool: {
              should: lexicalShouldClauses,
              // Require at least one lexical match for a bump
              minimum_should_match: 1,
            },
          },
        },
      });
    }

    if (rescore.length > 0) {
      searchParams.rescore = rescore;
    }

    const result = await esClient.search(searchParams);

    const allHits = result.hits?.hits || [];

    // Apply adaptive score-based filtering to identify top relevant items.
    // This removes results that don't meet quality thresholds, ensuring
    // only meaningful results are returned to users.
    //
    // Filtering parameters (tuned for optimal relevance):
    // - stdDevMultiplier: 2 (results must be within 2 std devs of mean)
    // - minScoreDropPercentage: 5% (stop on 5%+ step-by-step drop)
    // - maxCumulativeDropPercentage: 12% (stop when 12%+ below max score)
    // - plateauDetectionWindow: 5 (check last 5 scores for stability)
    // - plateauThreshold: 0.04 (4% variance indicates plateau/noise floor)
    const filteredHits = filterByStandardDeviation(
      allHits,
      filterConfig.stdDevMultiplier,
      filterConfig.minScoreDropPercentage,
      filterConfig.maxCumulativeDropPercentage,
      filterConfig.plateauDetectionWindow,
      filterConfig.plateauThreshold,
    );

    // Paginate from filtered results (not from raw Elasticsearch results).
    // This ensures each page contains equally relevant results, not just
    // the next N items which might include low-relevance noise.
    const paginatedHits = filteredHits.slice(offset, offset + limit);

    // Transform Elasticsearch hits into result objects with relevant data.
    // Apply excludedUrls filtering: hide body and summaries for excluded URLs
    const results = paginatedHits.map((hit) => {
      const transformed = transformHitToResult(hit);
      const isExcluded = excludedUrls.includes(hit._source.url);

      if (isExcluded) {
        // Hide body and summary fields for excluded URLs
        return {
          ...transformed,
          body: undefined,
          summaries: undefined,
        };
      }

      return transformed;
    });

    // Return filtered total (not Elasticsearch's total) so pagination works
    // correctly with filtered results. The total represents how many results
    // passed the quality filters, not how many exist in the index.
    const total = filteredHits.length;

    // Build a sanitized copy of results for analytics so we only store
    // fields that are already exposed to the client and useful for
    // later analysis (no internal-only metadata or highlights).
    const analyticsResults = results.map((item) => ({
      title: item.title,
      url: item.url,
      site: item.site,
      score: item.score,
    }));

    // Extract original filter names from sanitized filters for analytics.
    // The sanitized filters use mapped Elasticsearch field names, so we need
    // to reverse the mapping to get the original filter names.
    const originalFilters = reverseFilterMapping(filters);

    // Record search analytics event (fire-and-forget, never breaks search)
    // and capture the deterministic hash so the client can reference the
    // analytics document even when the response is served from CDN cache.
    const hash = recordSearchEvent({
      query,
      langcode: language,
      role,
      offset,
      totalResults: total,
      results: analyticsResults,
      filters:
        Object.keys(originalFilters).length > 0 ? originalFilters : undefined,
      geoContinent: geoContinent || '',
      geoCountry: geoCountry || '',
    });

    return {
      results: results ?? [],
      filters: processAggregationResponse(result.aggregations),
      total,
      hash,
    };
  } catch (e) {
    // Log error for debugging but don't expose details to client.
    // eslint-disable-next-line no-console
    console.error('Elasticsearch search error:', e);
    return { results: [], filters: {}, total: 0 };
  }
};

export default search;
