/**
 * @file
 * Analytics tracking for webforms.
 */

(function (Drupal, drupalSettings) {
  /**
   * Analytics tracking behaviors for webforms.
   */
  Drupal.behaviors.unihelpWebformAnalytics = {
    attach(context, settings) {
      // Find webforms that have analytics tracking enabled in the current context
      const trackingForms = context.querySelectorAll(
        'form[data-analytics-category]',
      );

      if (trackingForms.length === 0) {
        return;
      }

      trackingForms.forEach(function (form) {
        setupFormTracking(form);
      });
    },
  };

  // Store tracked forms to avoid duplicate listeners
  const trackedForms = new Set();

  /**
   * Set up tracking for a form by listening to its change events.
   *
   * @param {HTMLFormElement} form
   *   The form element.
   */
  function setupFormTracking(form) {
    const formId = form.id;

    // Skip if we've already set up listeners for this form
    // or if the form has no ID.
    if (trackedForms.has(formId) || !formId) {
      return;
    }

    trackedForms.add(formId);

    // Listen to all change events on the form (bubbling)
    form.addEventListener('change', function (event) {
      const fieldElement = event.target;

      // Check if this element should be tracked
      if (fieldElement.hasAttribute('data-analytics-action')) {
        handleFieldChange(form, fieldElement);
      }
    });
  }

  /**
   * Get the value of a form field by its name.
   *
   * @param {string} fieldName
   *   The name of the form field.
   * @param {HTMLElement} [context=document]
   *   The context to search element within.
   * @return {string|null}
   *   The field value, or null if not found.
   */
  function getFieldValue(fieldName, context = document) {
    const sanitizedFieldName = CSS.escape(fieldName);
    const field = context.querySelector(
      [
        `input[name="${sanitizedFieldName}"]:checked`,
        `input[name="${sanitizedFieldName}"]:not([type="radio"]):not([type="checkbox"])`,
        `select[name="${sanitizedFieldName}"]`,
        `textarea[name="${sanitizedFieldName}"]`,
      ].join(', '),
    );

    if (!field) {
      return null;
    }

    return field.value;
  }

  /**
   * Handle a field change event for trackable elements.
   *
   * @param {HTMLFormElement} form
   *   The form element.
   * @param {HTMLElement} fieldElement
   *   The form field that changed.
   */
  function handleFieldChange(form, fieldElement) {
    const category = form.getAttribute('data-analytics-category') || 'Webform';
    const action = fieldElement.getAttribute('data-analytics-action');
    const fieldName = fieldElement.name;
    let fieldValue = '';

    // Track single field action immediately.
    if (isSingleAction(form, action)) {
      if (isPredefinedValueField(fieldElement)) {
        fieldValue = fieldElement.value;
      } else if (fieldName && fieldName.length > 0) {
        // For free-text fields, just indicate it was filled
        fieldValue = `${fieldName} filled`;
      }

      if (fieldValue && fieldValue.length > 0) {
        trackFormEvent(category, action, fieldValue);
      }
    }
    // For multi-field actions, check if all fields are filled.
    else if (hasAllActionValuesFilled(form, action)) {
      const identifierField = form.getAttribute(
        'data-analytics-identifier-field',
      );
      const identifierValue = identifierField
        ? getFieldValue(identifierField, form)
        : null;

      trackFormEvent(category, action, identifierValue);
    }
  }

  /**
   * Check if a field element is of a type that has predefined values.
   *
   * @param {HTMLElement} fieldElement
   *   The form field element.
   *
   * @return {boolean}
   *   True if the field has predefined values, false otherwise.
   */
  function isPredefinedValueField(fieldElement) {
    const tagName = fieldElement.tagName.toLowerCase();

    return (
      tagName === 'select' ||
      (tagName === 'input' &&
        (fieldElement.type === 'radio' || fieldElement.type === 'checkbox'))
    );
  }

  /**
   * Check if the given action name corresponds to a single unique field in the form.
   *
   * @param {HTMLFormElement} form
   *   The form element.
   * @param {string} actionName
   *   The action name to check.
   * @return {boolean}
   *   True if the action corresponds to a single unique field, false otherwise.
   */
  function isSingleAction(form, actionName) {
    const sanitizedAction = CSS.escape(actionName);
    const formElements = Array.from(
      form.querySelectorAll(
        [
          `input[data-analytics-action="${sanitizedAction}"]`,
          `select[data-analytics-action="${sanitizedAction}"]`,
          `textarea[data-analytics-action="${sanitizedAction}"]`,
        ].join(', '),
      ),
    );

    // Filter unique elements by their name.
    return (
      formElements.filter(
        (element, index, self) =>
          index === self.findIndex((e) => e.name === element.name),
      ).length === 1
    );
  }

  /**
   * Check if all fields with the given action name have non-empty values.
   *
   * @param {HTMLFormElement} form
   *   The form element.
   * @param {string} actionName
   *   The action name to check for non-empty values.
   *
   * @return {boolean}
   *   True if all fields with the given action name have non-empty values, false otherwise.
   */
  function hasAllActionValuesFilled(form, actionName) {
    const sanitizedAction = CSS.escape(actionName);
    const formElements = Array.from(
      form.querySelectorAll(
        [
          `input[data-analytics-action="${sanitizedAction}"]`,
          `select[data-analytics-action="${sanitizedAction}"]`,
          `textarea[data-analytics-action="${sanitizedAction}"]`,
        ].join(', '),
      ),
    );

    // Group elements by their name attribute
    const namespaces = formElements.reduce((acc, el) => {
      if (!acc[el.name]) acc[el.name] = [];
      acc[el.name].push(el);
      return acc;
    }, {});

    // For each group, check if the field is filled
    return Object.values(namespaces).every((elements) => {
      const first = elements[0];
      if (first.type === 'checkbox' || first.type === 'radio') {
        // At least one checked for this name
        return elements.some((el) => el.checked && el.value !== '');
      }
      // For other fields, check if value is non-empty
      return first.value && first.value.trim().length > 0;
    });
  }

  /**
   * Track a field change event using the trackEvent function.
   *
   * @param {string} category
   *   The category to track (from data-analytics-category attribute).
   * @param {string} action
   *   The action to track (from data-analytics-action attribute).
   * @param {string} name
   *   Optional event name.
   */
  function trackFormEvent(category, action, name = null) {
    // Track the event using Matomo if available.
    if (typeof window.Matomo === 'object') {
      const tracker = window.Matomo.getTracker();
      if (tracker) {
        tracker.trackEvent(category, action, name);
      }
    }
  }
})(Drupal, drupalSettings);
