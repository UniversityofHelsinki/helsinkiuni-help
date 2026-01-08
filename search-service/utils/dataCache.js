/**
 * Data cache utility for loading and caching JSON data for the application lifetime.
 *
 * This module loads JSON data once when imported and caches it in memory.
 * The cached data persists for the entire application instance lifetime.
 */

// Cache object to store loaded data
const cache = new Map();

/**
 * Loads JSON data from a remote URL and caches it.
 * If the data is already cached, returns the cached version.
 *
 * @param {string} url - URL to fetch JSON data from
 * @param {string} cacheKey - Unique key to identify this data in cache
 * @returns {Promise<any>} The parsed JSON data
 */
export async function loadJsonFromUrl(url, cacheKey) {
  // Return cached data if already loaded
  if (cache.has(cacheKey)) {
    return cache.get(cacheKey);
  }

  const response = await fetch(url);

  if (!response.ok) {
    throw new Error(`HTTP error! status: ${response.status} for URL: ${url}`);
  }

  const data = await response.json();

  // Cache the parsed data
  cache.set(cacheKey, data);

  return data;
}

/**
 * Clears all cached data (useful for testing or memory management).
 */
export function clearCache() {
  cache.clear();
}
