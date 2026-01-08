import React, { useState } from 'react';
import PropTypes from 'prop-types';
import styled from 'styled-components';
import SearchFiltersAccordion from './SearchFilterAccordion';
import FilterBadges from './FilterBadges';

import { search as strings } from '../../i18n';
import getSourceLabel from '../utils/normalizeSource';
import { clearFilters, focusFirstElement } from '../utils/filterUtils';
import ResultCard from './ResultCard';

import ResultSummary from './ResultSummary';

const ResultsContainer = styled.div`
  margin-bottom: var(--ds-spacing-small);
  width: 100%;
`;

const ResultsHeader = styled.div`
  align-items: center;
  display: flex;
  margin-bottom: var(--ds-spacing-small);
`;

const ResultsHeading = styled.h2`
  font-size: var(--ds-fontSize-20);
  margin: 0 var(--ds-spacing-2xSmall);
  display: flex;
  align-items: center;
  gap: var(--ds-spacing-small);
`;

const ResultsCount = styled.span`
  font-size: var(--ds-fontSize-14);
  color: var(--ds-textColor-subtle);
  margin: var(--ds-spacing-medium) 0;
  display: flex;
`;

const ResultsList = styled.ul`
  list-style: none;
  padding: 0;
`;

const NoResultsMessage = styled.p`
  margin: 0;
`;

const FilterBadgesContainer = styled.div`
  margin: var(--ds-spacing-medium) 0;
`;

/**
 * SearchResults component that renders a list of search result cards.
 *
 * @param {Object[]} results - Array of search result objects to display
 * @param {number} totalCount - Total number of results found
 * @param {number} currentCount - Number of results currently displayed
 * @param {boolean} loading - Whether the results are currently loading
 * @param {string} summary - The summary text to display
 * @param {Array<{title: string, url: string}>} references - The reference sources for the summary
 * @param {boolean} summaryLoading - Whether the summary is currently loading
 * @param {boolean} hasInformation - Whether the AI found sufficient information to answer
 * @param {string} query - The current search query
 * @param {boolean} hideSummary - Whether to hide the summary section (e.g., when language mismatch is detected)
 * @param {Object} visibleFilterOptions - The currently visible filter options
 * @param {Object} selectedFilters - The currently selected filters
 * @param {Function} handleFilterChange - Handler for when filters change
 * @param {Function} getActiveFilterCount - Function to get the count of active filters
 * @param {Object} pendingFilters - The filters that are pending application
 * @param {Function} setPendingFilters - Setter for pending filters
 * @param {string} ariaMessage - ARIA message for accessibility
 * @param {Function} setAriaMessage - Setter for ARIA message
 * @param {string} role - The current user role
 * @param {Function} handleRoleChange - Handler for when the user role changes
 * @returns {JSX.Element} The rendered SearchResults component
 */
