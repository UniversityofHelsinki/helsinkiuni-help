/**
 * Escapes a value for CSV format.
 *
 * Wraps value in quotes if it contains special characters (comma, quote, newline).
 * Doubles any quotes within the value.
 *
 * For multi-valued fields (arrays), values are joined using ", " after each
 * element is stringified. Objects are stringified as JSON.
 *
 * @param {unknown} value - The value to escape.
 * @returns {string} Escaped CSV value.
 */
const escapeCsvValue = (value) => {
  if (value === null || value === undefined) {
    return '';
  }

  let normalizedValue = value;

  // Join arrays using ", " so multi-valued fields are readable in CSV.
  if (Array.isArray(normalizedValue)) {
    normalizedValue = normalizedValue
      .map((item) => {
        if (item === null || item === undefined) {
          return '';
        }
        if (typeof item === 'object') {
          return JSON.stringify(item);
        }
        return String(item);
      })
      .join(', ');
  } else if (typeof normalizedValue === 'object') {
    // Stringify objects as JSON so nested structures are preserved.
    normalizedValue = JSON.stringify(normalizedValue);
  }

  const stringValue = String(normalizedValue);

  // If value contains comma, quote, or newline, wrap in quotes and escape quotes
  if (
    stringValue.includes(',') ||
    stringValue.includes('"') ||
    stringValue.includes('\n')
  ) {
    // Double any existing quotes and wrap in quotes
    return `"${stringValue.replace(/"/g, '""')}"`;
  }

  return stringValue;
};

/**
 * Builds an ordered list of field keys to export based on all documents.
 *
 * Ensures we include every field that appears in any analytics document,
 * while keeping commonly used fields in a predictable position.
 *
 * @param {Array<Object>} data - Array of analytics documents from Elasticsearch.
 * @returns {Array<string>} Ordered list of field keys.
 */
const buildFieldKeys = (data) => {
  const fieldSet = new Set();

  data.forEach((doc) => {
    if (doc && typeof doc === 'object') {
      Object.keys(doc).forEach((key) => fieldSet.add(key));
    }
  });

  // Preferred key ordering for readability; remaining keys are appended sorted.
  const preferredOrder = [
    '@timestamp',
    'query',
    'langcode',
    'role',
    'offset',
    'total_results',
    'event_type',
  ];

  const fieldKeys = [];

  preferredOrder.forEach((key) => {
    if (fieldSet.has(key)) {
      fieldKeys.push(key);
      fieldSet.delete(key);
    }
  });

  // Append any remaining keys in alphabetical order for stability.
  const remainingKeys = Array.from(fieldSet).sort();
  return [...fieldKeys, ...remainingKeys];
};

/**
 * Maps internal field keys to CSV header labels.
 *
 * Currently, this is only used to map '@timestamp' to 'timestamp' for
 * backwards-compatible exports. All other fields use their raw key names.
 *
 * @param {Array<string>} fieldKeys - Ordered list of field keys.
 * @returns {Array<string>} CSV header labels.
 */
const buildHeaders = (fieldKeys) => {
  return fieldKeys.map((key) => {
    if (key === '@timestamp') {
      return 'timestamp';
    }
    return key;
  });
};

/**
 * Formats analytics data as CSV string.
 *
 * Properly escapes special characters (commas, quotes, newlines) in field values
 * to ensure valid CSV format. Handles empty/null values gracefully and includes
 * all fields present in the analytics documents.
 *
 * @param {Array<Object>} data - Array of analytics documents from Elasticsearch.
 * @returns {string} CSV formatted string with header row and data rows.
 */
const formatAnalyticsAsCsv = (data) => {
  if (!Array.isArray(data) || data.length === 0) {
    // No data, but still return a minimal header for consistency.
    const headers = ['timestamp'];
    return headers.join(',');
  }

  const fieldKeys = buildFieldKeys(data);
  const headers = buildHeaders(fieldKeys);
  const headerRow = headers.join(',');

  // Format each document as a CSV row using the full set of field keys.
  const rows = data.map((doc) => {
    const values = fieldKeys.map((key) => {
      const rawValue = doc[key];

      // Special handling for references: always export as a JSON-encoded
      // array of strings so analytics tools can reliably parse it.
      if (key === 'references' && Array.isArray(rawValue)) {
        return escapeCsvValue(JSON.stringify(rawValue));
      }

      return escapeCsvValue(rawValue);
    });
    return values.join(',');
  });

  // Combine header and data rows
  return [headerRow, ...rows].join('\n');
};

export default formatAnalyticsAsCsv;
