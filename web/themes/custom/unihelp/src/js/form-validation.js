/**
 * DS Form Validation Handler for Drupal Webforms
 */
import { form as strings } from './i18n';

(function dsFormValidation(Drupal) {
  function setupDSValidation(form) {
    let firstInvalidElement = null;
    let focusTimeout = null;

    /**
     * Handles the dsSubmitInvalid event to set error text and focus on the first invalid element.
     * @param {Event} e - The event object containing details about the invalid submission.
     */
    const handleDsSubmitInvalid = (e) => {
      // Set custom error messages based on validation flag
      let errorMessage = strings.fieldFill;

      switch (e.detail.flag) {
        case 'valueMissing':
          errorMessage = strings.fieldRequired;
          break;
        case 'typeMismatch':
          if (e.target.getAttribute('ds-type') === 'email') {
            errorMessage = strings.validEmail;
          } else if (e.target.getAttribute('ds-type') === 'tel') {
            errorMessage = strings.validPhone;
          }
          break;
        case 'tooShort':
          errorMessage = strings.fieldTooShort;
          break;
        case 'tooLong':
          errorMessage = strings.fieldTooLong;
          break;
        case 'patternMismatch':
          errorMessage = strings.fieldMatchFormat;
          break;
        default:
          errorMessage = strings.fieldFallback;
      }

      e.target.setAttribute('ds-error-text', errorMessage);

      if (!firstInvalidElement) {
        firstInvalidElement = e.target;
      }

      focusTimeout = setTimeout(() => {
        if (
          firstInvalidElement &&
          typeof firstInvalidElement.setFocus === 'function'
        ) {
          firstInvalidElement.setFocus();
        } else if (
          firstInvalidElement &&
          typeof firstInvalidElement.focus === 'function'
        ) {
          firstInvalidElement.focus();
        }
        firstInvalidElement = null;
        clearTimeout(focusTimeout);
      }, 1);
    };

    /**
     * Handles the dsValidity event to update/remove error text when user performs actions.
     * @param {Event} e - The event object containing details about the validity change.
     */
    const handleDsValidity = (e) => {
      if (e.detail.flag === 'valid') {
        // Field is valid: remove error message
        e.target.removeAttribute('ds-error-text');
        return;
      }

      // Use the same switch as in handleDsSubmitInvalid for translation
      let errorMessage = strings.fieldFill;
      switch (e.detail.flag) {
        case 'valueMissing':
          errorMessage = strings.fieldRequired;
          break;
        case 'typeMismatch':
          if (e.target.getAttribute('ds-type') === 'email') {
            errorMessage = strings.validEmail;
          } else if (e.target.getAttribute('ds-type') === 'tel') {
            errorMessage = strings.validPhone;
          }
          break;
        case 'tooShort':
          errorMessage = strings.fieldTooShort;
          break;
        case 'tooLong':
          errorMessage = strings.fieldTooLong;
          break;
        case 'patternMismatch':
          errorMessage = strings.fieldMatchFormat;
          break;
        default:
          errorMessage = strings.fieldFallback;
      }
      e.target.setAttribute('ds-error-text', errorMessage);
    };

    // Remove existing event listeners to avoid duplicates
    form.removeEventListener('dsSubmitInvalid', handleDsSubmitInvalid);
    form.removeEventListener('dsValidity', handleDsValidity);

    // Add event listeners
    form.addEventListener('dsSubmitInvalid', handleDsSubmitInvalid);
    form.addEventListener('dsValidity', handleDsValidity);
  }

  function setupNativeValidation(form) {
    // Find all native fields you want to validate
    const nativeFields = form.querySelectorAll('select.ds-custom-select');

    function handleNativeInput(e) {
      e.target.removeAttribute('aria-invalid');
      e.target.removeAttribute('data-error-text');

      // Clear error message in the next element
      const wrapper = e.target.closest('.form-select-wrapper');
      if (wrapper) {
        const errorDiv = wrapper.nextElementSibling;
        if (
          errorDiv &&
          errorDiv.classList.contains('form-select-error-message')
        ) {
          errorDiv.textContent = '';
        }
      }
    }

    function handleNativeInvalid(e) {
      let errorMessage = strings.fieldFill;

      switch (true) {
        case e.target.validity.valueMissing:
          errorMessage = strings.fieldRequired;
          break;
        case e.target.validity.typeMismatch:
          if (e.target.type === 'email') {
            errorMessage = strings.validEmail;
          } else if (e.target.type === 'tel') {
            errorMessage = strings.validPhone;
          }
          break;
        case e.target.validity.tooShort:
          errorMessage = strings.fieldTooShort;
          break;
        case e.target.validity.tooLong:
          errorMessage = strings.fieldTooLong;
          break;
        case e.target.validity.patternMismatch:
          errorMessage = strings.fieldMatchFormat;
          break;
        default:
          errorMessage = strings.fieldFallback;
      }

      // Show error (you can use a custom attribute or show a message below the field)
      e.target.setAttribute('aria-invalid', 'true');
      e.target.setAttribute('data-error-text', errorMessage);

      // Set error message in the next element
      const wrapper = e.target.closest('.form-select-wrapper');
      if (wrapper) {
        const errorDiv = wrapper.nextElementSibling;
        if (errorDiv && errorDiv.classList.contains('form-error-message')) {
          errorDiv.querySelector('.form-error-message-text').textContent =
            errorMessage;
          errorDiv.style.display = 'flex';
        }
      }
    }

    nativeFields.forEach((field) => {
      // Remove previous listeners to avoid duplicates
      field.removeEventListener('invalid', handleNativeInvalid);
      field.removeEventListener('input', handleNativeInput);
      field.removeEventListener('change', handleNativeInput);

      // Add listeners
      field.addEventListener('invalid', handleNativeInvalid);
      field.addEventListener('input', handleNativeInput);
      field.addEventListener('change', handleNativeInput);
    });
  }

  Drupal.behaviors.dsFormValidation = {
    attach(context) {
      // Find all forms that contain DS components or native fields
      const forms = context.querySelectorAll('form');

      forms.forEach((form) => {
        // Check if form has DS components
        const dsComponents = form.querySelectorAll(
          'ds-text-input, ds-radio-button-group, ds-checkbox, ds-select, ds-text-area',
        );

        if (dsComponents.length > 0) {
          setupDSValidation(form);
        }
        // Always setup native validation
        setupNativeValidation(form);
      });
    },
  };

  Drupal.behaviors.dsFileInputFocus = {
    attach(context) {
      context
        .querySelectorAll(
          '.input-button .visually-hidden-file-input, .submit-button .visually-hidden-file-input',
        )
        .forEach((input) => {
          // Try to find the closest .input-button or .submit-button
          let label = input.closest('.input-button');
          if (!label) {
            label = input.closest('.submit-button');
          }
          if (!label) return; // Skip if no label found

          input.addEventListener('focus', () => {
            label.classList.add('is-focused');
          });
          input.addEventListener('blur', () => {
            label.classList.remove('is-focused');
          });
        });
    },
  };

  /**
   * Synchronizes the checked state between custom <ds-radio-button> components and hidden native radio inputs.
   * Ensures both visual state and Drupal's conditional logic are kept in sync.
   *
   * @namespace Drupal.behaviors.dsRadioDrupalSync
   * @method attach
   * @param {HTMLElement} context - The context in which to search for ds-radio-button components.
   */
  Drupal.behaviors.dsRadioDrupalSync = {
    attach(context) {
      const dsRadios = once(
        'dsRadioDrupalSync',
        context.querySelectorAll('ds-radio-button'),
        context,
      );

      dsRadios.forEach((dsRadio) => {
        const dsId = dsRadio.getAttribute('ds-id');
        const nativeInput = context.querySelector(
          `input.ds-radio-native[data-ds-radio="${CSS.escape(dsId)}"]`,
        );
        if (!nativeInput) return;

        let isSyncing = false;
        let suppressDsChange = false;

        /**
         * Sets attributes on the DS component for visual checked state and accessibility.
         * @param {boolean} checked - Whether the radio should be checked.
         */
        const setAttrsForCSS = (checked) => {
          if (checked) {
            dsRadio.setAttribute('checked', '');
            dsRadio.setAttribute('ds-checked', 'true');
            dsRadio.setAttribute('aria-checked', 'true');
          } else {
            dsRadio.removeAttribute('checked');
            dsRadio.removeAttribute('ds-checked');
            dsRadio.setAttribute('aria-checked', 'false');
          }
        };

        /**
         * Sets the checked state on the DS component, using its setChecked method if available.
         * Optionally suppresses dsChange events to avoid feedback loops.
         * @param {boolean} checked - Whether the radio should be checked.
         * @param {Object} [options] - Additional options for setting the checked state.
         * @param {boolean} [options.skipEvents=true] - Whether to suppress dsChange events.
         * @return {Promise<void>} A promise that resolves when the checked state is updated.
         */
        const setComponentChecked = async (
          checked,
          { skipEvents = true } = {},
        ) => {
          setAttrsForCSS(checked);

          if (typeof dsRadio.setChecked === 'function') {
            try {
              if (skipEvents) suppressDsChange = true;

              if (checked) {
                await dsRadio.setChecked();
              } else if ('checked' in dsRadio) {
                dsRadio.checked = false;
              }
            } finally {
              if (skipEvents) suppressDsChange = false;
            }
          } else if ('checked' in dsRadio) {
            dsRadio.checked = !!checked;
          }
        };

        /**
         * On hydration, sync the DS component's checked state with the native input.
         * This ensures the visual state matches the form's initial value.
         * @return {Promise<void>} A promise that resolves when the hydration process is complete.
         */
        const hydrate = () =>
          setComponentChecked(nativeInput.checked, { skipEvents: true });
        if (customElements?.whenDefined) {
          customElements
            .whenDefined(dsRadio.tagName.toLowerCase())
            .then(() => requestAnimationFrame(hydrate))
            .catch(hydrate);
        } else {
          requestAnimationFrame(hydrate);
        }

        /**
         * Native input → DS component:
         * When the native input changes (e.g., via browser autofill or programmatic change),
         * update the DS component's checked state.
         */
        nativeInput.addEventListener('change', () => {
          if (isSyncing) return;
          setComponentChecked(nativeInput.checked, { skipEvents: true });
        });

        /**
         * DS component → Native input:
         * When the DS component fires a dsChange event (user interaction),
         * update the native input's checked state and dispatch a change event
         * to trigger Drupal's conditional logic.
         */
        dsRadio.addEventListener('dsChange', (event) => {
          if (suppressDsChange || !nativeInput) return;
          const next = !!(event && event.detail && event.detail.checked);

          if (nativeInput.checked === next) return;

          isSyncing = true;
          nativeInput.checked = next;

          // Dispatch a change event so Drupal's conditional logic is triggered
          nativeInput.dispatchEvent(new Event('change', { bubbles: true }));
          isSyncing = false;
        });
      });
    },
  };

  Drupal.behaviors.dsSelectDrupalSync = {
    attach(context) {
      context.querySelectorAll('ds-select').forEach((dsSelect) => {
        dsSelect.addEventListener('dsChange', (event) => {
          let dsValue = event.detail;

          if (dsValue === null) dsValue = '';

          const nativeSelect = context.querySelector(
            `select#${dsSelect.getAttribute('id')}-native`,
          );

          if (nativeSelect) {
            nativeSelect.value = dsValue;
            nativeSelect.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });
      });
    },
  };

  Drupal.behaviors.dsCheckboxDrupalSync = {
    attach(context) {
      context.querySelectorAll('ds-checkbox').forEach((dsCheckbox) => {
        dsCheckbox.addEventListener('dsChange', (event) => {
          const dsId = dsCheckbox.getAttribute('ds-id');
          const nativeInput = context.querySelector(
            `input[type="checkbox"]#${dsId}-native`,
          );
          if (nativeInput) {
            nativeInput.checked = event.detail.checked;
            // If your checkbox value changes, set it here:
            if (typeof event.detail.value !== 'undefined') {
              nativeInput.value = event.detail.value;
            }
            nativeInput.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });
      });
    },
  };
})(Drupal);
