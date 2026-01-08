#!/usr/bin/env node
/**
 * filter_www_helsinki_fi_entities.js - Collect and filter www.helsinki.fi entities by language
 * Usage:
 *   node scripts/filter_www_helsinki_fi_entities.js
 *
 * This script:
 * 1. Collects all entities from the Helsinki API (Step 1)
 * 2. Filters entities by language requirements (Step 2)
 * 3. Prompts for writable output directory (defaults to /tmp/) and stores matching entities per language using atomic writes
 *
 * Output files (in selected output directory):
 * - www_helsinki_fi_matching_entities_fi.json
 * - www_helsinki_fi_matching_entities_sv.json
 * - www_helsinki_fi_matching_entities_en.json
 *
 * NOTE! This script is not in use.
 * It can be used to test the Helsinki main site API results and
 * filtering them by language.
 * The JsonUriTimestampSource.php dataset source is used in
 * the unihelp_data_pipelines module.
 */

const {
  writeFileSync,
  renameSync,
  unlinkSync,
  existsSync,
  accessSync,
  constants,
  readFileSync,
} = require('fs');
const readline = require('readline');
const { join } = require('path');

// API endpoint configuration
const API_BASE_URL = 'https://www.helsinki.fi/fi/api/unihelp';
const LIMIT = 100;
const INITIAL_TIMESTAMP = 0;

// Default output directory; user can override at runtime
const DEFAULT_OUTPUT_DIR = join('/tmp');
const LANGUAGES = ['fi', 'sv', 'en'];

/**
 * Get and validate output directory selected by user
 */
function getOutputDirectory(directoryPath) {
  // Check if directory exists
  if (!existsSync(directoryPath)) {
    throw new Error(`Output directory does not exist: ${directoryPath}`);
  }

  // Check if directory is writable
  try {
    accessSync(directoryPath, constants.W_OK);
  } catch (error) {
    throw new Error(
      `Output directory is not writable: ${directoryPath}. Error: ${error.message}`,
    );
  }

  return directoryPath;
}

/**
 * Prompt user for preferred output directory before validation
 */
async function promptOutputDirectory(defaultDirectory) {
  const rl = readline.createInterface({
    input: process.stdin,
    output: process.stdout,
  });

  const questionText = `Enter output directory path [${defaultDirectory}]: `;

  const answer = await new Promise((resolve) => {
    rl.question(questionText, (response) => {
      rl.close();
      resolve(response.trim());
    });
  });

  if (!answer) {
    return defaultDirectory;
  }

  return answer;
}

/**
 * Fetch entities from API with pagination
 */
async function fetchEntities(timestamp) {
  const url = `${API_BASE_URL}?limit=${LIMIT}&timestamp=${timestamp}`;
  const response = await fetch(url);

  if (!response.ok) {
    throw new Error(
      `Failed to fetch data from API: ${response.status} ${response.statusText}`,
    );
  }

  const data = await response.json();

  if (!data || typeof data !== 'object') {
    throw new Error('Invalid JSON response from API');
  }

  if (!data.entities || typeof data.entities !== 'object') {
    throw new Error("Missing 'entities' in API response");
  }

  return data.entities;
}

/**
 * Find highest timestamp from entities
 */
function findHighestTimestamp(entities) {
  return Object.values(entities)
    .filter(
      (entity) => entity && typeof entity === 'object' && entity.timestamp,
    )
    .map((entity) => Number(entity.timestamp))
    .filter((timestamp) => !Number.isNaN(timestamp))
    .reduce((highest, timestamp) => Math.max(highest, timestamp), 0);
}

/**
 * Check if entity matches language requirements
 */
function matchesLanguageCriteria(entity, lang) {
  if (!entity || typeof entity !== 'object') {
    return false;
  }

  // Check id exists
  const hasId = entity.id !== undefined && entity.id !== null;
  if (!hasId) {
    return false;
  }

  // Check title.{lang} exists
  const hasTitle =
    entity.title &&
    typeof entity.title === 'object' &&
    entity.title[lang] !== undefined &&
    entity.title[lang] !== null;

  // Check rendered.{lang} exists
  const hasRendered =
    entity.rendered &&
    typeof entity.rendered === 'object' &&
    entity.rendered[lang] !== undefined &&
    entity.rendered[lang] !== null;

  return hasId && hasTitle && hasRendered;
}

/**
 * Write file atomically with validation
 */
function writeFileAtomically(filePath, data) {
  const tempPath = `${filePath}.tmp`;

  try {
    // Write to temporary file
    writeFileSync(tempPath, JSON.stringify(data, null, 2), 'utf8');

    // Validate by parsing back
    const fileContent = readFileSync(tempPath, 'utf8');
    const parsed = JSON.parse(fileContent);

    // Validate structure
    if (!parsed.entities || !Array.isArray(parsed.entities)) {
      throw new Error('Invalid file structure: missing entities array');
    }

    if (!parsed.metadata || typeof parsed.metadata !== 'object') {
      throw new Error('Invalid file structure: missing metadata object');
    }

    // Atomic rename (works on most filesystems)
    renameSync(tempPath, filePath);

    // eslint-disable-next-line no-console
    console.log(`  Successfully wrote ${filePath}`);
  } catch (error) {
    // Clean up temp file if it exists
    if (existsSync(tempPath)) {
      try {
        unlinkSync(tempPath);
      } catch (unlinkError) {
        // Ignore unlink errors
      }
    }

    // Re-throw to handle in caller
    throw error;
  }
}

