/**
 * Utility functions for cleaning and preprocessing context sources before
 * sending them to the LLM. This ensures clean, relevant context without
 * HTML tags, scripts, cookie banners, and other noise.
 */

/**
 * Removes HTML tags, scripts, and other markup from text.
 * Also normalizes common HTML entities.
 *
 * @param {string} text - The text to clean.
 * @returns {string} The cleaned text with HTML removed.
 */
const stripHtml = (text) => {
  if (!text || typeof text !== 'string') {
    return '';
  }

  // Remove script and style tags and their content
  let cleaned = text.replace(/<script[^>]*>[\s\S]*?<\/script>/gi, '');
  cleaned = cleaned.replace(/<style[^>]*>[\s\S]*?<\/style>/gi, '');

  // Remove HTML comments
  cleaned = cleaned.replace(/<!--[\s\S]*?-->/g, '');

  // Remove all HTML tags
  cleaned = cleaned.replace(/<[^>]+>/g, '');

  // Normalize common HTML entities
  cleaned = cleaned.replace(/&nbsp;/g, ' ');
  cleaned = cleaned.replace(/&amp;/g, '&');
  cleaned = cleaned.replace(/&lt;/g, '<');
  cleaned = cleaned.replace(/&gt;/g, '>');
  cleaned = cleaned.replace(/&quot;/g, '"');
  cleaned = cleaned.replace(/&#39;/g, "'");
  cleaned = cleaned.replace(/&apos;/g, "'");

  // Decode decimal entities (using fromCodePoint for Unicode > 65535 support)
  cleaned = cleaned.replace(/&#(\d+);/g, (match, dec) => {
    const codePoint = Number(dec);
    if (Number.isNaN(codePoint)) return match;
    return String.fromCodePoint
      ? String.fromCodePoint(codePoint)
      : String.fromCharCode(codePoint);
  });

  // Decode hex entities (using fromCodePoint for Unicode > 65535 support)
  cleaned = cleaned.replace(/&#x([a-f\d]+);/gi, (match, hex) => {
    const codePoint = parseInt(hex, 16);
    if (Number.isNaN(codePoint)) return match;
    return String.fromCodePoint
      ? String.fromCodePoint(codePoint)
      : String.fromCharCode(codePoint);
  });

  return cleaned;
};

/**
 * Removes common noise patterns from text that don't contribute to meaning.
 * This includes cookie notices, tracking text, embedded video boilerplate, etc.
 *
 * @param {string} text - The text to clean.
 * @returns {string} The text with noise patterns removed.
 */
const removeNoise = (text) => {
  if (!text || typeof text !== 'string') {
    return '';
  }

  let cleaned = text;

  // Remove common cookie/consent banner fragments (targeting classic consent phrasing)
  cleaned = cleaned.replace(
    /(?:this site|our site|sivusto|verkkosivusto)[\s\S]{0,200}?(?:uses cookies|käyttää evästeitä|använder kakor)/gi,
    '',
  );
  cleaned = cleaned.replace(
    /(?:accept all cookies|hyväksy kaikki evästeet|accept cookies|cookie settings|evästeasetukset)/gi,
    '',
  );

  // Remove typical YouTube embed or iframe junk (targeting actual embed artefacts)
  cleaned = cleaned.replace(
    /(https?:\/\/(www\.)?(youtube\.com|youtu\.be)\/[^\s]+)|(youtube\.com\/embed\/[^\s"']+)/gi,
    '',
  );
  cleaned = cleaned.replace(
    /<iframe[^>]*?(youtube\.com|youtu\.be)[\s\S]*?<\/iframe>/gi,
    '',
  );

  // Remove obvious analytics script patterns (not generic words)
  cleaned = cleaned.replace(
    /(gtag\('config'|google-analytics\.com|googletagmanager\.com|fbq\(|facebook\.net\/tracking)/gi,
    '',
  );

  return cleaned.trim();
};

/**
 * Normalizes whitespace in text, ensuring consistent spacing while preserving
 * paragraph structure. This is the single source of truth for whitespace normalization.
 *
 * @param {string} text - The text to normalize.
 * @returns {string} The text with normalized whitespace.
 */
const normalizeWhitespace = (text) => {
  if (!text || typeof text !== 'string') {
    return '';
  }

  // Normalize Windows/Mac line endings
  let normalized = text.replace(/\r\n?/g, '\n');

  // Convert 2+ consecutive newlines into a paragraph marker
  normalized = normalized.replace(/\n{2,}/g, '\n\n');

  // Collapse other whitespace (but keep single newlines and paragraph breaks)
  normalized = normalized
    .split('\n')
    .map((line) =>
      line
        .replace(/[\s\u00A0\u1680\u2000-\u200A\u202F\u205F\u3000]+/g, ' ')
        .trim(),
    )
    .join('\n')
    .trim();

  return normalized;
};

/**
 * Cleans a context source by removing HTML, noise, and normalizing whitespace.
 * This is the main function to use for preprocessing context before sending to LLM.
 *
 * @param {string} source - The raw context source text to clean.
 * @returns {string} The cleaned context source ready for LLM consumption.
 */
export const cleanContextSource = (source) => {
  if (!source || typeof source !== 'string') {
    return '';
  }

  // Apply cleaning steps in order
  let cleaned = stripHtml(source);
  cleaned = removeNoise(cleaned);
  cleaned = normalizeWhitespace(cleaned);

  return cleaned;
};

/**
 * Cleans an array of context sources.
 * Filters out extremely short junk strings that don't contribute to retrieval.
 *
 * @param {string[]} sources - Array of raw context source texts.
 * @returns {string[]} Array of cleaned context sources (minimum 20 characters).
 */
export const cleanContextSources = (sources) => {
  if (!Array.isArray(sources)) {
    return [];
  }

  return sources
    .map(cleanContextSource)
    .filter((source) => source && source.length >= 20);
};
