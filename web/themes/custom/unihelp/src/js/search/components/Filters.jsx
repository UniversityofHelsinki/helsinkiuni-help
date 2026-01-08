import React, { useState, useRef, useEffect } from 'react';
import PropTypes from 'prop-types';
import styled from 'styled-components';
import { search as strings } from '../../i18n';

// Styled components
const FilterGroup = styled.div`
  margin-bottom: 1rem;
  position: relative;
`;

const Dropdown = styled.div`
  position: relative;
  display: flex;
  align-items: center;
  border: var(--ds-borderWidth-thin) solid var(--ds-borderColor-default);
  background-color: var(--ds-bgColor-white);
  color: var(--ds-textColor-secondary);
  cursor: default;
  box-sizing: border-box;
  height: auto;
  width: 100%;

  &.dropdown--open {
    .ds-icon {
      transform: rotate(180deg);
      border-right: var(--ds-borderWidth-hairline) solid
        var(--ds-borderColor-disabled-onLight);
      border-left: 0;
    }
  }
`;

const DropdownList = styled.div`
  position: absolute;
  top: 110%;
  left: 0;
  z-index: 10;
  background: var(--ds-bgColor-white);
  padding: var(--ds-spacing-2xSmall);
  border: var(--ds-borderWidth-thin) solid var(--ds-borderColor-default);
  width: 100%;
  max-height: 300px;
  overflow-y: auto;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
  box-sizing: border-box;
  pointer-events: auto;
`;

const Placeholder = styled.span`
  color: var(--ds-textColor-disabled-onLight);
  padding: 0 var(--ds-spacing-small);
`;

const DropdownButton = styled.button`
  display: flex;
  align-items: center;
  user-select: none;
  background: none;
  border: none;
  width: 100%;
  height: 100%;
  padding: 0;
  text-align: left;
  font: inherit;
  cursor: pointer;
  outline: none;
  min-height: 2rem;

  &:focus {
    outline: var(--ds-borderWidth-thin) solid var(--ds-borderColor-black);
    outline-offset: calc(var(--ds-borderWidth-thin) * 2);
  }

  &:hover {
    background-color: var(--ds-bgColor-white-hover);
  }

  .ds-icon {
    border-left: var(--ds-borderWidth-hairline) solid var(--ds-borderColor-disabled-onLight);
    margin-left: auto;
    padding: var(--ds-spacing-2xSmall);
  }
`;

const DropdownButtonContent = styled.span`
  flex-grow: 1;
  padding: 0 var(--ds-spacing-small);
`;

const FilterGroupLabel = styled.div`
  margin-bottom: var(--ds-spacing-2xSmall);
  font-weight: var(--ds-fontWeight-semibold);
`;

const FilterChipContainer = styled.div`
  margin-top: var(--ds-spacing-small);
  margin-bottom: var(--ds-spacing-small);
  display: flex;
  flex-wrap: wrap;
  gap: var(--ds-spacing-xSmall);
`;

