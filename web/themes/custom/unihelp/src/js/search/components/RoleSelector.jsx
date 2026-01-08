import React, { useState, useEffect, useRef } from 'react';
import PropTypes from 'prop-types';
import styled from 'styled-components';

import { search as strings } from '../../i18n';
import { ROLE_LABELS, ROLE_OPTIONS } from '../utils/roles';

const RoleSelectorContainer = styled.div`
  margin-bottom: var(--ds-spacing-medium);
`;

/**
 * RoleSelector component that allows users to select their role/profile
 * to improve semantic search accuracy.
 *
 * @param {Function} onRoleChange - Handler called when role selection changes
 */
function RoleSelector({ role, onRoleChange }) {
  // Ref to the ds-select web component
  const selectRef = useRef(null);

  useEffect(() => {
    const selectEl = selectRef.current;
    if (!selectEl) return;

    const handleDsChange = (event) => {
      // For ds-select, event.detail contains the selected value
      const value = event.detail || '';
      onRoleChange(value);
    };

    selectEl.addEventListener('dsChange', handleDsChange);

    return () => {
      selectEl.removeEventListener('dsChange', handleDsChange);
    };
  }, [onRoleChange]);


  useEffect(() => {
    if (!selectRef.current) return;
    selectRef.current.value = role;
    selectRef.current.setAttribute('ds-value', role);
  }, [role]);


  return (
    <RoleSelectorContainer>
      <ds-select
        ref={selectRef}
        ds-label={strings.roleLabel}
        ds-placeholder={strings.rolePlaceholder || 'All'}
        ds-variant="default"
        ds-clearable=""
        ds-value={role}
        ds-icon="person_fill"
        style={{ width: '100%' }}
      >
        {ROLE_OPTIONS.map((roleOption) => (
          <ds-option key={roleOption} ds-value={roleOption}>
            {ROLE_LABELS[roleOption]}
          </ds-option>
        ))}
      </ds-select>
    </RoleSelectorContainer>
  );
}

RoleSelector.propTypes = {
  role: PropTypes.string.isRequired,
  onRoleChange: PropTypes.func.isRequired,
};

export default RoleSelector;
