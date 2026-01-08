/**
 * Intent Detection Utilities for Search Queries
 *
 * This module detects when users are searching for specific types of content by analyzing
 * their search queries. Currently, it can identify when someone is looking for "Open
 * University" content in Finnish, Swedish, or English.
 *
 * HOW IT WORKS:
 * When a user types a search query like "avoin yliopisto kurssit" (Open University courses),
 * this detector recognizes the intent and returns true. This information is then used to
 * adjust search result scoring - boosting Open University content when the user is clearly
 * looking for it, and de-emphasizing it otherwise.
 *
 * WHY IT'S COMPLEX:
 * Users type queries in many different ways:
 * - Different languages: "open university", "avoin yliopisto", "öppna universitetet"
 * - Typos and variations: "avoin yo", "avoinyliopisto", "open uni"
 * - Inflected forms: "avoimessa yliopistossa", "yliopistoon hakeminen"
 * - Different separators: "avoin-yliopisto", "avoin_yliopisto"
 *
 * The detector handles all these cases by:
 * 1. Normalizing the text (removing accents, fixing spacing, handling shorthand)
 * 2. Using pattern matching for common phrases
 * 3. Using fuzzy matching to catch typos and inflections
 * 4. Requiring both "open" and "university" concepts to reduce false positives
 *
 * REPLACEABILITY NOTE:
 * This is a custom implementation built to avoid external dependencies. If a better
 * quality library becomes available (e.g., a mature NLP library with intent detection,
 * better fuzzy matching, or language-aware text processing), this detector should be
 * replaced. The interface is simple (detectOpenUniversityIntent(query) -> boolean),
 * making it easy to swap implementations without affecting the rest of the codebase.
 */

/**
 * Strips diacritics (accents) from a string.
 *
 * This converts accented characters to their base form so we can match "öppna"
 * (Swedish) even when the user types "öppna" with the ö character. The function
 * uses Unicode normalization to separate the base character from its accent mark,
 * then removes the accent mark.
 *
 * Examples:
 * - "öppna" becomes "oppna"
 * - "yliopistö" becomes "yliopisto"
 * - "å" becomes "a"
 *
 * @param {string} s - The string to normalize.
 * @returns {string} The string with diacritics removed.
 */
function stripDiacritics(s) {
  // Unicode normalization: split characters into base + combining marks
  // Then remove all combining marks (the accent characters)
  return s.normalize('NFKD').replace(/[\u0300-\u036f]/g, '');
}

/**
 * Normalizes a search query to make it easier to analyze.
 *
 * This function cleans up user input so we can reliably detect intent regardless
 * of how the user typed their query. It handles:
 * - Case differences: "Avoin Yliopisto" becomes "avoin yliopisto"
 * - Accents: "öppna universitetet" becomes "oppna universitetet"
 * - Separators: "avoin-yliopisto" and "avoin_yliopisto" both become "avoin yliopisto"
 * - Extra spaces: "avoin   yliopisto" becomes "avoin yliopisto"
 * - Shorthand: "avoin yo" becomes "avoin yliopisto" (yo = yliopisto in Finnish)
 *
 * @param {string} raw - The raw query string as typed by the user.
 * @returns {string} The normalized query string ready for pattern matching.
 */
