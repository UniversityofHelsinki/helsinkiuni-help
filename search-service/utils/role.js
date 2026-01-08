/**
 * Role-related constants and utility functions for search and answer services.
 */

import { detectAudienceIntents } from './intentDetector.js';

const ROLE_HINTS = {
  applicant: {
    en: 'As an applicant to the University of Helsinki, I am looking for information about: ',
    fi: 'Hakijana Helsingin yliopistoon etsin tietoa aiheesta: ',
    sv: 'Sökande till Helsingfors universitet söker information om: ',
  },
  student: {
    en: 'As a student at the University of Helsinki, I am looking for information about: ',
    fi: 'Helsingin yliopiston opiskelijana etsin tietoa aiheesta: ',
    sv: 'Som student vid Helsingfors universitet söker jag information om: ',
  },
  teacher: {
    en: 'As a teacher at the University of Helsinki, I am looking for information about: ',
    fi: 'Helsingin yliopiston opettajana etsin tietoa aiheesta: ',
    sv: 'Som lärare vid Helsingfors universitet söker jag information om: ',
  },
  researcher: {
    en: 'As a researcher at the University of Helsinki, I am looking for information about: ',
    fi: 'Helsingin yliopiston tutkijana etsin tietoa aiheesta: ',
    sv: 'Som forskare vid Helsingfors universitet söker jag information om: ',
  },
  employee: {
    en: 'As an employee at the University of Helsinki, I am looking for information about: ',
    fi: 'Helsingin yliopiston työntekijänä etsin tietoa aiheesta: ',
    sv: 'Som anställd vid Helsingfors universitet söker jag information om: ',
  },
  other: {
    en: 'I am looking for general public information about the University of Helsinki: ',
    fi: 'Etsin yleistä tietoa Helsingin yliopistosta: ',
    sv: 'Jag söker allmän information om Helsingfors universitet: ',
  },
};

/**
 * Gets the role hint prefix for a given role and language.
 *
 * @param {string} role - The user's role (optional).
 * @param {string} language - The language code (e.g., 'en', 'fi', 'sv').
 * @returns {string} The role hint prefix, or empty string if not found.
 */
export function getRoleHint(role, language) {
  return ROLE_HINTS[role]?.[language] || '';
}

/**
 * Builds role-aware embedding text by prepending a natural language role prefix
 * that mimics what a user would type when adding their role to a question.
 *
 * @param {string} userQuery - The original user query.
 * @param {string} role - The user's role (optional).
 * @param {string} language - The language code (e.g., 'en', 'fi', 'sv').
 * @returns {string} Enhanced query text for embedding generation.
 */
export function buildEmbeddingText(userQuery, role, language) {
  const prefix = getRoleHint(role, language);
  // Normalize whitespace
  const base = String(userQuery).trim().replace(/\s+/g, ' ');
  // Prepend role prefix if available
  const extended = prefix ? `${prefix}${base}` : base;
  // Cap to ~2000 chars to stay well within typical embedding limits
  return extended.slice(0, 2000);
}

/**
 * Role-specific prompt instructions for LLM system prompts.
 * Instructions are organized by role and locale.
 */
const ROLE_PROMPT_INSTRUCTIONS = {
  student: {
    en: `
    **INSTRUCTIONS**:
    - Note that students are divided into two subgroups: undergraduate students and postgraduate students.
    - When a search phrase is unclear which student subgroup it refers to, structure your response to address both subgroups.
    - Group information separately for undergraduate students and postgraduate students when applicable.
    - This ensures comprehensive coverage for all student queries.
    `,
    fi: `
    **OHJEISTUS**:
    - Huomioi, että opiskelijat jaetaan kahteen alaryhmään: perustutkinto-opiskelijat ja jatkotutkinto-opiskelijat.
    - Kun hakulause on epäselvä siitä, kumpaa opiskelijaryhmää se koskee, jäsennä vastauksesi käsittelemään molempia ryhmiä.
    - Ryhmittele tieto erikseen perustutkinto-opiskelijoille ja jatkotutkinto-opiskelijoille, kun se on soveliasta.
    - Tämä varmistaa kattavan vastauksen kaikille opiskelijakysymyksille.
    `,
    sv: `
    **VÄGLEDNING**:
    - Observera att studenter är indelade i två undergrupper: grundstudenter och avancerade studenter.
    - När en sökfras är otydlig om vilken studentundergrupp den avser, strukturera ditt svar för att behandla båda undergrupperna.
    - Gruppera information separat för grundstudenter och avancerade studenter när det är tillämpligt.
    - Detta säkerställer omfattande täckning för alla studentfrågor.
    `,
  },
  other: {
    en: `
    **INSTRUCTIONS**:
    - Cover various aspects and divide the information into categories.
    - Ask the user to specify the aspect they are interested in.
    - This ensures wide coverage for all general public queries.
    `,
    fi: `
    **OHJEISTUS**:
    - Ryhmitä tietoa eri osioista.
    - Kehoita käyttäjää määrittämään, mistä osioista hän haluaa tietää.
    - Tämä varmistaa monipuolisen vastauksen kaikille yleisille kysymyksille.
    `,
    sv: `
    **VÄGLEDNING**:
    - Täck olika aspekter och dela upp informationen i kategorier.
    - Be användaren ange vilken aspekt de är intresserade av.
    - Detta säkerställer bred täckning för alla allmänna frågor.
    `,
  },
};

