/**
 * Language Detection Utility
 *
 * This module provides automatic language detection for search queries using
 * the franc library. It is used by the search-service backend to detect
 * when a user's query language differs from the page language.
 *
 * The detection is integrated into the /api/answer/:language endpoint in
 * search-service/server.js. When a mismatch is detected, the backend returns
 * a special response that triggers the frontend React component to display
 * a notification instead of the AI summary.
 *
 * Related Files:
 * - search-service/server.js: Uses this module in the answer endpoint
 * - web/themes/custom/unihelp/src/js/search/Search.jsx: Handles mismatch response
 *
 * Library: franc (https://github.com/wooorm/franc)
 * - Language detection library with support for 187+ languages
 * - Uses trigram-based statistical analysis
 */

// eslint-disable-next-line import/no-extraneous-dependencies
import { franc } from 'franc';

/**
 * Maps ISO 639-3 language codes from franc to our locale codes.
 *
 * franc returns ISO 639-3 codes (fin, swe, eng) which we map to
 * our Drupal locale codes (fi, sv, en).
 *
 * @readonly
 * @type {Record<string, string>}
 */
const LANGUAGE_CODE_MAP = {
  fin: 'fi', // Finnish
  swe: 'sv', // Swedish
  eng: 'en', // English
};

/**
 * Allowed ISO 639-3 language codes for detection.
 *
 * We explicitly restrict franc to these to avoid noisy detections
 * from unrelated languages.
 *
 * @readonly
 * @type {string[]}
 */
const ALLOWED_LANGS = ['fin', 'swe', 'eng'];

/**
 * Supported locale codes in our system.
 *
 * @readonly
 * @type {Set<string>}
 */
const SUPPORTED_LOCALES = new Set(['fi', 'sv', 'en']);

/**
 * Minimum query length for reliable *statistical* language detection.
 *
 * Shorter queries are primarily handled by high-precision
 * Finnish/Swedish heuristics below. For text shorter than this
 * threshold we only return a language if we have a very strong
 * morphological / lexical signal, otherwise we return null.
 */
const MIN_QUERY_LENGTH = 25;

/**
 * Minimum number of words required for reliable language detection.
 * Each word must have at least this many characters.
 */
const MIN_WORD_LENGTH = 4;
const MIN_WORDS_COUNT = 2;

/**
 * Regular expressions for Finnish morphological and lexical signals.
 * These are designed to be high-precision and capture forms that are
 * extremely rare in Swedish.
 */
const FINNISH_CASE_SUFFIX_RE =
  /\b\w+(ssa|ssä|sta|stä|lla|llä|lle|ksi|tta|ttä|seen|lta|ltä|na|nä|ineen)\b/;
const FINNISH_CLITIC_RE = /\b\w+(kin|kaan|kään|han|hän|pa|pä)\b/;
const FINNISH_STRONG_WORD_RE =
  /\b(että|kun|koska|jos|vaikka|mutta|tai|sekä|eli|niin|vaan|myös|tämä|nämä|tuo|nuo|se|ne|minä|sinä|hän|me|te|he)\b/;
const FINNISH_COMMON_VERB_RE =
  /\b(olen|menen|tulen|teen|saan|toimitan|haen|luen|kirjoitan|asuin|asun|opiskelen)\b/;

/**
 * Regular expressions for Swedish lexical signals.
 */
const SWEDISH_STRONG_WORD_RE =
  /\b(och|att|det|den|denna|detta|en|ett|jag|du|han|hon|vi|ni|de|inte|för|på|med|som|är|var|har|kan|vill|ska)\b/;

/**
 * Checks if text is very likely Finnish based on morphology and high-frequency
 * function words. Designed to have high precision rather than recall: it
 * should only return true when we are almost certain the text is Finnish.
 *
 * @param {string} text - Raw user input text.
 * @returns {boolean} True if text is clearly Finnish.
 */
const isClearlyFinnish = (text) => {
  const lower = text.toLowerCase();

  if (
    FINNISH_CASE_SUFFIX_RE.test(lower) ||
    FINNISH_CLITIC_RE.test(lower) ||
    FINNISH_STRONG_WORD_RE.test(lower) ||
    FINNISH_COMMON_VERB_RE.test(lower)
  ) {
    return true;
  }

  return false;
};

/**
 * Checks if text is very likely Swedish based on orthography (å) and
 * common function words. Like {@link isClearlyFinnish}, this aims for
 * high precision.
 *
 * @param {string} text - Raw user input text.
 * @returns {boolean} True if text is clearly Swedish.
 */
