/**
 * @file
 * Utility for triggering analytics replay for cached search and answer responses.
 *
 * This helper inspects the X-Cache response header and, when present together
 * with a non-empty analytics hash, issues a fire-and-forget POST request to
 * the /api/rp endpoint in the search-service backend. The purpose is to ensure
 * that CDN-cached responses still generate fresh analytics events while never
 * blocking or degrading the user experience in the browser.
 */

/**
 * Triggers analytics replay when a cached response with an analytics hash is received.
 *
 * The function performs the following steps:
 *  - Verifies that a non-empty hash value is provided.
 *  - Checks the X-Cache response header to determine whether the response was
 *    served from CDN cache.
 *  - When both conditions are met, sends a background POST request to /api/rp
 *    with the hash so that the backend can clone the latest analytics document
 *    associated with that hash and write a new one with a fresh timestamp.
 *
 * Any network errors from the replay request are deliberately ignored so that
 * analytics processing can never impact the user-facing search or answer flows.
 *
 * @param {Response} response
 *   Fetch response object to inspect for the X-Cache header.
 * @param {string} hash
 *   Analytics hash returned in the JSON payload.
 */
const triggerAnalyticsReplayIfCached = (response, hash) => {
  // Skip early if there is no hash to replay.
  if (!hash) {
    return;
  }

  // The X-Cache HTTP response header indicates whether a request was served
  // from a cache or the origin server, typically used by
  // Content Delivery Networks (CDNs) and proxy servers.
  // A HIT means the content was served from the cache,
  // while a MISS means the server had to retrieve it from the origin.
  // It is a non-standard, proprietary header, in use by Fastly. See:
  // https://www.fastly.com/documentation/reference/http/http-headers/X-Cache/
  const xCacheHeader = response.headers.get('X-Cache');

  // Only proceed when the response was served from CDN cache and explicitly
  // marked as a HIT. The value is normalised to handle potential whitespace
  // or casing differences from the CDN.
  if (!xCacheHeader || xCacheHeader.trim().toUpperCase() !== 'HIT') {
    return;
  }

  const apiBaseUrl = window.drupalSettings?.search?.base_url || '';

  // Fire-and-forget replay call.
  // Errors are intentionally ignored so that
  // analytics never affect the user-facing search or answer flows.
  fetch(`${apiBaseUrl}/api/rp`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ hash }),
  }).catch(() => {});
};
export default triggerAnalyticsReplayIfCached;
