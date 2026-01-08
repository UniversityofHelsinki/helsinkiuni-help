import React, { useState, useEffect } from 'react';
import PropTypes from 'prop-types';
import styled from 'styled-components';
import { search as strings } from '../i18n';
import { trackSiteSearch } from './utils/analytics';
import triggerAnalyticsReplayIfCached from './utils/replayAnalytics';
import { ROLE_OPTIONS } from './utils/roles';
import SearchField from './components/SearchField';
import SearchNotification from './components/SearchNotification';
import SearchResults from './components/SearchResults';

const SearchContainer = styled.div`
  margin-bottom: var(--ds-spacing-small);
  display: flex;
  flex-direction: column;
`;

const SearchResultsWrapper = styled.div`
  align-items: center;
  display: flex;
  flex-direction: column;
  width: 100%;
`;

const INITIAL_SIZE = 4;
const PAGE_SIZE = 10;

/**
 * Search component that provides search functionality.
 *
 * @param {string} indexName - The search index to query (defaults to '_all')
 */
function Search({ language = 'fi' }) {
  const [query, setQuery] = useState('');
  const [results, setResults] = useState([]);
  const [offset, setOffset] = useState(0);
  const [totalCount, setTotalCount] = useState(0);
  const [loading, setLoading] = useState(false);
  const [hasSearched, setHasSearched] = useState(false); // Whether the user has performed a search
  const [error, setError] = useState(null);
  const [summary, setSummary] = useState('');
  const [references, setReferences] = useState([]);
  const [summaryLoading, setSummaryLoading] = useState(false);
  const [hasInformation, setHasInformation] = useState(false);
  const [role, setRole] = useState('');
  const [filterOptions, setFilterOptions] = useState({}); // Filter options from backend
  const [selectedFilters, setSelectedFilters] = useState({}); // Active filters
  const [initialQuery, setInitialQuery] = useState('');
  const [ariaMessage, setAriaMessage] = useState('');
  const [pendingFilters, setPendingFilters] = useState({});
  // Language mismatch detection state
  // When the backend detects that the query language differs from the page language,
  // these states are used to display a notification instead of the AI summary.
  // See handleAiAnswer() and the language mismatch notification rendering below.
  const [languageMismatch, setLanguageMismatch] = useState(false);
  const [detectedLanguage, setDetectedLanguage] = useState(null);
  const [languageMismatchDismissed, setLanguageMismatchDismissed] =
    useState(false);

  /**
   * On mount: Read query, role, and filters from URL parameters.
   * Sets initial state and triggers search if query is present.
   */
  useEffect(() => {
    const urlParams = new URLSearchParams(window.location.search);
    const queryParam = urlParams.get('query') || urlParams.get('q');
    const roleParam = urlParams.get('role');

    // Set role from URL if present and valid
    if (roleParam && ROLE_OPTIONS.includes(roleParam)) {
      setRole(roleParam);
    }

    // Read filters from URL
    const filtersFromUrl = {};
    urlParams.forEach((value, key) => {
      if (key.startsWith('filter[')) {
        const filterName = key.match(/^filter\[(.+)\]$/)?.[1];
        if (filterName) {
          // Always store as array for consistency
          if (filtersFromUrl[filterName]) {
            filtersFromUrl[filterName].push(value);
          } else {
            filtersFromUrl[filterName] = [value];
          }
        }
      }
    });
    setSelectedFilters(filtersFromUrl);

    // Set query and trigger search if present
    if (queryParam && queryParam.trim()) {
      setInitialQuery(queryParam.trim());
      setQuery(queryParam.trim());
      setHasSearched(true);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []); // Empty dependency array ensures this runs only once on mount

  /**
   * Helper: Build filter query parameters for API requests.
   * Converts filters object to URL query string.
   *
   * @param {Object} filters - The filters object
   */
  const buildFilterParams = (filters) =>
    Object.entries(filters)
      .flatMap(([key, value]) =>
        Array.isArray(value)
          ? value
              .filter(Boolean)
              .map(
                (v) =>
                  `filter[${encodeURIComponent(key)}]=${encodeURIComponent(v)}`,
              )
          : value
          ? [`filter[${encodeURIComponent(key)}]=${encodeURIComponent(value)}`]
          : [],
      )
      .join('&');

  /**
   * Performs the search query against the backend API.
   *
   * @param {string} query - The search term to query
   * @param {number} offset - The offset for pagination
   * @param {number} limit - The maximum number of results to return
   * @param {string} role - The user's role/profile (optional)
   * @param {object} filters - The active filters to apply (optional)
   * @returns {object} - The search results, total count, and available filters
   */
  const fetchResults = async (
    query,
    offset,
    limit,
    role = '',
    filters = {},
  ) => {
    const apiBaseUrl = window.drupalSettings?.search?.base_url || '';
    let url = `${apiBaseUrl}/api/search/${language}?query=${encodeURIComponent(
      query,
    )}&offset=${offset}&limit=${limit}`;
    if (role) url += `&role=${encodeURIComponent(role)}`;
    const filterParams = buildFilterParams(filters);
    if (filterParams) url += `&${filterParams}`;

    const response = await fetch(url, {
      method: 'GET',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
    });

    if (!response.ok)
      throw new Error(`Search request failed with status ${response.status}`);
    const data = await response.json();

    // When the response is served from CDN cache and includes an analytics hash,
    // trigger a non-blocking replay so cached responses are still reflected in
    // search analytics.
    triggerAnalyticsReplayIfCached(response, data.hash);

    return {
      results: data.results || [],
      totalCount: data.total ?? (data.results || []).length,
      filters: data.filters || {},
    };
  };

  /**
   * Fetches AI-generated answer from the search-service backend.
   *
   * The backend performs automatic language detection on the query using the
   * franc library. If the detected language differs from the provided
   * language parameter, the backend returns a language mismatch response
   * instead of generating an answer.
   *
   * @param {string} query - The search query to get an answer for
   * @param {string} role - The user's role/profile (optional)
   * @returns {Promise<Object>} Response object containing:
   *   - answer: The AI-generated answer text (empty if language mismatch)
   *   - references: Array of source references
   *   - hasInformation: Whether sufficient information was found
   *   - languageMismatch: Whether a language mismatch was detected
   *   - detectedLanguage: The detected language code (fi, sv, en) or null
   */
  const fetchAnswers = async (query, role = '') => {
    const apiBaseUrl = window.drupalSettings?.search?.base_url || '';

    let url = `${apiBaseUrl}/api/answer/${language}?query=${encodeURIComponent(
      query,
    )}`;
    if (role) {
      url += `&role=${encodeURIComponent(role)}`;
    }

    const response = await fetch(url, {
      method: 'GET',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
    });

    if (!response.ok) {
      throw new Error(`Answers request failed with status ${response.status}`);
    }

    const data = await response.json();

    // When the AI answer response is served from CDN cache and includes an
    // analytics hash, trigger a replay so that the corresponding analytics event
    // is replicated with a new timestamp. This keeps answer analytics accurate
    // while remaining fully non-blocking for the user.
    triggerAnalyticsReplayIfCached(response, data.hash);

    return {
      answer: data.answer || '',
      references: (() => {
        const raw = data.references || {};
        // Transform map { "1": {title,url}, ... } to ordered array [{title,url}, ...]
        return Object.entries(raw)
          .sort((a, b) => Number(a[0]) - Number(b[0]))
          .map(([, ref]) => ({ title: ref.title, url: ref.url }));
      })(),
      hasInformation: data.hasInformation ?? false,
      languageMismatch: data.languageMismatch ?? false,
      detectedLanguage: data.detectedLanguage || null,
    };
  };

  /**
   * Builds the correct locale URL by replacing the language prefix in the pathname.
   *
   * This function is used when a language mismatch is detected. It constructs
   * a URL to the same page but with the detected language code, preserving
   * the search query and role parameters.
   *
   * Drupal URLs follow the pattern: /{language}/path/to/page
   * This function replaces the first path segment (language code) with the
   * target language while preserving the rest of the path and query parameters.
   *
   * @param {string} targetLanguage - The target language code (fi, sv, en)
   * @param {string} query - The search query to preserve in the URL
   * @param {string} role - The user's role to preserve in the URL (optional)
   * @returns {string} The complete URL with the correct language prefix
   */
  const buildCorrectLocaleUrl = (targetLanguage, query, role = '') => {
    const currentUrl = new URL(window.location.href);
    const pathname = currentUrl.pathname;

    // Replace the language prefix in the pathname (first path segment)
    // Pattern: /{language}/... -> /{targetLanguage}/...
    const pathSegments = pathname.split('/').filter((segment) => segment);
    if (pathSegments.length > 0) {
      // Replace first segment (language code) with target language
      pathSegments[0] = targetLanguage;
      currentUrl.pathname = '/' + pathSegments.join('/');
    } else {
      // If no path segments, just set the language as first segment
      currentUrl.pathname = `/${targetLanguage}`;
    }

    // Set query and role parameters
    currentUrl.searchParams.set('query', query);
    if (role) {
      currentUrl.searchParams.set('role', role);
    } else {
      currentUrl.searchParams.delete('role');
    }

    return currentUrl.toString();
  };

  /**
   * Handles dismissing the language mismatch notification.
   *
   * Updates component state to hide the notification for the current session.
   * The dismissal is not persisted across page reloads, so the notification
   * will be shown again after a page refresh. When dismissed, the AI summary
   * will be displayed normally even if a language mismatch is detected.
   */
  const handleDismissLanguageMismatch = () => {
    setLanguageMismatchDismissed(true);
    setLanguageMismatch(false);
  };

  /**
   * Handles fetching and processing AI-generated answers.
   *
   * This function calls the search-service backend which performs automatic
   * language detection on the query. If the backend detects a language mismatch
   * (query language differs from page language), it returns a special response
   * that triggers the display of a language mismatch notification instead of
   * the AI summary.
   *
   * Language detection is performed server-side using the franc library.
   * The detection only triggers a mismatch if:
   * - Detection is confident (query is long enough, language is supported)
   * - Detected language is one of: Finnish (fi), Swedish (sv), English (en)
   * - Detected language differs from the page language
   *
   * If the user has dismissed the language mismatch warning during the current
   * session, the AI summary will be displayed normally even if a mismatch is detected.
   * The dismissal is session-only and will reset after a page reload.
   *
   * @param {string} searchQuery - The search query to get an answer for
   */
  const handleAiAnswer = async (searchQuery) => {
    setSummaryLoading(true);

    // Reset answer, references, hasInformation flag, and mismatch state
    setSummary('');
    setReferences([]);
    setHasInformation(false);
    setLanguageMismatch(false);
    setDetectedLanguage(null);

    const {
      answer,
      references,
      hasInformation,
      languageMismatch: mismatch,
      detectedLanguage: detected,
    } = await fetchAnswers(searchQuery, role);

    setSummaryLoading(false);

    // Handle language mismatch: display notification instead of AI summary
    // Only show notification if mismatch is detected AND user hasn't dismissed it
    if (mismatch && detected && !languageMismatchDismissed) {
      setLanguageMismatch(true);
      setDetectedLanguage(detected);
      // Don't set summary, references, or hasInformation when mismatch is detected
      return;
    }

    // Normal flow: set answer data
    // This includes cases where mismatch was detected but user dismissed the warning
    setSummary(answer);
    setReferences(references);
    setHasInformation(hasInformation);
  };

  /**
   * Handle setting states and triggering search.
   * Search action is initiated from SearchField component.
   *
   * @param {string} searchQuery - The search term to query
   */
  const handleTextSearch = async (searchQuery) => {
    const trimmedQuery = searchQuery.trim();
    if (!trimmedQuery) {
      // If the search query is empty, reset the results and related state
      setResults([]);
      setTotalCount(0);
      setOffset(0);
      setHasSearched(false);
      return;
    }

    // Set loading state and clear previous error
    setLoading(true);
    setError(null);
    // Update query and reset offset for new search
    setQuery(trimmedQuery);
    setOffset(0);
    // Don't reset after initial search to show results components.
    setHasSearched(true);

    try {
      // Fetch the first page of results for the trimmed query
      const {
        results: newResults,
        totalCount,
        filters,
      } = await fetchResults(
        trimmedQuery,
        0,
        INITIAL_SIZE,
        role,
        selectedFilters,
      );

      setFilterOptions(filters || {});
      setResults(newResults);
      setTotalCount(totalCount);

      // Set offset based on number of results fetched
      setOffset(newResults.length);

      // Announce results to screen readers
      setAriaMessage(
        totalCount === 0
          ? strings.noResults || 'No results found.'
          : `${totalCount} ${strings.resultsFound || 'results found.'}`,
      );

      // Analytics: track site search.
      trackSiteSearch(trimmedQuery, `uniHelp${role ? `_${role}` : ''}`, totalCount);
    } catch (err) {
      setError(strings.searchError);
      setAriaMessage(strings.searchError || 'Search failed.');
    } finally {
      // Reset loading state
      setLoading(false);
    }
  };

  /**
   * Handle search action from SearchField component.
   *
   * @param {string} searchQuery
   */
  const handleSearch = async (searchQuery) => {
    // Update URL with search query and role.
    const url = new URL(window.location);
    if (searchQuery && searchQuery.trim()) {
      url.searchParams.set('query', searchQuery.trim());
    } else {
      url.searchParams.delete('query');
    }
    if (role) {
      url.searchParams.set('role', role);
    } else {
      url.searchParams.delete('role');
    }
    window.history.pushState({}, '', url);

    const ai_summary_enabled = window.drupalSettings?.search?.ai_summary_enabled;

    // Only fetch AI answer if query is not empty
    if (searchQuery && searchQuery.trim()) {
      // Only fetch AI answer if the feature is enabled
      if (ai_summary_enabled) {
        handleAiAnswer(searchQuery);
      }
    } else {
      // Reset AI answer state when clearing
      setSummary('');
      setReferences([]);
      setHasInformation(false);
      setSummaryLoading(false);
    }
    handleTextSearch(searchQuery);
  };

  /**
   * Handles loading more search results.
   * Fetches the next page of results from the backend and appends them to the current results.
   */
  const handleLoadMore = async () => {
    setLoading(true);
    try {
      const { results: newResults } = await fetchResults(
        query,
        offset,
        PAGE_SIZE,
        role,
        selectedFilters,
      );
      setResults((prev) => [...prev, ...newResults]);

      // Calculate new visible count and how many were loaded
      const loadedCount = newResults.length;
      const newVisibleCount = offset + loadedCount;

      // Update offset for next page (increment by number of new results)
      setOffset((prev) => prev + newResults.length);

      // Announce to screen readers
      setAriaMessage(
        loadedCount === 0
          ? strings.noMoreResults || 'No more results.'
          : `${loadedCount} ${
              strings.resultsLoaded || 'more results loaded.'
            } ${newVisibleCount} ${strings.nowVisible || 'now visible.'}`,
      );
    } catch (err) {
      setError(strings.searchError);
      setAriaMessage(strings.searchError || 'Search failed.');
    } finally {
      // Reset loading state
      setLoading(false);
    }
  };

  /**
   * Handles role selection change from RoleSelector component.
   * Memoized to prevent unnecessary re-renders of RoleSelector.
   * Updates URL parameter when role changes.
   *
   * @param {string} selectedRole - The selected role value
   */
  const handleRoleChange = (selectedRole) => {
    setRole(selectedRole);

    // Update URL with role parameter
    const url = new URL(window.location);
    if (selectedRole) {
      url.searchParams.set('role', selectedRole);
    } else {
      url.searchParams.delete('role');
    }
    window.history.replaceState({}, '', url);
  };

  // Update URL when filters change
  useEffect(() => {
    const url = new URL(window.location);

    Object.entries(selectedFilters).forEach(([name, value]) => {
      // Remove if value is falsy, empty string, empty array, or undefined
      if (
        value === undefined ||
        value === '' ||
        (Array.isArray(value) && value.length === 0)
      ) {
        url.searchParams.delete(`filter[${name}]`);
      } else if (Array.isArray(value)) {
        // Remove all previous for this filter
        url.searchParams.delete(`filter[${name}]`);
        // Add each value as its own param
        value.forEach((v) => {
          url.searchParams.append(`filter[${name}]`, v);
        });
      } else {
        url.searchParams.set(`filter[${name}]`, value);
      }
    });

    window.history.replaceState({}, '', url);
  }, [selectedFilters]);

  // On mount: Read filters from URL
  useEffect(() => {
    const urlParams = new URLSearchParams(window.location.search);
    const queryParam = urlParams.get('query') || urlParams.get('q');
    const roleParam = urlParams.get('role');

    if (roleParam && ROLE_OPTIONS.includes(roleParam)) {
      setRole(roleParam);
    }

    // Read filters from URL
    const filtersFromUrl = {};
    urlParams.forEach((value, key) => {
      if (key.startsWith('filter[')) {
        const filterName = key.match(/^filter\[(.+)\]$/)?.[1];
        if (filterName) {
          // Always store as array for consistency
          if (filtersFromUrl[filterName]) {
            filtersFromUrl[filterName].push(value);
          } else {
            filtersFromUrl[filterName] = [value];
          }
        }
      }
    });
    setSelectedFilters(filtersFromUrl);

    // Set query and trigger search if present
    if (queryParam && queryParam.trim()) {
      setInitialQuery(queryParam.trim());
      setQuery(queryParam.trim());
      setHasSearched(true);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Only fetch summary when initialQuery changes (not on filter or role change)
  useEffect(() => {
    if (initialQuery) {
      handleAiAnswer(initialQuery);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [initialQuery]);

  // Fetch results when initialQuery or filters change
  useEffect(() => {
    if (initialQuery) {
      handleTextSearch(initialQuery);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [initialQuery, selectedFilters, role]);

  /**
   * Gets the translatable display name for a language code.
   *
   * Returns the localized language name using Drupal's translation system.
   * Used in the language mismatch notification to display the detected
   * language name in the user's current interface language.
   *
   * @param {string} langCode - The language code (fi, sv, en)
   * @returns {string} The translatable display name for the language
   */
  const getLanguageName = (langCode) => {
    const languageNames = {
      fi: strings.languageFinnish,
      sv: strings.languageSwedish,
      en: strings.languageEnglish,
    };
    return languageNames[langCode] || langCode;
  };

  const hasMore = results.length < totalCount;


  const ai_summary_enabled = window.drupalSettings?.search?.ai_summary_enabled;
  const search_filters_enabled = window.drupalSettings?.search?.search_filters_enabled;

  // Handle filter change
  const handleFilterChange = async (filters) => {
    setSelectedFilters(filters);
    setLoading(true);
    setError(null);

    try {
      if (!query) {
        setFilterOptions({});
        setResults([]);
        setTotalCount(0);
        setOffset(0);
      } else {
        // If there is a query, fetch results and filters for that query
        const {
          results,
          totalCount,
          filters: newFilterOptions,
        } = await fetchResults(query, 0, INITIAL_SIZE, role, filters);
        setFilterOptions(newFilterOptions || {});
        setResults(results || []);
        setTotalCount(totalCount);
        setOffset((results || []).length);
      }
    } catch (err) {
      setError(strings.searchError);
    } finally {
      setLoading(false);
    }
  };

  // Only show filters with options
  const visibleFilterOptions = Object.fromEntries(
    Object.entries(filterOptions).filter(
      ([_, opts]) => Array.isArray(opts) && opts.length > 0,
    ),
  );

  // Helper to get count of active filters
  const getActiveFilterCount = () =>
    Object.values(selectedFilters).reduce(
      (sum, val) =>
        Array.isArray(val)
          ? sum + val.filter(Boolean).length
          : val
          ? sum + 1
          : sum,
      0,
    );

  return (
    <SearchContainer>
      <div
        className="visually-hidden"
        aria-live="polite"
        style={{ position: 'absolute', left: '-9999px' }}
      >
        {ariaMessage}
      </div>

      <SearchField onSearch={handleSearch} initialValue={query} />

      {error && <SearchNotification message={error} type="error" />}
      {hasSearched && (
        <SearchResultsWrapper>
          {/* Language mismatch notification
              When the backend detects that the query language differs from the
              page language, display a notification with a link to search in the
              correct language instead of showing the AI summary.
              The notification is only shown when both languageMismatch is true
              and detectedLanguage is available. The notification can be dismissed
              for the current session, but will be shown again after a page reload. */}
          {languageMismatch && detectedLanguage && !languageMismatchDismissed && (
            <SearchNotification
              message={
                <span
                  // Mark this message as being in the detected language so
                  // screen readers use the correct pronunciation rules.
                  lang={detectedLanguage}
                  dangerouslySetInnerHTML={{
                    __html: strings.languageMismatchMessage(
                      language,
                      detectedLanguage,
                      buildCorrectLocaleUrl(detectedLanguage, query, role),
                    ),
                  }}
                />
              }
              type="attention"
              dismissible={true}
              onDismiss={handleDismissLanguageMismatch}
            />
          )}

          <SearchResults
            results={results}
            totalCount={totalCount}
            currentCount={results.length}
            loading={loading}
            summary={summary}
            references={references}
            summaryLoading={summaryLoading}
            hasInformation={hasInformation}
            query={query}
            hideSummary={(languageMismatch && !languageMismatchDismissed) || !ai_summary_enabled}
            hideFilters={!search_filters_enabled}
            visibleFilterOptions={visibleFilterOptions}
            selectedFilters={selectedFilters}
            handleFilterChange={handleFilterChange}
            getActiveFilterCount={getActiveFilterCount}
            pendingFilters={pendingFilters}
            setPendingFilters={setPendingFilters}
            ariaMessage={ariaMessage}
            setAriaMessage={setAriaMessage}
            role={role}
            handleRoleChange={handleRoleChange}
          />

          {hasMore && !loading && (
            <ds-button
              ds-value={`${strings.loadMore} (+${Math.min(
                PAGE_SIZE,
                totalCount - results.length,
              )})`}
              ds-variant="secondary"
              ds-colour="black"
              ds-icon="arrow-downward"
              ds-icon-position="end"
              onClick={handleLoadMore}
            ></ds-button>
          )}
        </SearchResultsWrapper>
      )}
    </SearchContainer>
  );
}

Search.propTypes = {
  indexName: PropTypes.string,
};

export default Search;
