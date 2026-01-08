import getEsClient from '../utils/esClient.js';
import {
  getFilterAggregations,
  processAggregationResponse,
} from '../utils/aggregations.js';

/**
 * Get all the available filter categories.
 *
 * @param string language - Language code for the index to query.
 *
 * @returns {Promise<{ filters: { degreeProgramme: Array<object>, faculty: Array<object> } }>} - Object containing filter categories.
 */
const getAllFilters = async ({ language }) => {
  const esClient = getEsClient();

  const maxSize = 300;

  const response = await esClient.search({
    index: `*_${language}`,
    size: 0,
    body: {
      aggs: getFilterAggregations(maxSize),
    },
  });

  const filters = processAggregationResponse(response.aggregations);

  return { filters };
};

export default getAllFilters;
