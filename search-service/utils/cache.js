import IORedis from 'ioredis';
import abstractCache from 'abstract-cache';
import crypto from 'crypto';

// Initialize Redis client.
const redis = new IORedis({
  host: process.env.REDIS_HOST || 'redis',
  password: process.env.REDIS_PASS || undefined,
});

// Initialize the abstract-cache with Redis as the driver.
const cache = abstractCache({
  useAwait: true,
  driver: {
    name: 'abstract-cache-redis',
    options: { client: redis },
  },
});

/**
 * Returns the cache instance.
 *
 * @returns {any} The cache instance.
 */
export const getCache = () => cache;

/**
 * Creates a cache key with a given prefix and identifier.
 *
 * @param {string} prefix - The prefix for the cache key.
 * @param {string} identifier - The unique identifier to hash.
 * @returns {string} The generated cache key.
 */
export const makeCacheKey = (prefix, identifier) => {
  const hash = crypto.createHash('sha256').update(identifier).digest('hex');
  return `${prefix}:${hash}`;
};
