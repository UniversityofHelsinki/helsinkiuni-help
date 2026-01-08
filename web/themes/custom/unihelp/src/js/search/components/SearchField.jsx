import React, { useState, useEffect, useRef } from 'react';
import PropTypes from 'prop-types';
import styled from 'styled-components';

import { search as strings } from '../../i18n';

const SearchFieldContainer = styled.div`
  align-items: flex-end;
  display: flex;
  gap: var(--ds-spacing-3xSmall);
  margin-bottom: var(--ds-spacing-medium);

  @media (max-width: 719px) {
    align-items: stretch;
    flex-direction: column;
  }
`;

/**
 * SearchField component that renders the search input and button with built-in input handling.
 *
 * @param {Function} onSearch - Handler called when search is triggered with the input value
 * @param {string} initialValue - Initial value for the search input (e.g., from URL parameter)
 */
function SearchField({ onSearch, initialValue = '' }) {
  const [inputValue, setInputValue] = useState(initialValue);
  const textInputRef = useRef(null);

  /**
   * Update input value when initialValue changes (e.g., from URL parameter).
   */
  useEffect(() => {
    setInputValue(initialValue);
    if (textInputRef.current) {
      textInputRef.current.dsValue = initialValue;
    }
  }, [initialValue]);

  /**
   * Handles input change in the search field.
   * Clears search and URL when input is cleared via keyboard.
   *
   * @param {Event} event - The input event
   */
  const handleInputChange = (event) => {
    const newValue = event.target.dsValue || event.target.value || '';
    const previousValue = inputValue;
    setInputValue(newValue);
  };

  /**
   * Triggers search if input value is valid.
   *
   * @param {string} value - The input value to search for
   */
  const triggerSearch = (value) => {
    onSearch(value ? value.trim() : '');
  };

  /**
   * Handles search form submission.
   *
   * @param {Event} event - The submit event
   */
  const handleSubmit = (event) => {
    event.preventDefault();
    triggerSearch(inputValue);
  };

  /**
   * Handles keyboard input in the search field.
   * Triggers search when Enter key is pressed.
   *
   * @param {KeyboardEvent} event - The keyboard event
   */
  const handleKeyDown = (event) => {
    if (
      event.key === 'Enter' &&
      (event.target === textInputRef.current ||
        event.target === textInputRef.current?.shadowRoot?.querySelector('input'))
    ) {
      event.preventDefault();
      triggerSearch(inputValue);
    }
  };

  useEffect(() => {
    const input = textInputRef.current;
    if (!input) return;

    // Handler for the dsClear custom event
    const onDsClear = (event) => {
      setInputValue('');
      onSearch('');
    };

    input.addEventListener('dsClear', onDsClear);

    // Cleanup for dsClear only if clear button not found
    return () => {
      input.removeEventListener('dsClear', onDsClear);
    };
  }, [onSearch]);

  return (
    <form onSubmit={handleSubmit} style={{ width: '100%' }}>
      <SearchFieldContainer>
        <ds-text-input
          ref={textInputRef}
          ds-value={inputValue}
          ds-action-button-aria-label={strings.clearAriaLabel}
          ds-label={strings.inputLabel}
          ds-name="search-input"
          ds-type="search"
          ds-placeholder={strings.searchInputPlaceholder}
          onInput={handleInputChange}
          onKeyDown={handleKeyDown}
        ></ds-text-input>
        <ds-button
          ds-colour="black"
          ds-icon="search"
          ds-type="submit"
          ds-value={strings.searchButton}
          type="submit"
        ></ds-button>
      </SearchFieldContainer>
    </form>
  );
}

SearchField.propTypes = {
  onSearch: PropTypes.func.isRequired,
  initialValue: PropTypes.string,
};

export default SearchField;
