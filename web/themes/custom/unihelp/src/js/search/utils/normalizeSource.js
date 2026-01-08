/**
 * Maps source index or domain field to a displayable source name.
 *
 * @param {object} result - A single search result object
 * @return {string} The normalized source name
 */
export default function getSourceLabel(result) {
  const index = result.index || '';

  if (index.startsWith('flamma_')) {
    return 'flamma.fi';
  }
  if (index.startsWith('studies_')) {
    return result.site;
  }

  // Fallback: extract domain from result.url
  if (result.url) {
    try {
      const url = new URL(result.url);
      return url.hostname;
    } catch (error) {
      // Silently fail and continue to fallback below
    }
  }

  return '';
}
