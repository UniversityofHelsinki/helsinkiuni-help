/**
 * Small query rewriter for terminology synonyms.
 *
 * Goals:
 *  - Map slang/abbreviations (lääkis, oikis, psyka, jne.) to canonical names
 *  - Normalize common patterns like "miten haen X"
 *  - Produce a normalizedQuery to send to Elasticsearch + embeddings
 */

/** Helper to escape strings for RegExp construction */
function escapeRegExp(str) {
  return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Program / domain synonym configuration.
 */
const PROGRAM_SYNONYMS = [
  {
    variants: ['lääkis', 'lääkikseen', 'lääkiksen'],
    canonical: 'lääketieteellinen tiedekunta',
  },
  {
    variants: ['oikis', 'oikikseen', 'oikiksen'],
    canonical: 'oikeustieteellinen tiedekunta',
  },
  {
    variants: ['psyka', 'psykaan', 'psykan'],
    canonical: 'psykologia kandiohjelma',
  },
  {
    variants: ['eläinlääkis', 'eläinlääkikseen', 'eläinlääkiksen'],
    canonical: 'eläinlääketieteen koulutusohjelma',
  },
  {
    variants: ['valtsika', 'valtsikka', 'valtsikan', 'valtsikaan'],
    canonical: 'valtiotieteellinen tiedekunta',
  },
  {
    variants: ['psykoterapeuttikoulutukseen'],
    canonical: 'psykoterapeuttikoulutus',
  },
  {
    variants: ['tkt', 'käpistely'],
    canonical: 'tietojenkäsittelytieteen kandiohjelma',
  },
  {
    variants: ['fyssa', 'fysiikkaan', 'fyssan', 'fyssaan'],
    canonical: 'fysikaalisten tieteiden kandiohjelma',
  },
  {
    variants: ['matikka', 'matikkaan', 'matikan'],
    canonical: 'matemaattisten tieteiden kandiohjelma',
  },
  {
    variants: ['matlu'],
    canonical: 'matemaattis-luonnontieteellinen tiedekunta',
  },
  {
    variants: ['pääsyvaatimus', 'pääsyvaatimukset'],
    canonical: 'valintaperusteet',
  },
  {
    variants: ['mantsa', 'maantieteeseen', 'maantieteen'],
    canonical: 'maantieteen kandiohjelma',
  },
  {
    variants: ['humis', 'humikki', 'humanistiseen', 'humanistisen'],
    canonical: 'humanistinen tiedekunta',
  },
  {
    variants: ['polho'],
    canonical: 'poliittisen historian opiskelijat',
  },
  {
    variants: ['filosofiaan'],
    canonical: 'filosofian kandiohjelma',
  },
];

/**
 * Faculty configuration for targeted "miten haen X" patterns (Finnish only).
 *
 * - `canonical` is the full Finnish faculty name.
 * - `keywordStems` are stems / slang forms we heuristically look for
 *   in the user's query (case-insensitive, substring match).
 */
const FACULTIES = [
  {
    id: 'bio-env',
    canonical: 'bio- ja ympäristötieteellinen tiedekunta',
    keywordStems: ['bio- ja ympäristötieteell'],
  },
  {
    id: 'veterinary',
    canonical: 'eläinlääketieteellinen tiedekunta',
    keywordStems: ['eläinlääketieteell', 'eläinlääkis', 'eläinlääkik'],
  },
  {
    id: 'pharmacy',
    canonical: 'farmasian tiedekunta',
    keywordStems: ['farmasian', 'farmasia'],
  },
  {
    id: 'humanities',
    canonical: 'humanistinen tiedekunta',
    keywordStems: ['humanistis', 'humanistinen', 'humanistin'],
  },
  {
    id: 'education',
    canonical: 'kasvatustieteellinen tiedekunta',
    keywordStems: ['kasvatustieteell', 'kasvatustiede'],
  },
  {
    id: 'medicine',
    canonical: 'lääketieteellinen tiedekunta',
    keywordStems: ['lääketieteell', 'lääkis', 'lääkik'],
  },
  {
    id: 'agriculture-forestry',
    canonical: 'maatalous-metsätieteellinen tiedekunta',
    keywordStems: ['maatalous-metsätieteell', 'maatalousmetsätieteell'],
  },
  {
    id: 'science',
    canonical: 'matemaattis-luonnontieteellinen tiedekunta',
    keywordStems: ['matemaattis-luonnontieteell', 'matlu'],
  },
  {
    id: 'law',
    canonical: 'oikeustieteellinen tiedekunta',
    keywordStems: ['oikeustieteell', 'oikis', 'oikkis', 'oikik'],
  },
  {
    id: 'theology',
    canonical: 'teologinen tiedekunta',
    keywordStems: ['teologinen', 'teologis'],
  },
  {
    id: 'social-sciences',
    canonical: 'valtiotieteellinen tiedekunta',
    keywordStems: ['valtiotieteell', 'valtsika', 'valtsikk'],
  },
];

const HOW_WORDS = '(?:miten|kuinka)';

// Keep this set small to avoid overfitting / over-triggering
const APPLY_VERBS = '(?:haen|haetaan|voin\\s+hake(?:a|e)|pääsen)';

/**
 * Phrase-level patterns.
 * These capture the "intent" in the user query.
 *
 * PHRASE_PATTERNS:
 * - Each pattern has a regex `re` and a static `template` string.
 * - If a query matches a pattern, we replace the whole query with that template.
 */
const PHRASE_PATTERNS = FACULTIES.map(({ id, canonical, keywordStems }) => {
  const facultyPattern = keywordStems.map(escapeRegExp).join('|');

  // Matches questions like:
  //   "miten haen oikikseen"
  //   "miten haen opiskelemaan lääkikseen"
  //   "kuinka haen valtsikaan helsingin yliopistossa"
  //   "miten oikikseen haetaan"
  //   "miten voin hakea lääkikseen"
  //   "miten voin hakee oikikseen"
  //   "miten pääsen oikikseen"
  //
  // Still requires a faculty keyword, so:
  //   "miten haen lomaa" -> NO MATCH
  const re = new RegExp(
    [
      '^\\s*', // allow leading whitespace
      HOW_WORDS, // miten | kuinka
      '\\s+',
      '(?:',
      // 1) how + ... + verb + ... + faculty
      '.*',
      APPLY_VERBS,
      '.*(?:',
      facultyPattern,
      ')',
      '|',
      // 2) how + ... + faculty + ... + verb
      '.*(?:',
      facultyPattern,
      ').*',
      APPLY_VERBS,
      ')',
      '.*$',
    ].join(''),
    'iu',
  );

  return {
    name: `how-to-apply-${id}`,
    re,
    template: `hae opiskelijaksi ${canonical}`,
  };
});

/**
 * Apply program slang → canonical names.
 *
 * Example:
 *   "hakeminen oikikseen" → "hakeminen oikeustieteellinen koulutus"
 */
function applyProgramSynonyms(text) {
  return PROGRAM_SYNONYMS.reduce((normalized, { variants, canonical }) => {
    return variants.reduce((acc, v) => {
      const pattern = `\\b${escapeRegExp(v)}\\b`;
      const re = new RegExp(pattern, 'giu'); // g = global, i = case-insensitive, u = unicode
      return acc.replace(re, canonical);
    }, normalized);
  }, text);
}

/**
 * Apply the first matching phrase-level pattern (if any).
 *
 * Example:
 *   "mitä vaatimuksia lääkikseen"
 *     → "pääsyvaatimukset lääkikseen"
 */
function applyPhrasePatterns(original) {
  const q = original;

  const matchedPattern = PHRASE_PATTERNS.find(({ re }) => re.test(q));
  return matchedPattern ? matchedPattern.template : q;
}

/**
 * Main API: normalizeFinnishUniQuery
 *
 * @param {string} originalQuery User's raw query (Finnish, possibly slang)
 * @returns {{
 *   originalQuery: string,
 *   normalizedQuery: string,
 *   changed: boolean
 * }}
 */
function normalizeFinnishUniQuery(originalQuery) {
  const trimmed = (originalQuery || '').trim();

  if (!trimmed) {
    return {
      originalQuery: '',
      normalizedQuery: '',
      changed: false,
    };
  }

  // 1) Apply phrase-level patterns (intent handling)
  let q = applyPhrasePatterns(trimmed);

  // 2) Apply program slang → canonical names
  q = applyProgramSynonyms(q);

  return {
    originalQuery: trimmed,
    normalizedQuery: q,
    changed: q !== trimmed,
  };
}

export {
  normalizeFinnishUniQuery,
  // Exporting config in case you want to reuse it elsewhere
  PROGRAM_SYNONYMS,
  PHRASE_PATTERNS,
};
