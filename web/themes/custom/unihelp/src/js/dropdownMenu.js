/**
 * Initializes dropdown functionality for elements with .js-dropdown class.
 * Handles opening/closing, accessibility, and focus management.
 * Ensures only one dropdown is open at a time.
 *
 * @param {HTMLElement} context - The DOM context to search for dropdowns (default: document).
 */
export default function initDropdown(context = document) {
  // Select all dropdown containers within the provided context
  const dropdownSelector = '.js-dropdown';
  const dropdowns = context.querySelectorAll(dropdownSelector);

  // Helper to close all dropdowns except the one passed
  function closeAllDropdowns(exceptDropdown = null) {
    dropdowns.forEach((dropdown) => {
      if (
        dropdown !== exceptDropdown &&
        dropdown.classList.contains('is-open')
      ) {
        const toggle = dropdown.querySelector('.js-dropdown-toggle');
        const list = dropdown.querySelector('.js-dropdown-list');
        const focusableSelectors = 'a, button, input, [tabindex], ds-link';
        const getFocusable = () => list.querySelectorAll(focusableSelectors);
        dropdown.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        list.setAttribute('aria-hidden', 'true');
        getFocusable().forEach((el) => el.setAttribute('tabindex', '-1'));
      }
    });
  }

  dropdowns.forEach((dropdown) => {
    // Get the toggle button and dropdown list elements
    const toggle = dropdown.querySelector('.js-dropdown-toggle');
    const list = dropdown.querySelector('.js-dropdown-list');
    if (!toggle || !list) return;

    // Get all focusable elements inside the dropdown list
    const focusableSelectors = 'a, button, input, [tabindex], ds-link';
    const getFocusable = () => list.querySelectorAll(focusableSelectors);

    /**
     * Closes the dropdown:
     * - Removes open class
     * - Updates ARIA attributes
     * - Makes dropdown items unfocusable
     */
    function closeDropdown() {
      dropdown.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
      list.setAttribute('aria-hidden', 'true');
      getFocusable().forEach((el) => el.setAttribute('tabindex', '-1'));
    }

    /**
     * Opens the dropdown:
     * - Adds open class
     * - Updates ARIA attributes
     * - Makes dropdown items focusable
     */
    function openDropdown() {
      closeAllDropdowns(dropdown);
      dropdown.classList.add('is-open');
      toggle.setAttribute('aria-expanded', 'true');
      list.setAttribute('aria-hidden', 'false');
      getFocusable().forEach((el) => el.removeAttribute('tabindex'));
    }

    // Toggle dropdown open/close on button click
    toggle.addEventListener('click', (e) => {
      e.stopPropagation();
      if (dropdown.classList.contains('is-open')) {
        closeDropdown();
      } else {
        openDropdown();
      }
    });

    // Close dropdown on Escape key press
    toggle.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closeDropdown();
        toggle.focus();
      }
    });

    // Close dropdown when clicking outside of it
    context.addEventListener('click', (e) => {
      if (
        dropdown.classList.contains('is-open') &&
        !dropdown.contains(e.target)
      ) {
        closeDropdown();
      }
    });

    // Initialize dropdown as closed
    closeDropdown();
  });
}
