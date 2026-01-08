## Hybrid search rescoring (ES 8.15+)

This project uses Elasticsearch kNN (ANN) for semantic retrieval and a lexical query for keyword relevance. Because ES 8.15 exposes kNN at the root of the search request (not inside `query`), boosts and function_score-based emphasis/de-emphasis cannot be applied directly to the kNN clause.

To control the influence of domains, indices and organization types on ANN results without sacrificing ANN performance, we apply a second-phase `rescore` that multiplies scores using `function_score`.

### Why rescore is needed

- **kNN is a top-level retrieval**: In ES 8.x, `knn` lives at the root; it does not accept per-clause boosts in the same way as lexical queries.
- **Preserve ANN performance**: Moving vector similarity into `script_score` for weighting would disable ANN acceleration. Rescore lets us keep ANN and still adjust scores.
- **Soft weighting beyond hard filters**: `knn.filter` is great for must-have filters, but emphasis/de-emphasis is a soft preference that should multiply, not hard-include/exclude.

### How it works

1. Run kNN at the root to retrieve nearest neighbors (ANN).
2. Run lexical `query` with role/intent-aware audience emphasis and optional (currently disabled) de-emphasis (this affects lexical score).
3. Apply `rescore` with a `function_score` that:
   - Adds emphasis rules (weights > 1.0) for the `audience` values we want to promote.
   - Adds de-emphasis rules (weights < 1.0) to gently reduce scores for certain fields/values.
   - Uses `score_mode: multiply` and `boost_mode: multiply` so the rescore acts as a true multiplier on the existing score (kNN + lexical).

### Configuration and tuning

- Source of rules:
  - Audience emphasis / optional de-emphasis from `getAudienceEmphasis(role, query)` in `search-service/utils/role.js`. (De-emphasis is guarded by a feature flag and is currently disabled.)
- Function builder:
  - `buildRescoreFunctions` in `search-service/utils/queryBuilder.js` converts the emphasis/de-emphasis configs into `function_score.functions`.
- Window size:
  - `search.js` uses `window_size = fetchSize` to cover all retrieved hits for global filtering.
  - `answer.js` uses a conservative `window_size = 200` (k=20, `num_candidates=1000`), which is sufficient for context selection.
  - Increase window size if you see top results outside the window not receiving weighting; decrease to reduce overhead.
- Relative influence:
  - Adjust weights in role/intent configs (e.g., `boost: 3`, `multiplier: 0.75`).
  - Optionally tune `rescore.query.query_weight` and `rescore.query.rescore_query_weight` if you need stronger/weaker rescore impact globally.

### Role-aware recall tuning

- `search-service/services/search.js` now applies a relaxed tuning profile whenever the REST search endpoint receives a non-empty `role` parameter.
- Role-aware searches increase kNN coverage (`k=180`, `num_candidates=2600`) to surface more semantic neighbors for that audience, while neutral searches keep the tighter `k=100` / `num_candidates=2000` pair.
- The adaptive filtering pipeline (standard deviation gate, cumulative drop, etc.) receives higher thresholds for role-aware requests (`σ * 2.3`, 7% step drop, 18% cumulative drop, 6% plateau tolerance) so that slightly noisier but still on-role hits remain in the list.
- The baseline thresholds remain unchanged for anonymous/role-less traffic, preserving the current precision-focused behavior.

### Hard filters vs soft weighting

- Use `knn.filter` and the lexical `bool` `must`/`filter` for hard constraints.
- Use rescore functions for soft preferences (emphasis/de-emphasis) to avoid eliminating potentially relevant results.

### kNN filtering

The search service applies hard filters to kNN candidates using `knn.filter` when audience emphasis is configured. This restricts the approximate nearest neighbor (ANN) search to documents matching at least one emphasis filter (e.g., `audience: student`), improving precision for role-aware searches.

- **Implementation**: The `buildKnnFilter` helper in `search-service/utils/queryBuilder.js` converts audience emphasis configuration into Elasticsearch filter DSL.
- **Behavior**:
  - Single emphasis filter: applied directly as `knn.filter`
  - Multiple emphasis filters: combined with OR logic (`bool.should` with `minimum_should_match: 1`)
  - No emphasis: `knn.filter` is omitted, allowing all documents in the ANN search
- **Relationship to rescore**:
  - `knn.filter` provides hard exclusion at the ANN candidate stage (restricts which documents are considered)
  - Rescore provides soft weighting after retrieval (multiplies scores of retrieved candidates)
  - De-emphasis is handled via rescore only, not via filters, to avoid eliminating potentially relevant results

### Files of interest

- `search-service/utils/queryBuilder.js` — `buildRescoreFunctions`, `applyDeEmphasis`, `buildKnnFilter`
- `search-service/services/search.js` — attaches `rescore` and `knn.filter` for full search results
- `search-service/services/answer.js` — attaches `rescore` and `knn.filter` when fetching context chunks

### Elasticsearch version

- Tested with ES 8.15. The rescore approach relies on standard `rescore` and `function_score` features available in ES 8.x.
