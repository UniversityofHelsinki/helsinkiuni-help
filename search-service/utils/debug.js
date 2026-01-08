/**
 * Checks if the current environment is development.
 *
 * @returns {boolean} True if running in development environment, false otherwise.
 */
function isDevelopmentEnvironment() {
  return process.env.NODE_ENV === 'development';
}

/**
 * Debug logger that only logs when running in development environment.
 * Uses console.debug for all log messages.
 *
 * @param {...any} args - Arguments to log (same as console.debug).
 */
function debugLog(...args) {
  if (isDevelopmentEnvironment()) {
    console.debug(...args);
  }
}

export default debugLog;
