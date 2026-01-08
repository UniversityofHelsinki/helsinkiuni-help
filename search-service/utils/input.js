/**
 * Sanitizes a query string by removing any characters except letters,
 * numbers, spaces, and select punctuation.
 *
 * Allowed characters: Unicode letters, digits, spaces, comma, exclamation mark,
 * period, question mark, hyphen, underscore, single and double quotes.
 * Supports umlauts and other valid UTF characters.
 * Trims leading and trailing whitespace from the result.
 *
 * @param {string} [str=''] - The input string to sanitize.
 * @returns {string} The sanitized string.
 */
const sanitizeQuery = (str = '') => {
  return str.replace(/[^\p{L}\p{N}\s,!.?\-_'"]/gu, '').trim();
};

/**
 * Mapping from original filter names to Elasticsearch field names.
 * This mapping is used when sanitizing filters for Elasticsearch queries.
 *
 * Note: If Elasticsearch field names change, update this mapping accordingly.
 */
const FILTER_TO_ES_FIELD_MAPPING = {
  faculty: 'field_article_paragraph.field_paragraph_faculty.name.keyword',
  degree_programme:
    'field_article_paragraph.field_paragraph_degree_programme.name.keyword',
};

/**
 * Sanitizes the provided filters object by only including allowed filter keys
 * ('site', 'faculty', 'degree_programme') with non-empty string values.
 *
 * @param {Object} filters - The filters object to sanitize.
 * @returns {Object} A new object containing only the allowed filter keys with valid values.
 */
const sanitizeFilters = (filters) => {
  if (typeof filters !== 'object' || filters === null) {
    return {};
  }

  const allowedFilterKeys = ['site', 'faculty', 'degree_programme'];

  const sanitizedFilters = Object.entries(filters).reduce(
    (acc, [key, values]) => {
      if (allowedFilterKeys.includes(key)) {
        const valueArray = Array.isArray(values) ? values : [values];
        const filteredValues = valueArray.filter(
          (value) => typeof value === 'string' && value.trim() !== '',
        );

        if (filteredValues.length > 0) {
          acc[FILTER_TO_ES_FIELD_MAPPING[key] ?? key] = filteredValues;
        }
      }
      return acc;
    },
    {},
  );
  return sanitizedFilters;
};

/**
 * Converts sanitized filters (with Elasticsearch field names) back to original
 * filter names for analytics purposes.
 *
 * This function reverses the mapping applied by sanitizeFilters, converting
 * Elasticsearch field names back to their original filter names (e.g.,
 * 'field_article_paragraph.field_paragraph_faculty.name.keyword' → 'faculty').
 *
 * @param {Object} sanitizedFilters - Filters object with Elasticsearch field names as keys.
 * @returns {Object} Filters object with original filter names as keys.
 */
const reverseFilterMapping = (sanitizedFilters) => {
  if (typeof sanitizedFilters !== 'object' || sanitizedFilters === null) {
    return {};
  }

  // Build reverse mapping from ES field names to original filter names.
  const esFieldToFilterMapping = Object.entries(
    FILTER_TO_ES_FIELD_MAPPING,
  ).reduce((acc, [filterName, esFieldName]) => {
    acc[esFieldName] = filterName;
    return acc;
  }, {});

  const originalFilters = {};
  Object.entries(sanitizedFilters).forEach(([fieldName, values]) => {
    // Map Elasticsearch field name back to original filter name.
    const filterName = esFieldToFilterMapping[fieldName] || fieldName;
    originalFilters[filterName] = values;
  });

  return originalFilters;
};

export { sanitizeQuery, sanitizeFilters, reverseFilterMapping };
