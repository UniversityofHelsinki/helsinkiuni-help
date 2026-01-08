import React, { useState, useEffect, useRef } from 'react';
import styled from 'styled-components';
import Filters from './Filters';
import {
  isEmpty,
  hasValues,
  areFiltersEqual,
  clearFilters,
  focusFirstElement,
} from '../utils/filterUtils';
import RoleSelector from './RoleSelector';

const AccordionHeader = styled.div`
  display: flex;
  align-items: center;
  gap: var(--ds-spacing-2xSmall);
`;

const FilterInfoStyle = styled.div`
  display: flex;
  align-items: center;
  margin-top: var(--ds-spacing-medium);
  margin-bottom: var(--ds-spacing-medium);
  color: var(--ds-palette-blue-70);
  gap: var(--ds-spacing-2xSmall);
`;

const ButtonsContainer = styled.div`
  display: flex;
  flex-direction: row;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ds-spacing-small);
  margin-top: var(--ds-spacing-medium);
`;

/**
 * Search Filters Accordion component
 *
 * @param {Object} props - Component props
 * @param {Object} props.visibleFilterOptions - Filter options to display
 * @param {Object} props.selectedFilters - Currently selected filters
 * @param {Function} props.handleFilterChange - Handler for filter changes
 * @param {Object} props.strings - Localized strings
 * @param {Function} props.getActiveFilterCount - Function to get count of active filters
 * @param {Object} props.pendingFilters - Currently pending filters
 * @param {Function} props.setPendingFilters - Setter for pending filters
 * @param {string} props.ariaMessage - Current ARIA message
 * @param {Function} props.setAriaMessage - Setter for ARIA message
 * @param {Function} props.handleRoleChange - Handler for role changes
 * @param {string} props.role - Currently selected role
 * @param {boolean} props.filtersAccordionOpen - Whether the accordion is open
 * @param {Function} props.setFiltersAccordionOpen - Setter for accordion open state
 * @param {Function} props.onAfterApplyFilters - Callback function to be called after filters are applied
 * @returns {JSX.Element} - Rendered component
 */
