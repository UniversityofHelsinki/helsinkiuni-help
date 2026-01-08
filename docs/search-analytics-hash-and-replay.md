## Search analytics hash and replay

### Hash field in analytics documents

- The unified search analytics index (`config.searchAnalyticsIndex`) now stores a **deterministic hash** in the `hash` field for every event.
- The hash is computed from the logical event payload (event type + all payload fields) and **explicitly excludes**:
  - `@timestamp`
  - `hash` itself
- Documents that only differ in timestamp (or other transient metadata) will therefore share the same hash, allowing them to be grouped as logically identical events.

Implementation details:

- Writer: `search-service/utils/searchAnalytics.js`
  - `computeAnalyticsHash(eventType, payload)` builds a normalized copy of the payload with sorted keys and hashes it using SHA-256.
  - `writeAnalyticsEvent(eventType, payload)` attaches the resulting `hash` to the document and writes it to Elasticsearch using a fire-and-forget pattern.
- The hash is **always** computed and returned to callers, even when `SEARCH_ANALYTICS_ENABLED` is set to `false`; in that case only the indexing step is skipped.

### Hash in API responses

- Search endpoint: `GET /api/search/:language` in `search-service/server.js`
  - Returns `{ results, filters, total, hash }`.
  - `hash` comes from `recordSearchEvent` in `search-service/utils/searchAnalytics.js`.
- Answer endpoint: `GET /api/answer/:language` in `search-service/server.js`
  - For normal responses (no language mismatch), returns `{ answer, hasInformation, references, hash }`.
  - For language mismatch responses, the structure remains `{ languageMismatch, detectedLanguage, answer, hasInformation, references }` without a hash.

### Replay endpoint for cached responses

- New endpoint: `POST /api/rp` in `search-service/server.js`
  - Request body: `{ "hash": "<hash-from-response-body>" }`
  - Responses:
    - `400` if the hash is missing or empty.
    - `404` if no analytics document exists for the given hash.
    - `202` with `{ "status": "accepted" }` when a replay is successfully triggered.
- Replay logic:
  - Implemented in `replayAnalyticsEventByHash` in `search-service/utils/searchAnalytics.js`.
  - Finds the **latest** document with the given `hash` (sorted by `@timestamp` descending).
  - Clones its `_source`, overwrites `@timestamp` with the current time, and indexes a new document with the **same** `hash`.
  - All errors are logged and swallowed so replay never breaks user-facing flows.

### Frontend usage with CDN cache

- The React search UI (`web/themes/custom/unihelp/src/js/search/Search.jsx`) inspects the `X-Cache` response header on:
  - `/api/search/:language` requests
  - `/api/answer/:language` requests
- When `X-Cache` is present (indicating a cached response) and the JSON payload contains a non-empty `hash`:
  - The frontend issues a **fire-and-forget** `POST /api/rp` with `{ hash }`.
  - Errors from `/api/rp` are ignored so analytics cannot block or degrade the user experience.
- This pattern ensures that CDN-cached responses still generate fresh analytics events with the correct logical grouping via the shared `hash`.


