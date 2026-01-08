/**
 * Search configuration and tuning presets for search and answer endpoints.
 */

// USE_ROLE_AWARE_EMBEDDING_TEXT is a feature flag to control whether
// role-aware embedding text rewriting is used for context retrieval.
// When false, embeddings are generated directly from
// the (optionally normalized) query string without additional role/locale
// decorations.
//
// Using a rewritten query like "Hakijana Helsingin yliopistoon..." changes
// the embedding and can help if your documents contain similar narrative
// context, improving semantic recall.
//
// However, it can also hurt accuracy by shifting the meaning toward admissions
// instead of the core topic.
//
// In general, short, direct query rewrites that clarify meaning
// (not add story-like framing) work best for RAG.
export const USE_ROLE_AWARE_EMBEDDING_TEXT = false;

// Tuning presets let the search and answer endpoints trade precision for recall
// when a role parameter is supplied. Role-aware searches request a larger ANN
// neighborhood (`k`) and allow slightly larger score drops before the filtering
// pipeline terminates, resulting in broader result sets tailored to that audience.
export default {
  default: {
    knn: {
      k: 100,
      numCandidates: 1500,
    },
    filters: {
      stdDevMultiplier: 2.5,
      minScoreDropPercentage: 8,
      maxCumulativeDropPercentage: 15,
      plateauDetectionWindow: 5,
      plateauThreshold: 0.04,
    },
  },
  roleEnhanced: {
    knn: {
      k: 150,
      numCandidates: 2000,
    },
    filters: {
      stdDevMultiplier: 3,
      minScoreDropPercentage: 10,
      maxCumulativeDropPercentage: 20,
      plateauDetectionWindow: 5,
      plateauThreshold: 0.06,
    },
  },
};
