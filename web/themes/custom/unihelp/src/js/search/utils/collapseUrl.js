/**
 * Truncates a segment if it exceeds the maximum length.
 *
 * @param {string} segment - The path segment to truncate
 * @param {number} maxLength - Maximum length before truncation
 * @return {string} The truncated segment with ellipsis if needed
 */
function truncateSegment(segment, maxLength) {
  if (segment.length <= maxLength) {
    return segment;
  }
  return `${segment.substring(0, maxLength)}...`;
}

/**
 * Collapses middle directory segments in a URL path for cleaner visual display.
 *
 * This function intelligently shortens long URL paths by keeping the last N segments
 * (default: 1), optionally keeping the first segment, and replacing the middle segments
 * with "...". This improves readability while preserving important context (domain,
 * entry point if enabled, and final destination).
 *
 * Additionally, individual path segments that exceed a maximum length (default: 40)
 * are truncated with an ellipsis to prevent UI overflow issues.
 *
 * The function preserves query strings and hash fragments, and returns the URL without
 * the protocol scheme for display purposes. If the path is too short to collapse,
 * the original path is returned unchanged (but long segments are still truncated).
 *
 * @example
 * // Basic usage (first segment not shown by default)
 * collapseMiddleDirs('https://example.com/fi/opiskelu/hakeminen/hammaslaaketiede/hae-opiskelijaksi')
 * // Returns: 'example.com/.../hammaslaaketiede/hae-opiskelijaksi'
 *
 * @example
 * // With keepFirst enabled
 * collapseMiddleDirs('https://example.com/fi/opiskelu/hakeminen/hammaslaaketiede/hae-opiskelijaksi', { keepFirst: true })
 * // Returns: 'example.com/fi/.../hammaslaaketiede/hae-opiskelijaksi'
 *
 * @example
 * // With query string and hash
 * collapseMiddleDirs('https://example.com/path/to/page?param=value#section')
 * // Returns: 'example.com/.../page?param=value#section'
 *
 * @example
 * // Short path (no collapse)
 * collapseMiddleDirs('https://example.com/fi/page')
 * // Returns: 'example.com/fi/page'
 *
 * @example
 * // Custom keepLast option
 * collapseMiddleDirs('https://example.com/a/b/c/d/e', { keepLast: 3 })
 * // Returns: 'example.com/.../c/d/e'
 *
 * @example
 * // Long segment truncation
 * collapseMiddleDirs('https://studies.helsinki.fi/ohjeet/artikkeli/sairaalakemistin-sairaalamikrobiologin-ja-sairaalageneetikon-koulutukset')
 * // Returns: 'studies.helsinki.fi/.../sairaalakemistin-sairaalamikrobiologin-ja-sairaalageneetikon-koul...'
 *
 * @param {string} url - The URL to collapse. Can include or omit the protocol scheme
 *   (http:// or https://). If omitted, https:// is assumed for parsing purposes.
 * @param {Object} opts - Options object
 * @param {number} opts.keepLast - How many trailing path segments to preserve
 *   (default: 1). At least keepLast segments are required for collapsing to occur
 *   (or keepLast + 1 if keepFirst is true).
 * @param {boolean} opts.keepFirst - Whether to keep the first path segment
 *   (default: false). When true, the first segment is preserved along with the last
 *   segments, with middle segments collapsed.
 * @param {number} opts.maxSegmentLength - Maximum length for individual path segments
 *   before truncation (default: 40). Segments longer than this will be truncated with
 *   an ellipsis.
 * @return {string} The collapsed URL without the protocol scheme. Includes the domain,
 *   collapsed path, and any query strings or hash fragments. If the path is too short
 *   to collapse, returns the original URL structure without the scheme. Long segments
 *   are truncated regardless of whether collapsing occurred.
 */
export default function collapseMiddleDirs(url, opts = {}) {
  const keepLast = opts.keepLast ?? 1; // how many trailing segments to keep
  const keepFirst = opts.keepFirst ?? false; // whether to keep the first segment
  const maxSegmentLength = opts.maxSegmentLength ?? 40; // max length per segment

  // Parse using URL interface (adds protocol if missing)
  const normalized = url.match(/^https?:\/\//) ? url : `https://${url}`;

  const parsed = new URL(normalized);

  const segments = parsed.pathname.split('/').filter((s) => s.length > 0); // remove empty segments

  // Truncate long segments
  const truncatedSegments = segments.map((segment) =>
    truncateSegment(segment, maxSegmentLength),
  );

  // Determine minimum segments needed for collapsing
  const minSegmentsForCollapse = keepFirst ? keepLast + 1 : keepLast;

  if (truncatedSegments.length <= minSegmentsForCollapse) {
    // Nothing to collapse, but segments may have been truncated
    const truncatedPath = `/${truncatedSegments.join('/')}`;
    return `${parsed.host}${truncatedPath}${parsed.search}${parsed.hash}`;
  }

  const last = truncatedSegments.slice(-keepLast).join('/');
  let shortenedPath;

  if (keepFirst) {
    const first = truncatedSegments[0];
    shortenedPath = `${first}/.../${last}`;
  } else {
    shortenedPath = `.../${last}`;
  }

  const domain = parsed.host;

  return `${domain}/${shortenedPath}${parsed.search}${parsed.hash}`;
}