export function normalize(raw) {
  let s = raw.toLowerCase();
  s = stripDiacritics(s);
  // Convert separators (dots, dashes, slashes, underscores) to spaces
  // This handles: "avoin-yliopisto", "avoin_yliopisto", "avoin.yliopisto"
  s = s
    .replace(/[._\-/]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
  // Finnish shorthand: "yo" is commonly used for "yliopisto" (university)
  // Convert standalone "yo" to "yliopisto" so we can match it
  s = s.replace(/\byo\b/g, 'yliopisto');
  // Also handle "avoin yo" with weird spacing or zero instead of 'o'
  // This catches typos like "avoin y0" or "avoin  yo"
  s = s.replace(/\bavoin\s*y[o0]\b/g, 'avoin yliopisto');
  return s;
}

/**
 * Calculates how similar two strings are (edit distance).
 *
 * This measures how many changes (insertions, deletions, substitutions, or
 * transpositions) are needed to turn one string into another. It's used to
 * catch typos and inflected word forms.
 *
 * Examples:
 * - dlDistance("avoin", "avoin") = 0 (identical)
 * - dlDistance("avoin", "avoim") = 1 (one character difference)
 * - dlDistance("yliopisto", "yliopistossa") = 3 (three extra characters)
 *
 * The function uses Damerau-Levenshtein distance, which handles transpositions
 * (swapped letters) better than regular Levenshtein distance. For example,
 * "yliopisto" vs "yliopitso" would be 1 (transposition) instead of 2.
 *
 * @param {string} a - First string to compare.
 * @param {string} b - Second string to compare.
 * @param {number} maxDist - Maximum distance to consider (default: 1).
 *   If the distance would exceed this, we return maxDist + 1 early for performance.
 * @returns {number} The edit distance, or maxDist + 1 if exceeds maxDist.
 */
function dlDistance(a, b, maxDist = 1) {
  // Quick exit: if strings differ in length by more than maxDist,
  // they can't be within maxDist edits of each other
  if (Math.abs(a.length - b.length) > maxDist) return maxDist + 1;

  // Dynamic programming table: d[i][j] = edit distance between
  // first i characters of 'a' and first j characters of 'b'
  const da = Object.create(null); // Track last position of each character for transpositions
  const max = a.length + b.length;
  const d = Array(a.length + 2)
    .fill(null)
    .map(() => Array(b.length + 2).fill(0));
  d[0][0] = max;

  // Initialize: cost to transform empty string to first i chars of 'a' (all insertions)
  for (let i = 0; i <= a.length; i += 1) {
    d[i + 1][0] = max;
    d[i + 1][1] = i;
  }
  // Initialize: cost to transform first j chars of 'b' to empty string (all deletions)
  for (let j = 0; j <= b.length; j += 1) {
    d[0][j + 1] = max;
    d[1][j + 1] = j;
  }

  // Fill the table: for each position, calculate minimum cost of:
  // - Substitution: change a[i] to b[j] (cost 0 if same, 1 if different)
  // - Insertion: insert b[j] (cost 1)
  // - Deletion: delete a[i] (cost 1)
  // - Transposition: swap two adjacent characters (cost 1)
  for (let i = 1; i <= a.length; i += 1) {
    let db = 0; // Last position where we saw b[j-1] in string 'a'
    for (let j = 1; j <= b.length; j += 1) {
      const i1 = da[b[j - 1]] || 0; // Last position of b[j-1] in 'a'
      const j1 = db; // Last position where we saw b[j-1]
      let cost = 1;
      if (a[i - 1] === b[j - 1]) {
        cost = 0; // Characters match, no substitution needed
        db = j;
      }
      d[i + 1][j + 1] = Math.min(
        d[i][j] + cost, // substitution: change a[i-1] to b[j-1]
        d[i + 1][j] + 1, // insertion: insert b[j-1]
        d[i][j + 1] + 1, // deletion: delete a[i-1]
        d[i1][j1] + (i - i1 - 1) + 1 + (j - j1 - 1), // transposition: swap adjacent chars
      );
    }
    da[a[i - 1]] = i; // Remember where we last saw this character
  }
  const distance = d[a.length + 1][b.length + 1];
  return distance;
}

/**
 * Checks if any word in a sentence is similar enough to a keyword.
 *
 * This function splits the sentence into words and checks if any word is within
 * 'maxDist' edits of the keyword. This catches:
 * - Inflected forms: "yliopisto" matches "yliopistossa" (within 2 edits)
 * - Typos: "yliopisto" matches "yliopitso" (within 1 edit)
 * - Variations: "avoin" matches "avoimessa" (within 1 edit)
 *
 * Example:
 * - tokenFuzzyHit("haku avoimeen yliopistoon", "yliopisto", 2) = true
 *   (because "yliopistoon" is within 2 edits of "yliopisto")
 *
 * @param {string} sentence - The sentence to search in (normalized text).
 * @param {string} keyword - The keyword to match against.
 * @param {number} maxDist - Maximum edit distance allowed (default: 1).
 *   Higher values allow more differences (useful for long inflected words).
 * @returns {boolean} True if any word in the sentence fuzzy-matches the keyword.
 */
function tokenFuzzyHit(sentence, keyword, maxDist = 1) {
  const toks = sentence.split(/\s+/);

  return toks.some((token) => {
    const tokenLen = token.length;
    const keyLen = keyword.length;
    const longest = Math.max(tokenLen, keyLen);
    const shortest = Math.min(tokenLen, keyLen);

    // Avoid fuzzy matches for very short tokens (2 characters or less), as these
    // are often common stopwords and can easily collide with unrelated words.
    // For such short tokens we only allow exact matches.
    if (shortest <= 2 && token !== keyword) {
      return false;
    }

    // Cap the effective maximum distance based on token length so that very short
    // words cannot fuzzy-match much longer ones. This keeps fuzzy matching focused
    // on genuine typos and inflections between words of comparable length.
    const effectiveMaxDist = Math.min(maxDist, Math.floor(longest / 2));

    // If clamped distance is zero or negative, only exact matches are allowed.
    if (effectiveMaxDist <= 0) {
      if (token === keyword) {
        return true;
      }
      return false;
    }

    const distance = dlDistance(token, keyword, effectiveMaxDist);
    if (distance <= effectiveMaxDist) {
      return true;
    }

    return false;
  });
}

/**
 * Precompiled regex patterns for detecting Open University phrases, grouped
 * by locale. Patterns work on normalized text (after accents are stripped
 * and spacing is fixed).
 *
 * Patterns match:
 * - English (en): "open university", "open uni"
 * - Finnish (fi): "avoin yliopisto", "avoimen yliopisto", "avoinyliopisto", "avoin yo"
 * - Swedish (sv): "oppna universitet", "oppna universitetet", "oppnauniversitet"
 */
const OPEN_UNIVERSITY_PATTERNS_EN = [
  // English: "open uni" or "open university"
  /\bopen\s*uni(versity)?\b/,
];

const OPEN_UNIVERSITY_PATTERNS_FI = [
  // Finnish: "avoin yliopisto" or "avoimen yliopisto" (with space)
  // Note: \b at end allows for inflected forms like "yliopiston", "yliopistossa"
  /\bavoi(n|men)\s*yliopisto/,
  // Finnish: "avoinyliopisto" (compound word, no space)
  /\bavoinyliopisto/,
  // Finnish shorthand: "avoin yo" (yo = yliopisto)
  // Also catches "avoin y0" (typo with zero instead of 'o')
  /\bavoin\s*y[o0]\b/,
];

const OPEN_UNIVERSITY_PATTERNS_SV = [
  // Swedish: "oppna universitet" or "oppna universitetet" (with space)
  // Note: "öppna" becomes "oppna" after diacritic stripping
  // Removed \b at end to allow inflected forms
  /\boppna\s*universitet(et)?/,
  // Swedish: "oppnauniversitet" (compound word, no space)
  /\boppnauniversitet(et)?/,
];

const OPEN_UNIVERSITY_PATTERNS_BY_LOCALE = {
  fi: OPEN_UNIVERSITY_PATTERNS_FI,
  sv: OPEN_UNIVERSITY_PATTERNS_SV,
  en: OPEN_UNIVERSITY_PATTERNS_EN,
};

const ALL_OPEN_UNIVERSITY_PATTERNS = [
  ...OPEN_UNIVERSITY_PATTERNS_EN,
  ...OPEN_UNIVERSITY_PATTERNS_FI,
  ...OPEN_UNIVERSITY_PATTERNS_SV,
];

/**
 * Detects if a search query indicates the user wants Open University content.
 *
 * This is the main function that determines whether to boost or de-emphasize
 * Open University results. It uses a three-stage detection strategy to catch
 * queries in various forms and languages.
 *
 * DETECTION STRATEGY:
 *
 * Stage 1 - Pattern Matching (fast, catches common phrases):
 *   Checks if the query matches known patterns like "open university",
 *   "avoin yliopisto", etc. This catches most cases quickly.
 *
 * Stage 2 - Fuzzy Token Matching (catches inflections and typos):
 *   Looks for two things:
 *   - An "openness" word: "avoin", "oppna", or "open" (in any language)
 *   - A "university" word: "yliopisto", "universitet", or "university"
 *   Both must be present to reduce false positives. Uses fuzzy matching
 *   to catch inflected forms like "yliopistossa" (in the university) or
 *   "avoimessa" (in the open).
 *
 * Stage 3 - Compound Word Detection (safety net):
 *   Checks for compound words without spaces, like "avoinyliopistossa"
 *   (in the open university). This catches cases where normalization
 *   didn't separate the words properly.
 *
 * WHY REQUIRE BOTH WORDS:
 * We require both "open" and "university" concepts to avoid false positives.
 * For example, "yliopisto ranking" should NOT trigger (no "open" concept),
 * and "open source university project" should NOT trigger (different meaning
 * of "open").
 *
 * @param {string} rawQuery - The raw search query as typed by the user.
 * @returns {boolean} True if Open University intent is detected, false otherwise.
 */
/**
 * Normalizes helper data passed to every detector for consistent processing.
 *
 * @param {string} rawQuery
 * @param {string|null} locale
 * @returns {{ normalized: string, compact: string, locale: string|null }}
 */
function buildDetectorContext(rawQuery, locale) {
  const normalized = normalize(rawQuery);
  const compact = normalized.replace(/\s+/g, '');

  return { normalized, compact, locale };
}

/**
 * Core Open University detection logic reused by both the legacy export and
 * the generic audience detection pipeline.
 *
 * @param {{ normalized: string, compact: string, locale: string|null }} context
 * @returns {false|{ reason: string }}
 */
function detectOpenUniversityFromNormalized(context) {
  const { normalized, compact, locale } = context;

  const patternsForLocale =
    (locale && OPEN_UNIVERSITY_PATTERNS_BY_LOCALE[locale]) ||
    ALL_OPEN_UNIVERSITY_PATTERNS;

  if (patternsForLocale.some((re) => re.test(normalized))) {
    return { reason: 'open_university_pattern' };
  }

  // Fuzzy Open University matching is only enabled for Finnish queries and uses
  // Finnish keywords. English and Swedish are matched via patterns/compounds.
  let hasOpenness = false;
  let hasUniversity = false;

  if (locale === 'fi') {
    // Treat a small, curated set of Finnish "openness" word forms as valid signals.
    // We intentionally keep the Damerau–Levenshtein parameters unchanged and instead
    // add explicit variants so that common inflected forms like "avoimessa" can be
    // recognized without globally loosening the fuzzy-matching rules.
    hasOpenness =
      tokenFuzzyHit(normalized, 'avoin', 4) ||
      tokenFuzzyHit(normalized, 'avoimessa', 4) ||
      tokenFuzzyHit(normalized, 'avoimeen', 4) ||
      tokenFuzzyHit(normalized, 'avoimen', 4);

    hasUniversity = tokenFuzzyHit(normalized, 'yliopisto', 3);
  }

  if (hasOpenness && hasUniversity) {
    return { reason: 'open_university_fuzzy_pair' };
  }

  if (
    compact.includes('avoinyliopisto') ||
    compact.includes('oppnauniversitet') ||
    compact.includes('openuniversity')
  ) {
    return { reason: 'open_university_compound' };
  }

  return false;
}

/**
 * Helper to escape regex special characters.
 *
 * @param {string} value
 * @returns {string}
 */
function escapeRegex(value) {
  return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Keywords that should trigger supervisor intent after normalization, grouped
 * by locale. Strings are kept in their natural form for readability and
 * normalized when compiling regexes so diacritics are handled consistently
 * (e.g. "esihenkilö" → "esihenkilo").
 */
const SUPERVISOR_KEYWORDS_EN = [
  'supervisor',
  'manager',
  'team leader',
  'director',
  'administrator',
  'executive',
  'boss',
];

const SUPERVISOR_KEYWORDS_FI = [
  'esihenkilö',
  'esimies',
  'johtaja',
  'päällikkö',
  'pomo',
  'tiiminvetäjä',
];

const SUPERVISOR_KEYWORDS_SV = [
  'chef',
  'arbetsledare',
  'handledare',
  'föreståndare',
  'ledare',
  'direktör',
  'bossen',
];

function buildSupervisorPattern(keyword) {
  const normalizedKeyword = normalize(keyword);
  const escaped = escapeRegex(normalizedKeyword);
  const spaced = escaped.replace(/\s+/g, '\\s+');
  const hasSpace = /\s/.test(normalizedKeyword);
  const suffix = hasSpace ? '' : '(?:[a-z]{0,4})?';
  return new RegExp(`\\b${spaced}${suffix}\\b`);
}

const SUPERVISOR_PATTERNS_EN = SUPERVISOR_KEYWORDS_EN.map(
  buildSupervisorPattern,
);
const SUPERVISOR_PATTERNS_FI = SUPERVISOR_KEYWORDS_FI.map(
  buildSupervisorPattern,
);
const SUPERVISOR_PATTERNS_SV = SUPERVISOR_KEYWORDS_SV.map(
  buildSupervisorPattern,
);

const SUPERVISOR_PATTERNS_BY_LOCALE = {
  fi: SUPERVISOR_PATTERNS_FI,
  sv: SUPERVISOR_PATTERNS_SV,
  en: SUPERVISOR_PATTERNS_EN,
};

const SUPERVISOR_PATTERNS = [
  ...SUPERVISOR_PATTERNS_EN,
  ...SUPERVISOR_PATTERNS_FI,
  ...SUPERVISOR_PATTERNS_SV,
];

/**
 * Supervisor intent detection built with the same primitives used for the
 * Open University detector. The logic focuses on recognizing the key Finnish
 * concepts (esimies, esimiestyö), English "supervisor/supervision", and Swedish
 * "handledare/chefsutbildning" variants. Detection intentionally stays modular
 * so new signals (e.g. HR campaign keywords) can be appended later.
 *
 * @param {{ normalized: string, compact: string, locale: string|null }} context
 * @returns {false|{ reason: string }}
 */
function detectSupervisorFromNormalized(context) {
  const { normalized, compact, locale } = context;

  const patternsForLocale =
    (locale && SUPERVISOR_PATTERNS_BY_LOCALE[locale]) || SUPERVISOR_PATTERNS;

  if (patternsForLocale.some((re) => re.test(normalized))) {
    return { reason: 'supervisor_pattern' };
  }

  // Fuzzy supervisor keyword matching is only enabled for Finnish queries and
  // uses the Finnish supervisor keyword set. Other locales rely on patterns and
  // compound-word detection.
  let hasSupervisorKeyword = false;

  if (locale === 'fi') {
    hasSupervisorKeyword = SUPERVISOR_KEYWORDS_FI.some((keyword) => {
      const normalizedKeyword = normalize(keyword).replace(/\s+/g, ' ').trim();
      const tokens = normalizedKeyword.split(' ');
      return tokens.every((token) => tokenFuzzyHit(normalized, token, 3));
    });
  }

  if (hasSupervisorKeyword) {
    return { reason: 'supervisor_fuzzy_keyword' };
  }

  if (compact.includes('esimies') || compact.includes('supervisor')) {
    return { reason: 'supervisor_compound' };
  }

  return false;
}

/**
 * Detects queries that explicitly mention Sisu, the study information system.
 *
 * This detector is intentionally simple: any standalone "sisu" token in the
 * normalized query is treated as a strong signal that Sisu-specific content
 * should be emphasized. Normalization already lowercases and strips accents,
 * so we only need a basic word-boundary match here.
 *
 * @param {{ normalized: string, compact: string }} context
 * @returns {false|{ reason: string }}
 */
function detectSisuFromNormalized(context) {
  const { normalized } = context;

  if (/\bsisu\b/.test(normalized)) {
    return { reason: 'sisu_keyword' };
  }

  return false;
}

/**
 * Detects queries that explicitly mention Moodle, the learning platform.
 *
 * Like the Sisu detector, this uses a straightforward word-boundary match on
 * the normalized query. This keeps the signal focused on clear, explicit
 * queries such as "moodle login" or "moodle course" without trying to infer
 * intent from indirect phrasing.
 *
 * @param {{ normalized: string, compact: string }} context
 * @returns {false|{ reason: string }}
 */
function detectMoodleFromNormalized(context) {
  const { normalized } = context;

  if (/\bmoodle\b/.test(normalized)) {
    return { reason: 'moodle_keyword' };
  }

  return false;
}

/**
 * Registry describing how to detect each supported audience intent.
 * Each detector receives the normalized query plus helper metadata and
 * returns either `false` or details about the match (used for debugging,
 * logging, or future confidence scoring).
 */
const AUDIENCE_INTENT_DETECTORS = [
  {
    audience: 'open university',
    detect: (context) => detectOpenUniversityFromNormalized(context),
  },
  {
    audience: 'supervisor',
    detect: (context) => detectSupervisorFromNormalized(context),
  },
  {
    audience: 'sisu',
    detect: (context) => detectSisuFromNormalized(context),
  },
  {
    audience: 'moodle',
    detect: (context) => detectMoodleFromNormalized(context),
  },
];

/**
 * Detects all supported audience intents from a raw user query.
 *
 * @param {string} rawQuery
 * @param {string|null} locale
 * @returns {Array<{ audience: string, reason: string }>}
 */
export function detectAudienceIntents(rawQuery, locale = null) {
  if (!rawQuery || !rawQuery.trim()) {
    return [];
  }

  const context = buildDetectorContext(rawQuery, locale);
  const matches = [];

  AUDIENCE_INTENT_DETECTORS.forEach((detector) => {
    const result = detector.detect(context);
    if (result) {
      matches.push({
        audience: detector.audience,
        reason: result.reason,
      });
    }
  });

  return matches;
}

/**
 * Legacy helper retained for backwards compatibility. Internally this now
 * forwards to the generalized audience intent detection pipeline so existing
 * callers continue to work without modification.
 *
 * @param {string} rawQuery
 * @param {string|null} locale
 * @returns {boolean}
 */
export function detectOpenUniversityIntent(rawQuery, locale = null) {
  return detectAudienceIntents(rawQuery, locale).some(
    (entry) => entry.audience === 'open university',
  );
}
