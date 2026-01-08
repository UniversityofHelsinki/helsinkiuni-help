export const search = {
  inputLabel: Drupal.t(
    'Ask a question or enter a search term',
    {},
    { context: 'search' },
  ),
  clearAriaLabel: Drupal.t('Clear search input', {}, { context: 'search' }),
  searchButton: Drupal.t('Search', {}, { context: 'search' }),
  noResults: Drupal.t(
    'No search results. Clear your search and try again.',
    {},
    { context: 'search' },
  ),
  cardAccordionHeader: Drupal.t('Preview content', {}, { context: 'search' }),
  lastEdited: Drupal.t('Last edited', {}, { context: 'search' }),
  resultsTitle: Drupal.t('Search results', {}, { context: 'search' }),
  totalResults: (totalCount) =>
    Drupal.t(
      '@total results.',
      {
        '@total': totalCount,
      },
      { context: 'search' },
    ),
  showingResults: (currentCount) =>
    Drupal.t(
      'Showing @shown',
      {
        '@shown': currentCount,
      },
      { context: 'search' },
    ),
  loadMore: Drupal.t('Show more search results', {}, { context: 'search' }),
  searchError: Drupal.t(
    'Something went wrong. Please refresh the page or try searching again in a moment.',
    {},
    { context: 'search' },
  ),
  noAnswerFound: Drupal.t(
    'No relevant information was found for this query.',
    {},
    { context: 'search' },
  ),
  summaryHeader: Drupal.t('Result summary', {}, { context: 'search' }),
  summaryHeaderHide: Drupal.t('Hide summary', {}, { context: 'search' }),
  summaryHeaderShow: Drupal.t('Show summary', {}, { context: 'search' }),
  summaryDisclaimer: Drupal.t(
    'Please note that this is an AI-generated summary and it may occasionally contain errors. It is always a good idea to verify important information from the original sources.',
    {},
    { context: 'search' },
  ),
  summaryAttention: Drupal.t('Attention:', {}, { context: 'search' }),
  summarySources: Drupal.t('Sources', {}, { context: 'search' }),
  summaryNoInformation: Drupal.t(
    "An AI summary isn't available for this query.",
    {},
    { context: 'search' },
  ),
  roleLabel: Drupal.t('Role:', {}, { context: 'search' }),
  roleApplicant: Drupal.t('Applicant', {}, { context: 'search' }),
  roleStudent: Drupal.t('Student', {}, { context: 'search' }),
  roleTeacher: Drupal.t('Teacher', {}, { context: 'search' }),
  roleResearcher: Drupal.t('Researcher', {}, { context: 'search' }),
  roleEmployee: Drupal.t('Employee', {}, { context: 'search' }),
  roleOther: Drupal.t('Other', {}, { context: 'search' }),
  roleClearSelection: Drupal.t(
    'Clear role selection',
    {},
    { context: 'search' },
  ),
  ariaLiveRegionLabel: Drupal.t(
    'Search results update',
    {},
    { context: 'search' },
  ),
  resultsFound: Drupal.t('results found.', {}, { context: 'search' }),
  filterValueRemoved: (value, filterName) =>
    Drupal.t(
      '@value removed from @filter filter',
      {
        '@value': value,
        '@filter': filterName,
      },
      { context: 'search' },
    ),
  filterValueSelected: (value, filterName) =>
    Drupal.t(
      '@value selected in @filter filter',
      {
        '@value': value,
        '@filter': filterName,
      },
      { context: 'search' },
    ),
  filterValueDeselected: (value, filterName) =>
    Drupal.t(
      '@value deselected in @filter filter',
      {
        '@value': value,
        '@filter': filterName,
      },
      { context: 'search' },
    ),
  filterPlaceholder: Drupal.t('Select option', {}, { context: 'search' }),
  filterNames: {
    site: Drupal.t('Site', {}, { context: 'search' }),
    degree_programme: Drupal.t('Degree programme', {}, { context: 'search' }),
    faculty: Drupal.t('Faculty', {}, { context: 'search' }),
  },
  filtersHeader: Drupal.t('Filters', {}, { context: 'search' }),
  noMoreResults: Drupal.t('No more results.', {}, { context: 'search' }),
  resultsLoaded: Drupal.t('more results loaded.', {}, { context: 'search' }),
  nowVisible: Drupal.t('now visible.', {}, { context: 'search' }),
  applyFilters: Drupal.t('Apply Filters', {}, { context: 'search' }),
  applyFiltersNotActive: Drupal.t(
    'No filters selected',
    {},
    { context: 'search' },
  ),
  clearActiveFilters: Drupal.t(
    'Clear active filters',
    {},
    { context: 'search' },
  ),
  clearAllFilters: Drupal.t('Clear all filters', {}, { context: 'search' }),
  clearFilter: Drupal.t('Clear filters', {}, { context: 'search' }),
  filterGroupCleared: (filterName) =>
    Drupal.t(
      'Cleared @filter filter',
      {
        '@filter': filterName,
      },
      { context: 'search' },
    ),
  selectedFiltersHeader: Drupal.t(
    'Selected Filters',
    {},
    { context: 'search' },
  ),
  /**
   * Language mismatch notification message.
   *
   * Drupal.t() can only translate to the current page locale, so we provide a
   * small manual mapping for the six combinations of page language and
   * detected query language. Each message is fully written in the detected
   * language and contains an inline link placeholder.
   *
   * @param {string} pageLanguage - Current page language (fi, sv, en)
   * @param {string} detectedLanguage - Detected query language (fi, sv, en)
   * @param {string} url - URL to repeat the search in the detected language
   * @return {string} Localized HTML string with an <a> element
   */
  languageMismatchMessage: (pageLanguage, detectedLanguage, url) => {
    const templates = {
      fi: {
        en: (targetUrl) =>
          `The search is limited to Finnish content. <a href="${targetUrl}">Try the same search in English.</a>`,
        sv: (targetUrl) =>
          `Sökningen är begränsad till finskspråkigt innehåll. <a href="${targetUrl}">Gör samma sökning på svenska.</a>`,
      },
      en: {
        fi: (targetUrl) =>
          `Haku on rajattu englanninkieliseen sisältöön. <a href="${targetUrl}">Tee sama haku suomenkielisestä sisällöstä.</a>`,
        sv: (targetUrl) =>
          `Sökningen är begränsad till engelskspråkigt innehåll. <a href="${targetUrl}">Gör samma sökning på svenska.</a>`,
      },
      sv: {
        fi: (targetUrl) =>
          `Haku on rajattu ruotsinkieliseen sisältöön. <a href="${targetUrl}">Tee sama haku suomenkielisestä sisällöstä.</a>`,
        en: (targetUrl) =>
          `The search is limited to Swedish content. <a href="${targetUrl}">Try the same search in English.</a>`,
      },
    };

    const template =
      templates[pageLanguage] && templates[pageLanguage][detectedLanguage];

    if (!template) {
      return `The search is limited to this page's content language. <a href="${url}">Try the same search in another language.</a>`;
    }

    return template(url);
  },
  languageFinnish: Drupal.t('Finnish', {}, { context: 'search' }),
  languageSwedish: Drupal.t('Swedish', {}, { context: 'search' }),
  languageEnglish: Drupal.t('English', {}, { context: 'search' }),
  closeNotification: Drupal.t('Close notification', {}, { context: 'search' }),
  searchInputPlaceholder: Drupal.t(
    'What would you like to know?',
    {},
    { context: 'search' },
  ),
  filtersSelected: (count) =>
    count === 1
      ? Drupal.t('1 filter selected', {}, { context: 'search' })
      : Drupal.t(
          '@count filters selected',
          { '@count': count },
          { context: 'search' },
        ),
  rolePlaceholder: Drupal.t('All', {}, { context: 'search' }),
  filtersInfo: Drupal.t(
    'Select filters to use the function.',
    {},
    { context: 'search' },
  ),
  filtersChanged: Drupal.t('Filters changed.', {}, { context: 'search' }),
  filtersAccordionOpened: Drupal.t(
    'Filter accordion expanded.',
    {},
    { context: 'search' },
  ),
  filtersAccordionClosed: Drupal.t(
    'Filter accordion collapsed.',
    {},
    { context: 'search' },
  ),
  summaryInfoHeader: Drupal.t(
    'This is an AI-generated summary, which may contain errors.',
    {},
    { context: 'search' },
  ),
  summaryInfoBody: Drupal.t(
    'The information has been retrieved from the University of Helsinki main website (helsinki.fi), Flamma, and Study Services.',
    {},
    { context: 'search' },
  ),
  buttonClose: Drupal.t('Close', {}, { context: 'search' }),
  summaryDisclaimerLink: Drupal.t('Read more', {}, { context: 'search' }),
};

export const form = {
  fieldRequired: Drupal.t('This field is required', {}, { context: 'form' }),
  fieldFill: Drupal.t('Fill in this field.', {}, { context: 'form' }),
  validEmail: Drupal.t(
    'Please enter a valid email address.',
    {},
    { context: 'form' },
  ),
  validPhone: Drupal.t(
    'Please enter a valid phone number.',
    {},
    { context: 'form' },
  ),
  fieldTooShort: Drupal.t('This field is too short.', {}, { context: 'form' }),
  fieldTooLong: Drupal.t('This field is too long.', {}, { context: 'form' }),
  fieldMatchFormat: Drupal.t(
    'Please match the requested format.',
    {},
    { context: 'form' },
  ),
  fieldFallback: Drupal.t('Please check this field.', {}, { context: 'form' }),
};

const strings = {
  search,
  form,
};

export default strings;