/**
 * Gets role-specific prompt instructions for the LLM system prompt.
 * This function is generic and checks for instructions for any role.
 *
 * @param {string} role - The user's role (optional).
 * @param {string} locale - The locale code (e.g., 'en', 'fi', 'sv').
 * @returns {string} Role-specific instructions if they exist, or empty string if none.
 */
export function getRolePromptInstructions(role, locale) {
  if (!role || !ROLE_PROMPT_INSTRUCTIONS[role]) {
    return '';
  }

  return ROLE_PROMPT_INSTRUCTIONS[role][locale] || '';
}

/**
 * Supported audience values emitted by the data pipelines. All emphasis helpers
 * validate against this list to avoid typos and make future additions explicit.
 */
const SUPPORTED_AUDIENCES = new Set([
  'employee',
  'researcher',
  'teacher',
  'applicant',
  'student',
  'open university',
  'supervisor',
  'sisu',
  'moodle',
]);

/**
 * Maps incoming role parameters to the matching audience values.
 *
 * The mapping is intentionally conservative:
 * - Each named role (applicant, student, etc.) maps only to its own audience.
 * - The `other` profile produces no boosts so the experience remains neutral.
 * - The synthetic `default` profile is used when no role is provided and is
 *   also neutral (no boosts) so that emphasis comes only from detected intents.
 */
const ROLE_TO_AUDIENCES = {
  applicant: ['applicant'],
  student: ['student'],
  teacher: ['teacher'],
  researcher: ['researcher'],
  employee: ['employee'],
  other: [],
  default: [],
};

const AUDIENCE_FIELD = 'audience';
const AUDIENCE_BOOST = 1.3;
const AUDIENCE_DE_EMPHASIS_ENABLED = true;

/**
 * Role-specific de-emphasis configurations. These are applied as score
 * multipliers via function_score in both search and answer flows.
 *
 * Notes:
 * - Multipliers must be in the (0, 1] range. Values < 1.0 downweight matches.
 * - The synthetic `default` profile is used whenever no explicit role is
 *   provided, allowing us to tweak "no role" behaviour without touching
 *   individual endpoints.
 */
const AUDIENCE_DE_EMPHASIS_CONFIGS = {
  applicant: {
    field: AUDIENCE_FIELD,
    values: ['employee', 'supervisor', 'researcher', 'teacher'],
    multiplier: 0.5,
  },
  student: {
    field: AUDIENCE_FIELD,
    values: ['employee', 'supervisor', 'researcher', 'teacher'],
    multiplier: 0.85,
  },
  default: {
    field: AUDIENCE_FIELD,
    values: ['open university'],
    // Reduce the influence of Open University content in generic "no role"
    // searches while still allowing relevant matches to surface when strong.
    multiplier: 0.5,
  },
};

/**
 * Normalizes incoming role strings into canonical keys used by the audience
 * helpers.
 *
 * Behaviour:
 * - Trims whitespace and lowercases known role identifiers.
 * - When no role (empty / non-string) is provided, returns the synthetic
 *   `default` profile. This lets us configure baseline emphasis/de-emphasis
 *   for "no role" traffic in a single place.
 *
 * @param {string} role
 * @returns {string} canonical role key
 */
function normalizeRole(role) {
  if (typeof role !== 'string') {
    return 'default';
  }

  const normalized = role.trim().toLowerCase();

  return normalized || 'default';
}

function getAudiencesFromRole(role) {
  const normalizedRole = normalizeRole(role);
  return ROLE_TO_AUDIENCES[normalizedRole] || [];
}

function filterSupportedAudiences(values = []) {
  return values.filter((value) => SUPPORTED_AUDIENCES.has(value));
}

function getAudienceDeEmphasis(role) {
  if (!AUDIENCE_DE_EMPHASIS_ENABLED) {
    return null;
  }
  return AUDIENCE_DE_EMPHASIS_CONFIGS[role] || null;
}

/**
 * Builds role- and intent-aware emphasis configuration targeting the shared
 * `audience` keyword field. The helper collects:
 * - Role based audiences (employee, researcher, etc.)
 * - Intent detector audiences (e.g. open university, supervisor)
 * and deduplicates them before emitting a single boost config that can be
 * consumed by both lexical `should` clauses and function_score rescoring.
 *
 * @param {string} role
 * @param {string} query
 * @param {string} language
 * @returns {{ emphasis: { field: string, values: string[], boost: number } | null, deEmphasis: Object|null }}
 */
export function getAudienceEmphasis(role = '', query = '', language = '') {
  const normalizedRole = normalizeRole(role);
  const roleAudiences = getAudiencesFromRole(normalizedRole);
  const intentAudiences = detectAudienceIntents(query, language).map(
    (entry) => entry.audience,
  );

  // The `combined` array contains the unique audiences from the role
  // and the intent detector.
  // E.g. ['student', 'open university']
  // or ['employee', 'supervisor']
  // or ['student', 'moodle']
  // or ['employee'].
  const combined = filterSupportedAudiences(
    Array.from(new Set([...roleAudiences, ...intentAudiences])),
  );

  const emphasis =
    combined.length > 0
      ? {
          field: AUDIENCE_FIELD,
          values: combined,
          boost: AUDIENCE_BOOST,
        }
      : null;

  return {
    emphasis,
    deEmphasis: getAudienceDeEmphasis(normalizedRole),
  };
}
