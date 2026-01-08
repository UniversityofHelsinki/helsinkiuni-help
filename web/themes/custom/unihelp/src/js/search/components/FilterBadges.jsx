import React from 'react';
import styled from 'styled-components';
import { ROLE_LABELS } from '../utils/roles';
import { search as strings } from '../../i18n';

const FilterBadgeContainer = styled.div`
  margin-top: var(--ds-spacing-small);
  margin-bottom: var(--ds-spacing-small);
  display: flex;
  flex-wrap: wrap;
  gap: var(--ds-spacing-xSmall);
`;

/**
 * FilterBadges component that displays selected filters as removable badges.
 *
 * @param {Object} selectedFilters - The currently selected filters
 * @param {Function} handleFilterChange - Handler to update selected filters
 * @param {string} role - The currently selected role
 * @param {Function} handleRoleChange - Handler to update the selected role
 */
function FilterBadges({
  selectedFilters,
  handleFilterChange,
  role,
  handleRoleChange,
}) {
  return (
    <FilterBadgeContainer>
      {Object.entries(selectedFilters).map(([name, value]) =>
        Array.isArray(value) ? (
          value.map((v) => (
            <span key={`${name}:${v}`}>
              <ds-chip
                onClick={() => {
                  const updated = {
                    ...selectedFilters,
                    [name]: value.filter((item) => item !== v),
                  };
                  handleFilterChange(updated);
                }}
                ds-text={`${strings.filterNames?.[name] || name}: ${v}`}
              ></ds-chip>
            </span>
          ))
        ) : value ? (
          <span key={`${name}:${value}`}>
            <ds-chip
              onClick={() => {
                const updated = { ...selectedFilters, [name]: '' };
                handleFilterChange(updated);
              }}
              ds-text={`${strings.filterNames?.[name] || name}: ${value}`}
            ></ds-chip>
          </span>
        ) : null,
      )}
      {role && (
        <span key={`role:${role}`}>
          <ds-chip
            onClick={() => handleRoleChange('')}
            ds-text={ROLE_LABELS?.[role] || role}
            ds-icon="person_fill"
          ></ds-chip>
        </span>
      )}
    </FilterBadgeContainer>
  );
}

export default FilterBadges;
