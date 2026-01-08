/**
 * Centralized configuration module for search-service.
 *
 * Reads configuration from environment variables with sensible defaults.
 * All configuration values can be overridden via environment variables.
 */

const config = {
  // Server configuration
  port: process.env.PORT || 3000,
  host: process.env.HOST || '0.0.0.0',

  // Elasticsearch configuration
  esNode: process.env.ES_NODE || 'http://localhost:9200',

  // Search analytics configuration
  searchAnalyticsEnabled: process.env.SEARCH_ANALYTICS_ENABLED !== 'false',
  searchAnalyticsIndex:
    process.env.SEARCH_ANALYTICS_INDEX || 'unihelp_search_statistics',
  analyticsApiKey: process.env.ANALYTICS_API_KEY || 'aloitus!kanava25',

  // Azure OpenAI configuration
  azureOpenAiEmbeddingsEndpoint: process.env.AZURE_OPENAI_EMBEDDINGS_ENDPOINT,
  azureOpenAiCompletionsEndpoint: process.env.AZURE_OPENAI_COMPLETIONS_ENDPOINT,
  azureOpenAiApiKey: process.env.AZURE_OPENAI_APIKEY,

  // Node environment
  nodeEnv: process.env.NODE_ENV || 'development',
};

export default config;