function SearchResults({
  results,
  totalCount,
  currentCount,
  loading,
  summary,
  references,
  summaryLoading,
  hasInformation,
  query,
  hideSummary = false,
  hideFilters = false,
  visibleFilterOptions,
  selectedFilters,
  handleFilterChange,
  getActiveFilterCount,
  pendingFilters,
  setPendingFilters,
  ariaMessage,
  setAriaMessage,
  role,
  handleRoleChange,
}) {
  const [filtersAccordionOpen, setFiltersAccordionOpen] = useState(false);

  // Focus management after applying filters
  const handleAfterApplyFilters = () => {
    setTimeout(() => {
      focusFirstElement([
        '#result-list ds-card',
        '#filter-badges ds-chip',
        '#search-app ds-text-input'
      ]);
    }, 0);
  };

  return (
    <ResultsContainer>
      <ResultsHeader>
        <ResultsHeading>
          {strings.resultsTitle}{' '}
          {loading ? (
            <ds-spinner ds-colour="black" ds-size="small"></ds-spinner>
          ) : (
            `(${totalCount})`
          )}
        </ResultsHeading>
      </ResultsHeader>

      {!hideSummary && (
        <ResultSummary
          id="result-summary"
          summary={summary}
          references={references}
          loading={summaryLoading}
          hideable={true}
          hasInformation={hasInformation}
        />
      )}

      {!summaryLoading && !hideFilters && (
        <SearchFiltersAccordion
          visibleFilterOptions={visibleFilterOptions}
          selectedFilters={selectedFilters}
          handleFilterChange={handleFilterChange}
          strings={strings}
          getActiveFilterCount={getActiveFilterCount}
          pendingFilters={pendingFilters}
          setPendingFilters={setPendingFilters}
          ariaMessage={ariaMessage}
          setAriaMessage={setAriaMessage}
          role={role}
          handleRoleChange={handleRoleChange}
          filtersAccordionOpen={filtersAccordionOpen}
          setFiltersAccordionOpen={setFiltersAccordionOpen}
          onAfterApplyFilters={handleAfterApplyFilters}
        />
      )}

      {(Object.values(selectedFilters).some(
        (v) =>
          (Array.isArray(v) && v.length > 0) ||
          (typeof v === 'string' && v !== ''),
      ) ||
        role) && (
        <FilterBadgesContainer
          id='filter-badges'
          className={
            filtersAccordionOpen
              ? 'selected-filters-container-open'
              : 'selected-filters-container-collapsed'
          }
        >
          <h3 className="ds-heading-2xs" style={{ marginBottom: 0 }}>
            {strings.selectedFiltersHeader}
          </h3>
          <FilterBadges
            selectedFilters={selectedFilters}
            handleFilterChange={handleFilterChange}
            role={role}
            handleRoleChange={handleRoleChange}
          />
          <div style={{ marginBottom: 'var(--ds-spacing-small)' }}>
            <ds-link
              ds-text={strings.clearAllFilters}
              ds-icon="delete"
              ds-weight="semibold"
              ds-href="#"
              ds-icon-position="start"
              onClick={(e) => {
                e.preventDefault();
                handleFilterChange(clearFilters(visibleFilterOptions));
                handleRoleChange('');
                const url = new URL(window.location);
                [...url.searchParams.keys()]
                  .filter((k) => k.startsWith('filter['))
                  .forEach((k) => url.searchParams.delete(k));
                window.history.replaceState({}, '', url);
                setAriaMessage(
                  strings.allFiltersCleared || 'All filters cleared.',
                );
                handleAfterApplyFilters();
              }}
            ></ds-link>
          </div>
        </FilterBadgesContainer>
      )}

      {results.length > 0 && (
        <>
          <ResultsCount id="result-count">
            {results.length > 0 ? (
              <span class="showing-results">
                {strings.showingResults(currentCount)}
              </span>
            ) : (
              ''
            )}
            /{' '}
            <span class="total-results">
              {strings.totalResults(totalCount)}
            </span>
          </ResultsCount>
          <ResultsList id="result-list">
            {results.map((result) => (
              <ResultCard
                key={result._id}
                id={result._id}
                source={getSourceLabel(result)}
                title={result.title}
                body={result.body}
                url={result.url}
                changed={result.changed || result.lastmod}
                query={query}
                summaries={result.summaries}
              />
            ))}
          </ResultsList>
        </>
      )}
      {loading && <ds-spinner ds-colour="black" ds-size="large"></ds-spinner>}
      {!loading && results.length === 0 && (
        <NoResultsMessage>{strings.noResults}</NoResultsMessage>
      )}
    </ResultsContainer>
  );
}

SearchResults.propTypes = {
  results: PropTypes.arrayOf(
    PropTypes.shape({
      title: PropTypes.string.isRequired,
      body: PropTypes.string,
      url: PropTypes.string,
      index: PropTypes.string,
      changed: PropTypes.string,
      lastmod: PropTypes.string,
      short_summary: PropTypes.string,
    }),
  ).isRequired,
  totalCount: PropTypes.number.isRequired,
  currentCount: PropTypes.number.isRequired,
  loading: PropTypes.bool,
  summary: PropTypes.string,
  references: PropTypes.arrayOf(
    PropTypes.shape({
      title: PropTypes.string,
      url: PropTypes.string,
    }),
  ),
  summaryLoading: PropTypes.bool,
  hasInformation: PropTypes.bool,
  query: PropTypes.string,
  hideSummary: PropTypes.bool,
  hideFilters: PropTypes.bool,
};

export default SearchResults;
