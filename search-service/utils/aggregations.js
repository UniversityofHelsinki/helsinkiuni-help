/**
 * Create a terms aggregation configuration.
 *
 * @param {string} field - The field to aggregate on.
 * @param {number} size - Maximum number of terms to return.
 * @returns {object} - Elasticsearch terms aggregation configuration.
 */
const createTermsAggregation = (field, size = 300) => ({
  terms: {
    field,
    size,
  },
});

/**
 * Get the default filter aggregations for search queries.
 *
 * @param {number} maxSize - Maximum number of terms to return for each aggregation.
 * @returns {object} - Object containing all filter aggregations.
 */
const getFilterAggregations = (maxSize = 300) => ({
  degree_programme: createTermsAggregation(
    'field_article_paragraph.field_paragraph_degree_programme.name.keyword',
    maxSize,
  ),
  faculty: createTermsAggregation(
    'field_article_paragraph.field_paragraph_faculty.name.keyword',
    maxSize,
  ),
  site: createTermsAggregation('site', maxSize),
});

/**
 * Process aggregation response and format it for frontend consumption.
 *
 * @param {object} aggregations - Raw aggregations response from Elasticsearch.
 * @returns {object} - Formatted filters object.
 */
const processAggregationResponse = (aggregations) => {
  const filters = {};

  if (aggregations) {
    Object.keys(aggregations).forEach((aggKey) => {
      const agg = aggregations[aggKey];
      filters[aggKey] = agg.buckets.map((bucket) => ({
        key: bucket.key,
        doc_count: bucket.doc_count,
      }));
    });
  }

  return filters;
};

export { getFilterAggregations, processAggregationResponse };
