import { AzureOpenAI } from 'openai';

/**
 * Initializes and returns an instance of AzureOpenAI client configured for embeddings.
 *
 * @returns {AzureOpenAI} An instance of the AzureOpenAI client.
 *
 * @throws {Error} If required environment variables are missing or invalid.
 *
 * @example
 * const aiClient = getAiClient();
 */
const getAiEmbeddingsClient = () => {
  const fullEndpoint = process.env.AZURE_OPENAI_EMBEDDINGS_ENDPOINT;
  const { hostname } = new URL(fullEndpoint);

  const apiKey = process.env.AZURE_OPENAI_APIKEY;
  const apiVersion = '2024-04-01-preview';
  const deployment = 'text-embedding-3-small';
  const endpoint = `https://${hostname}/`;

  const options = {
    endpoint,
    apiKey,
    deployment,
    apiVersion,
  };

  const client = new AzureOpenAI(options);

  return client;
};

/**
 * Initializes and returns an Azure OpenAI client for text completions.
 *
 * IMPORTANT: The model MUST support `response_format: { type: 'json_schema', ... }`
 * with `strict: true` for structured output to work correctly.
 * For now, we are using the hardcoded model 'gpt-4.1-mini' to avoid issues.
 *
 * @returns {AzureOpenAI} An instance of AzureOpenAI configured with endpoint, API key, deployment, and API version.
 *
 * @throws {Error} If required environment variables are missing or invalid.
 *
 * @example
 * const aiClient = getAiCompletionsClient();
 */
const getAiCompletionsClient = () => {
  const fullEndpoint = process.env.AZURE_OPENAI_COMPLETIONS_ENDPOINT;
  const { hostname } = new URL(fullEndpoint);

  const apiKey = process.env.AZURE_OPENAI_APIKEY;
  const apiVersion = '2024-12-01-preview';
  const deployment = 'gpt-4.1-mini';
  const endpoint = `https://${hostname}/`;

  const options = {
    endpoint,
    apiKey,
    deployment,
    apiVersion,
  };

  const client = new AzureOpenAI(options);

  return client;
};

export { getAiEmbeddingsClient, getAiCompletionsClient };
