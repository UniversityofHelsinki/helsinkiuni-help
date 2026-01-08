/**
 * Utility functions for building Elasticsearch queries with role-based
 * domain emphasis and de-emphasis, and organization type emphasis/de-emphasis.
 */

/**
 * Adds audience emphasis clauses to an existing shouldClauses array.
 *
 * @param {Array} shouldClauses - Existing should clauses array to append to.
 * @param {Object|Array|null} audienceEmphasis - Audience emphasis configuration.
 *   Can be a single object, array of objects, or null.
 * @returns {Array} The shouldClauses array with emphasis clauses added.
 */
export function addAudienceEmphasisClauses(shouldClauses, audienceEmphasis) {
  if (!audienceEmphasis) {
    return shouldClauses;
  }

  const emphasisConfigs = Array.isArray(audienceEmphasis)
    ? audienceEmphasis
    : [audienceEmphasis];

  emphasisConfigs.forEach((config) => {
    if (!config || !config.values || config.values.length === 0) {
      return;
    }

    shouldClauses.push({
      terms: {
        [config.field]: config.values,
        boost: config.boost,
      },
    });
  });

  return shouldClauses;
}

/**
 * Wraps a query in function_score if de-emphasis is needed.
 * This applies a multiplier to the final score, not just a clause boost.
 * Supports multiple de-emphasis configurations by combining them into a single
 * function_score with multiple functions.
 *
 * @param {Object} query - The base Elasticsearch query to wrap.
 * @param {Object|Array|null} deEmphasis - De-emphasis configuration(s).
 *   Can be a single object, array of objects, or null.
 *   Each object contains field, values, and multiplier.
 * @returns {Object} The query wrapped in function_score if de-emphasis is needed,
 *   otherwise returns the original query.
 */
export function applyDeEmphasis(query, deEmphasis) {
  if (!deEmphasis) {
    return query;
  }

  // Handle both array and single object configurations
  const deEmphasisConfigs = Array.isArray(deEmphasis)
    ? deEmphasis
    : [deEmphasis];

  // Filter out null/undefined configs and invalid configs
  const validConfigs = deEmphasisConfigs.filter(
    (config) => config !== null && config.values && config.values.length > 0,
  );

  if (validConfigs.length === 0) {
    return query;
  }

  // Build functions array for all de-emphasis configs
  const functions = validConfigs.map((config) => ({
    filter: {
      terms: {
        [config.field]: config.values,
      },
    },
    weight: config.multiplier,
  }));

  return {
    function_score: {
      query,
      functions,
      score_mode: 'multiply', // Multiply query score by function result (weight)
      boost_mode: 'multiply', // Multiply original score by function score
    },
  };
}

/**
 * Builds an array of function_score functions suitable for ES rescore to apply
 * emphasis (boost > 1) and de-emphasis (multiplier < 1) over candidate results
 * returned by kNN ANN retrieval. This allows multiplying kNN scores without
 * disabling ANN or moving to script_score for the first pass.
 *
 * The function accepts the same configuration objects produced by the audience
 * helper:
 * - audienceEmphasis: single object or array, each with:
 *   { field: string, values: string[], boost: number }
 * - combinedDeEmphasis: array of objects (already combined), each with:
 *   { field: string, values: string[], multiplier: number }
 *
 * @param {Object|Array|null} audienceEmphasis
 * @param {Array<Object>} combinedDeEmphasis
 * @returns {Array<Object>} Array of function_score functions for rescore
 */
export function buildRescoreFunctions(
  audienceEmphasis,
  combinedDeEmphasis = [],
) {
  const functions = [];

  const emphasisConfigs = [];
  if (Array.isArray(audienceEmphasis)) {
    emphasisConfigs.push(...audienceEmphasis);
  } else if (audienceEmphasis) {
    emphasisConfigs.push(audienceEmphasis);
  }

  // Audience emphasis to increase score for matching docs
  emphasisConfigs.forEach((cfg) => {
    if (!cfg || !cfg.values || cfg.values.length === 0) return;

    functions.push({
      filter: {
        terms: {
          [cfg.field]: cfg.values,
        },
      },
      weight: cfg.boost,
    });
  });

  // De-emphasis multipliers to reduce scores for certain fields/values
  (combinedDeEmphasis || []).forEach((cfg) => {
    if (!cfg || !cfg.values || cfg.values.length === 0) return;

    functions.push({
      filter: {
        terms: {
          [cfg.field]: cfg.values,
        },
      },
      weight: cfg.multiplier,
    });
  });

  return functions;
}

/**
 * Builds a kNN filter query from emphasis configuration.
 *
 * The idea:
 * - We re-use the same "filter" DSL that emphasis rules already define
 * - For now we only *restrict* kNN to documents that match at least one
 *   emphasis filter (e.g. audience: student)
 * - De-emphasis still happens via rescore / function_score, not filters
 *
 * @param {Object|Array|null} audienceEmphasis - Emphasis configuration.
 *   Can be a single object with {field, values, boost} or array of such objects.
 *   Also supports objects with a direct {filter} property.
 * @returns {Object|null} Elasticsearch query DSL usable as knn.filter
 */
export function buildKnnFilter(audienceEmphasis) {
  if (!audienceEmphasis) {
    return null;
  }

  // Normalize to array
  const emphasisConfigs = Array.isArray(audienceEmphasis)
    ? audienceEmphasis
    : [audienceEmphasis];

  // Collect all emphasis filters that are defined
  const filters = emphasisConfigs
    .map((cfg) => {
      if (!cfg) {
        return null;
      }

      // If config already has a filter property, use it directly
      if (cfg.filter) {
        return cfg.filter;
      }

      // Otherwise, build filter from field/values format
      if (cfg.field && cfg.values && cfg.values.length > 0) {
        return {
          terms: {
            [cfg.field]: cfg.values,
          },
        };
      }

      return null;
    })
    .filter(Boolean);

  if (filters.length === 0) {
    return null;
  }

  // Single filter: use directly
  if (filters.length === 1) {
    return filters[0];
  }

  // Multiple filters: OR them together
  return {
    bool: {
      should: filters,
      minimum_should_match: 1,
    },
  };
}