const isClearlySwedish = (text) => {
  const lower = text.toLowerCase();

  if (lower.includes('å')) {
    return true;
  }

  if (SWEDISH_STRONG_WORD_RE.test(lower)) {
    return true;
  }

  return false;
};

/**
 * Detects the language of a given text query.
 *
 * Uses franc library to detect language and maps ISO 639-3 codes
 * to our locale codes. The detection is limited to only our supported
 * languages (Finnish, Swedish, English) for improved accuracy and performance.
 *
 * Detection Behavior:
 * - For very short text (length < 25) we only return a language if we have
 *   strong Finnish/Swedish heuristic signals; otherwise we return null.
 * - For longer text we first try high-precision heuristics to resolve
 *   Finnish vs Swedish, then fall back to franc with an allowlist
 *   (['fin', 'swe', 'eng']).
 * - Still requires at least 2 reasonably long words for franc-based
 *   detection to reduce false positives.
 * - Returns null if query is too short, doesn't meet word requirements,
 *   detection fails, or language is unsupported.
 * - Only returns a language code if detection is confident and language
 *   is supported.
 * - Uses franc's 'only' option to limit detection to ALLOWED_LANGS.
 *
 * This function is called by the search-service backend before generating
 * AI answers. If the detected language differs from the page language,
 * a language mismatch response is returned instead of generating an answer.
 *
 * @param {string} query - The text query to detect language from.
 * @returns {string|null} The detected locale code ('fi', 'sv', 'en') or null if detection fails/unsupported.
 */
const detectLanguage = (query) => {
  // Return null for empty or non-string input
  if (!query || typeof query !== 'string') {
    return null;
  }

  const trimmedQuery = query.trim();

  if (trimmedQuery.length === 0) {
    return null;
  }

  // For very short text, only use high-precision heuristics.
  // We treat everything else as undetermined to avoid noisy franc results.
  if (trimmedQuery.length < MIN_QUERY_LENGTH) {
    if (isClearlyFinnish(trimmedQuery)) {
      return LANGUAGE_CODE_MAP.fin;
    }

    if (isClearlySwedish(trimmedQuery)) {
      return LANGUAGE_CODE_MAP.swe;
    }

    return null;
  }

  // Validate that query has at least 2 words with 4+ characters each
  // for franc-based statistical detection. This reduces false positives
  // for short queries or single-word queries.
  const words = trimmedQuery
    .split(/\s+/)
    .filter((word) => word.length >= MIN_WORD_LENGTH);

  if (words.length < MIN_WORDS_COUNT) {
    // We still allow heuristic-based Finnish/Swedish detection here.
    if (isClearlyFinnish(trimmedQuery)) {
      return LANGUAGE_CODE_MAP.fin;
    }

    if (isClearlySwedish(trimmedQuery)) {
      return LANGUAGE_CODE_MAP.swe;
    }

    return null;
  }

  // For longer queries, heuristics can short-circuit before calling franc.
  const finnish = isClearlyFinnish(trimmedQuery);
  const swedish = isClearlySwedish(trimmedQuery);

  if (finnish && !swedish) {
    return LANGUAGE_CODE_MAP.fin;
  }

  if (swedish && !finnish) {
    return LANGUAGE_CODE_MAP.swe;
  }

  try {
    // Detect language using franc, limiting to only our supported languages.
    const detectedCode = franc(trimmedQuery, {
      only: ALLOWED_LANGS,
      minLength: MIN_QUERY_LENGTH,
    });

    // Return null if detection failed or returned undetermined.
    if (!detectedCode || detectedCode === 'und') {
      return null;
    }

    // If franc returns English, there is no fi/sv ambiguity to resolve.
    if (detectedCode === 'eng') {
      return LANGUAGE_CODE_MAP.eng;
    }

    // Resolve Finnish ↔ Swedish ambiguity when franc and heuristics disagree.
    if (detectedCode === 'fin' && swedish) {
      return LANGUAGE_CODE_MAP.swe;
    }

    if (detectedCode === 'swe' && finnish) {
      return LANGUAGE_CODE_MAP.fin;
    }

    // Map ISO 639-3 code to our locale code.
    const locale = LANGUAGE_CODE_MAP[detectedCode];

    // Safety check: return null if mapping fails (shouldn't happen with 'only' option).
    if (!locale || !SUPPORTED_LOCALES.has(locale)) {
      return null;
    }

    return locale;
  } catch (error) {
    // Return null on any error during detection.
    return null;
  }
};

export default detectLanguage;