const Filters = ({
  selectedFilters,
  setSelectedFilters,
  filterOptions,
  setAriaMessage,
}) => {
  const [openDropdown, setOpenDropdown] = useState(null);
  const dropdownRefs = useRef({});

  // Handle dsChange event from ds-checkbox-group
  useEffect(() => {
    if (!openDropdown) return;
    const groupSelector = `[ds-label="${strings.filterNames[openDropdown] || openDropdown}"]`;
    const groupEl = document.querySelector(groupSelector);
    if (!groupEl) return;

    const handler = (e) => {
      const { value, checked } = e.detail;
      const prev = Array.isArray(selectedFilters[openDropdown])
        ? selectedFilters[openDropdown]
        : [];
      let updated;
      if (checked) {
        updated = [...prev, value];
      } else {
        updated = prev.filter((v) => v !== value);
      }
      setSelectedFilters({
        ...selectedFilters,
        [openDropdown]: updated,
      });
      if (setAriaMessage) {
        setAriaMessage(
          checked
            ? strings.filterValueSelected(value, openDropdown)
            : strings.filterValueDeselected(value, openDropdown),
        );
      }
    };

    groupEl.addEventListener('dsChange', handler);
    return () => groupEl.removeEventListener('dsChange', handler);
  }, [openDropdown, selectedFilters, setSelectedFilters, setAriaMessage]);

  // Close dropdown when clicking outside
  useEffect(() => {
    function handlePointerDown(event) {
      if (!openDropdown) return;
      const dropdownEl = dropdownRefs.current[openDropdown];
      if (!dropdownEl) return;

      // Use composedPath for Shadow DOM support
      const path = event.composedPath ? event.composedPath() : [];
      if (!path.includes(dropdownEl)) {
        // Delay closing to allow checkbox click to register
        setTimeout(() => setOpenDropdown(null), 0);
      }
    }
    if (openDropdown) {
      document.addEventListener('pointerdown', handlePointerDown);
    }
    return () => {
      document.removeEventListener('pointerdown', handlePointerDown);
    };
  }, [openDropdown]);

  const handleRemove = (filterName, value) => {
    const prev = Array.isArray(selectedFilters[filterName])
      ? selectedFilters[filterName]
      : [];
    setSelectedFilters({
      ...selectedFilters,
      [filterName]: prev.filter((v) => v !== value),
    });
    if (setAriaMessage) {
      setAriaMessage(strings.filterValueRemoved(value, filterName));
    }
  };

  if (!filterOptions || Object.keys(filterOptions).length === 0) {
    return <div>Loading filters…</div>;
  }

  return (
    <div className="filters">
      {Object.entries(filterOptions).map(([filterName, options]) => {
        const selected = Array.isArray(selectedFilters[filterName])
          ? selectedFilters[filterName]
          : [];
        const labelId = `filter-label-${filterName}`;
        return (
          <FilterGroup key={filterName}>
            <FilterGroupLabel id={labelId}>
              {strings.filterNames[filterName] || filterName}
            </FilterGroupLabel>
            <Dropdown
              className={`dropdown${
                openDropdown === filterName ? ' dropdown--open' : ''
              }`}
              tabIndex={-1}
              ref={(el) => {
                dropdownRefs.current[filterName] = el;
              }}
            >
              <DropdownButton
                type="button"
                aria-haspopup="true"
                aria-expanded={openDropdown === filterName}
                aria-controls={`filter-group-${filterName}`}
                onClick={() =>
                  setOpenDropdown(
                    openDropdown === filterName ? null : filterName,
                  )
                }
                tabIndex={0}
              >
                {selected.length === 0 ? (
                  <Placeholder>{strings.filterPlaceholder}</Placeholder>
                ) : (
                  <DropdownButtonContent>
                    {selected.join(', ')}
                  </DropdownButtonContent>
                )}
                <ds-icon
                  className="ds-icon"
                  ds-name="keyboard_arrow_down"
                  ds-size="1.5rem"
                  ds-colour="ds-palette-black-70"
                ></ds-icon>
              </DropdownButton>
              {openDropdown === filterName && (
                <DropdownList
                  id={`filter-group-${filterName}`}
                  aria-labelledby={labelId}
                  role="group"
                >
                  <ds-checkbox-group
                    ds-label={strings.filterNames[filterName] || filterName}
                    ds-direction="vertical"
                    ds-assistive-text=""
                    ds-error-text=""
                    ds-text=""
                    ds-optional-text=""
                  >
                    {options.map((option) => (
                      <ds-checkbox
                        key={option.key}
                        ds-text={option.key}
                        ds-value={option.key}
                        ds-checked={selected.includes(option.key)}
                      ></ds-checkbox>
                    ))}
                  </ds-checkbox-group>
                </DropdownList>
              )}
            </Dropdown>
            <FilterChipContainer>
              {selected.map((value) => (
                <ds-chip
                  key={value}
                  onClick={() => handleRemove(filterName, value)}
                  ds-text={value}
                ></ds-chip>
              ))}
            </FilterChipContainer>
            {selected.length > 0 && (
              <ds-link
                ds-text={strings.clearFilter}
                ds-href="#"
                ds-icon="delete"
                ds-weight="semibold"
                ds-icon-position="start"
                onClick={(e) => {
                  e.preventDefault();
                  setSelectedFilters({
                    ...selectedFilters,
                    [filterName]: [],
                  });
                  if (setAriaMessage) {
                    setAriaMessage(
                      strings.filterGroupCleared
                        ? strings.filterGroupCleared(filterName)
                        : `Cleared ${filterName} filter`,
                    );
                  }
                }}
              ></ds-link>
            )}
          </FilterGroup>
        );
      })}
    </div>
  );
};

Filters.propTypes = {
  selectedFilters: PropTypes.object.isRequired,
  setSelectedFilters: PropTypes.func.isRequired,
  filterOptions: PropTypes.object.isRequired,
  setAriaMessage: PropTypes.func,
};

export default Filters;
