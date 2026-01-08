import { Client } from '@elastic/elasticsearch';

/**
 * Creates and returns a new Elasticsearch client instance.
 *
 * @returns {Client} An Elasticsearch client configured with the node URL
 *   from environment variables or default.
 */
const getEsClient = () => {
  return new Client({
    node: process.env.ES_NODE || 'http://localhost:9200',
  });
};

export default getEsClient;
