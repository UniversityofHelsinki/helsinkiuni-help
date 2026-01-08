import React from 'react';
import PropTypes from 'prop-types';
import styled, { css } from 'styled-components';
import { search as strings } from '../../i18n';

// Style variants based on type.
// Error variant keeps the semantic danger styling, while attention/info
// variants follow the same neutral grey scheme as the result cards.
const variantStyles = {
  error: css`
    background-color: var(--ds-bgColor-danger);
    border: 1px solid var(--ds-borderColor-danger);
  `,
  attention: css`
    background-color: var(--ds-bgColor-neutral);
    border-bottom: var(--ds-borderWidth-hairline) solid
      var(--ds-borderColor-light);
  `,
  info: css`
    background-color: var(--ds-bgColor-neutral);
    border-bottom: var(--ds-borderWidth-hairline) solid
      var(--ds-borderColor-light);
  `,
};

const NotificationMessage = styled.div`
  padding: var(--ds-spacing-small);
  width: 100%;
  display: flex;
  align-items: flex-start;
  gap: var(--ds-spacing-small);
  ${({ $type }) => variantStyles[$type] || variantStyles.info}
`;

const IconWrapper = styled.div`
  flex-shrink: 0;
  margin-top: 2px;
`;

const NotificationContent = styled.div`
  flex: 1;
`;

const CloseButton = styled.button`
  background: none;
  border: none;
  cursor: pointer;
  padding: 0;
  margin: 0;
  flex-shrink: 0;
  width: 20px;
  height: 20px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: inherit;
  opacity: 0.7;
  transition: opacity 0.2s;

  &:hover {
    opacity: 1;
  }

  &:focus {
    outline: 2px solid currentColor;
    outline-offset: 2px;
  }

  &::before {
    content: '×';
    font-size: 24px;
    line-height: 1;
  }
`;

/**
 * SearchNotification renders a notification message to provide feedback to users
 * during or after search interactions (e.g. errors).
 *
 * Uses an accessible alert role with aria-live to announce updates to screen readers.
 *
 * @param {string|React.ReactNode} message - The message to display in the notification
 * @param {string} type - The type of notification, see variantStyles for options
 * @param {boolean} dismissible - Whether the notification can be dismissed
 * @param {Function} onDismiss - Callback function called when the notification is dismissed
 */
function SearchNotification({ message, type = 'info', dismissible = false, onDismiss }) {
  const handleDismiss = () => {
    if (onDismiss && typeof onDismiss === 'function') {
      onDismiss();
    }
  };

  return (
    <NotificationMessage role="alert" aria-live="assertive" $type={type}>
      {type === 'attention' && (
        <IconWrapper aria-hidden="true">
          <ds-icon ds-name="language"></ds-icon>
        </IconWrapper>
      )}
      <NotificationContent>{message}</NotificationContent>
      {dismissible && (
        <CloseButton
          onClick={handleDismiss}
          aria-label={strings.closeNotification}
          type="button"
        />
      )}
    </NotificationMessage>
  );
}

SearchNotification.propTypes = {
  message: PropTypes.oneOfType([PropTypes.string, PropTypes.node])
    .isRequired,
  type: PropTypes.oneOf(['error', 'attention', 'info']),
  dismissible: PropTypes.bool,
  onDismiss: PropTypes.func,
};

export default SearchNotification;