function SearchFiltersAccordion({
  visibleFilterOptions,
  selectedFilters,
  handleFilterChange,
  strings,
  getActiveFilterCount,
  pendingFilters,
  setPendingFilters,
  ariaMessage,
  setAriaMessage,
  handleRoleChange,
  role,
  filtersAccordionOpen,
  setFiltersAccordionOpen,
  onAfterApplyFilters, // <-- add this prop
}) {
  const [accordionEl, setAccordionEl] = useState(null);
  const [pendingRole, setPendingRole] = useState(role);
  const buttonRef = useRef(null);
  const roleSelectorRef = useRef(null);

  // True if the pending role selection differs from the applied role
  const roleChanged = pendingRole !== role;

  // True if the pending filters differ from the applied filters
  const filtersChanged = !areFiltersEqual(selectedFilters, pendingFilters);

  // True if a role is currently active (applied)
  const hasActiveRole = Boolean(role);

  // True if any filters are currently active (applied)
  const hasActiveFilters = hasValues(selectedFilters);

  // True if any filters are pending (selected in the UI but not yet applied)
  const hasActivePendingFilters = hasValues(pendingFilters);

  // True if both filters and role are in sync (no pending changes)
  const filtersAndRoleInSync = !filtersChanged && !roleChanged;

  // True if the pending state is "clear" (no role and no filters selected)
  const pendingIsClear =
    (!pendingRole || pendingRole === '') && isEmpty(pendingFilters);

  // True if the user can clear active filters/role (when there are active ones, no pending changes, and pending is clear)
  const canClearActive =
    (hasActiveFilters || hasActiveRole) &&
    !filtersAndRoleInSync &&
    pendingIsClear;

  // True if the "Clear active filters" button should be shown
  const showClearActiveFilters =
    ((hasActiveFilters || hasActiveRole) && filtersAndRoleInSync) ||
    canClearActive;

  /**
   * Helper: check if the "Apply filters" button can be enabled
   * Defined by:
   * - There are pending changes (filters or role) to apply, OR
   * - The "Clear active filters" button is shown, OR
   * - There is an active role
   *
   * @returns {boolean} - True if the button can be enabled, false otherwise
   */
  const canApply =
    (!filtersAndRoleInSync && (hasActivePendingFilters || roleChanged)) ||
    showClearActiveFilters ||
    hasActiveRole;

  // Sync pending filters and role to the applied ones when they change
  useEffect(() => {
    setPendingFilters(selectedFilters);
    setPendingRole(role);
  }, [selectedFilters, role]);

  // Listen for accordion open/close events and update state accordingly
  useEffect(() => {
    if (!accordionEl) return;
    const handleToggle = (event) => {
      setFiltersAccordionOpen(Boolean(event.detail));
      setAriaMessage(
        event.detail
          ? strings.filtersAccordionOpened || 'Filters expanded.'
          : strings.filtersAccordionClosed || 'Filters collapsed.',
      );
    };
    accordionEl.addEventListener('dsToggle', handleToggle);
    return () => {
      accordionEl.removeEventListener('dsToggle', handleToggle);
    };
  }, [accordionEl, setFiltersAccordionOpen]);

  // Enable or disable the apply/clear button based on whether an action can be taken
  useEffect(() => {
    if (buttonRef.current) {
      buttonRef.current.dsDisabled = !canApply;
    }
  }, [canApply]);

  return (
    <>
      {Object.keys(visibleFilterOptions).length > 0 && (
        <ds-accordion
          ref={setAccordionEl}
          style={{ marginBottom: 'var(--ds-spacing-small)' }}
        >
          <AccordionHeader slot="header">
            {strings.filtersHeader || 'Filters'}
            <span style={{ fontWeight: 'normal' }}>
              {getActiveFilterCount() > 0 && (
                <> ({strings.filtersSelected(getActiveFilterCount())})</>
              )}
            </span>
            <ds-icon ds-name="filter_list"></ds-icon>
          </AccordionHeader>
          <div slot="content">
            <RoleSelector
              ref={roleSelectorRef}
              role={pendingRole}
              onRoleChange={setPendingRole}
            />

            <Filters
              selectedFilters={pendingFilters}
              setSelectedFilters={setPendingFilters}
              filterOptions={visibleFilterOptions}
              setAriaMessage={setAriaMessage}
            />

            {!canApply && (
              <FilterInfoStyle>
                <ds-icon
                  ds-name="info_fill"
                  ds-colour="ds-palette-blue-70"
                ></ds-icon>
                <span>{strings.filtersInfo}</span>
              </FilterInfoStyle>
            )}

            <ButtonsContainer>
              <ds-button
                ref={buttonRef}
                ds-colour="black"
                ds-value={
                  canApply
                    ? strings.applyFilters
                    : strings.applyFiltersNotActive
                }
                ds-variant="primary"
                ds-icon="check_circle_fill"
                onClick={() => {
                  if ((filtersChanged || roleChanged) && canApply) {
                    handleRoleChange(pendingRole);
                    handleFilterChange(pendingFilters);
                    setAriaMessage(
                      strings.filtersChanged || 'Filters changed.',
                    );
                  }
                  if (accordionEl) {
                    accordionEl.open = false;
                    setFiltersAccordionOpen(false);
                  }
                  // Focus after applying filters
                  if (typeof onAfterApplyFilters === 'function') {
                    setTimeout(onAfterApplyFilters, 0);
                  }
                }}
              ></ds-button>

              {showClearActiveFilters && (
                <ds-link
                  ds-text={strings.clearAllFilters}
                  ds-colour="black"
                  ds-icon="delete"
                  ds-weight="semibold"
                  ds-href="#"
                  ds-icon-position="start"
                  onClick={(e) => {
                    handleFilterChange(clearFilters(visibleFilterOptions));
                    handleRoleChange('');
                    setPendingFilters(clearFilters(visibleFilterOptions));
                    setPendingRole('');
                    setAriaMessage(
                      strings.allFiltersCleared || 'All filters cleared.',
                    );
                    setTimeout(() => {
                      focusFirstElement([
                        roleSelectorRef,
                        '.filters button',
                        '.filters ds-select',
                        '#search-app ds-text-input',
                      ]);
                    }, 10);
                  }}
                ></ds-link>
              )}
            </ButtonsContainer>
          </div>
        </ds-accordion>
      )}
    </>
  );
}

export default SearchFiltersAccordion;