/**
 * Step 1: Collect all entities from API
 */
async function collectEntities() {
  const allEntities = {};
  let currentTimestamp = INITIAL_TIMESTAMP;
  let pageNumber = 0;
  let totalEntities = 0;
  let hasMorePages = true;

  // eslint-disable-next-line no-console
  console.log('Step 1: Starting entity collection...');

  // Pagination loop
  while (hasMorePages) {
    pageNumber += 1;

    // eslint-disable-next-line no-console
    console.log(
      `  Fetching page ${pageNumber} (timestamp: ${currentTimestamp})...`,
    );

    try {
      // eslint-disable-next-line no-await-in-loop
      const entities = await fetchEntities(currentTimestamp);
      const entityCount = Object.keys(entities).length;

      if (entityCount === 0) {
        // eslint-disable-next-line no-console
        console.log('  No more entities found. Pagination complete.');
        hasMorePages = false;
        break;
      }

      // eslint-disable-next-line no-console
      console.log(`  Found ${entityCount} entities in this page`);

      // Merge entities into collection
      Object.assign(allEntities, entities);
      totalEntities += entityCount;

      // Find highest timestamp from entities in this batch
      const highestTimestamp = findHighestTimestamp(entities);

      // Check if we got a valid timestamp
      if (highestTimestamp <= currentTimestamp) {
        // eslint-disable-next-line no-console
        console.log(
          `  Warning: Highest timestamp (${highestTimestamp}) not greater than current (${currentTimestamp}).`,
        );
        // eslint-disable-next-line no-console
        console.log('  This may indicate all entities have been collected.');
        hasMorePages = false;
        break;
      }

      // Update timestamp for next iteration
      currentTimestamp = highestTimestamp;
      // eslint-disable-next-line no-console
      console.log(`  Highest timestamp in batch: ${highestTimestamp}`);
    } catch (error) {
      // eslint-disable-next-line no-console
      console.error(`  Error: ${error.message}`);
      throw error;
    }
  }

  // eslint-disable-next-line no-console
  console.log(`Step 1 complete: Collected ${totalEntities} total entities`);
  // eslint-disable-next-line no-console
  console.log('');

  return allEntities;
}

/**
 * Step 2: Filter entities by language and write output files into selected directory
 */
function filterAndWriteEntities(entities, outputDirectory) {
  const collectionTimestamp = new Date().toISOString();
  const totalEntities = Object.keys(entities).length;

  // eslint-disable-next-line no-console
  console.log('Step 2: Filtering entities by language...');

  // Filter entities for each language
  LANGUAGES.forEach((lang) => {
    // eslint-disable-next-line no-console
    console.log(`  Processing language: ${lang}`);

    const matchingEntities = [];

    // Check each entity and store full entity data
    Object.values(entities).forEach((entity) => {
      if (matchesLanguageCriteria(entity, lang)) {
        matchingEntities.push(entity);
      }
    });

    // Prepare output data with full entities
    const output = {
      entities: matchingEntities,
      metadata: {
        collection_timestamp: collectionTimestamp,
        total_matching: matchingEntities.length,
        total_entities: totalEntities,
      },
    };

    // Write file atomically
    const fileName = `www_helsinki_fi_matching_entities_${lang}.json`;
    const filePath = join(outputDirectory, fileName);

    try {
      writeFileAtomically(filePath, output);
      // eslint-disable-next-line no-console
      console.log(
        `  Language ${lang}: ${matchingEntities.length} matching entities`,
      );
    } catch (error) {
      // eslint-disable-next-line no-console
      console.error(
        `  Error writing file for language ${lang}: ${error.message}`,
      );
      throw error;
    }
  });

  // eslint-disable-next-line no-console
  console.log('Step 2 complete: All language files written');
  // eslint-disable-next-line no-console
  console.log('');
}

/**
 * Main function
 */
async function main() {
  try {
    // Prompt for directory and validate
    const selectedDirectory = await promptOutputDirectory(DEFAULT_OUTPUT_DIR);
    const outputDirectory = getOutputDirectory(selectedDirectory);

    // Step 1: Collect entities
    const entities = await collectEntities();

    // Step 2: Filter and write
    filterAndWriteEntities(entities, outputDirectory);

    // eslint-disable-next-line no-console
    console.log('All steps completed successfully!');
    // eslint-disable-next-line no-console
    console.log(
      `Output files written to: ${outputDirectory}/www_helsinki_fi_matching_entities_{fi,sv,en}.json`,
    );
  } catch (error) {
    // eslint-disable-next-line no-console
    console.error(`Fatal error: ${error.message}`);
    process.exit(1);
  }
}

// Run the script
main();
