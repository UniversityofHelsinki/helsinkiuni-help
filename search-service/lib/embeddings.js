import { getAiEmbeddingsClient } from '../utils/aiClient.js';
import { getCache, makeCacheKey } from '../utils/cache.js';

// Cache lifetime in milliseconds.
// Set to 2 weeks.
const cacheLifetime = 1000 * 60 * 60 * 24 * 14;

// Get the cache instance.
const cache = getCache();

/**
 * Generates embeddings for the given text using the AI client.
 *
 * @async
 * @param {string} text - The input text to generate embeddings for.
 * @returns {Promise<number[]>}
 *   A promise that resolves to an array of embedding values,
 *   or an empty array if an error occurs.
 */
const getEmbeddings = async (text) => {
  if (!text || text.trim().length === 0) {
    return [];
  }

  const cacheKey = makeCacheKey('embeddings', text);
  const cachedEmbeddings = await cache.get(cacheKey);

  if (cachedEmbeddings) {
    return cachedEmbeddings?.item;
  }

  const aiClient = getAiEmbeddingsClient();

  try {
    // @todo, cache the results to redis to avoid additional costs.
    const response = await aiClient.embeddings.create({
      model: 'text-embedding-3-small',
      input: [text],
    });

    if (response.data) {
      await cache.set(cacheKey, response.data[0].embedding, cacheLifetime);

      return response.data[0].embedding;
    }

    return [];
  } catch (e) {
    console.error('Error occurred while fetching embeddings:', e);

    return [];
  }
};

export default getEmbeddings;
