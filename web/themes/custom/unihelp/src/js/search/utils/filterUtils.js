/**
 * Check if two filter objects are equal.
 *
 * @param {Object} a - The first filter object to compare.
 * @param {Object} b - The second filter object to compare.
 * @return {boolean} True if the filter objects are equal, false otherwise.
 */
export function areFiltersEqual(a, b) {
  const aKeys = Object.keys(a || {});
  const bKeys = Object.keys(b || {});
  if (aKeys.length !== bKeys.length) return false;
  return aKeys.every(
    (key) =>
      Array.isArray(a[key]) &&
      Array.isArray(b[key]) &&
      a[key].length === b[key].length &&
      a[key].every((v, i) => v === b[key][i]),
  );
}

/**
 * Check if a filter object is empty (i.e., all arrays are empty).
 *
 * @param {Object} obj - The filter object to check.
 * @return {boolean} True if the filter object is empty, false otherwise.
 */
export function isEmpty(obj) {
  return (
    !obj ||
    Object.values(obj).every((arr) =>
      Array.isArray(arr) ? arr.length === 0 : true,
    )
  );
}

/**
 * Check if a filter object has any non-empty arrays.
 *
 * @param {Object} obj - The filter object to check.
 * @return {boolean} True if the filter object has any non-empty arrays, false otherwise.
 */
export function hasValues(obj) {
  return (
    obj &&
    Object.values(obj).some((arr) => Array.isArray(arr) && arr.length > 0)
  );
}

/**
 * Clear all filters in the filter options object.
 *
 * @param {Object} filterOptions - The filter options object to clear.
 * @return {Object} A new filter options object with all arrays cleared.
 */
export function clearFilters(filterOptions) {
  const cleared = {};
  Object.keys(filterOptions).forEach((key) => {
    cleared[key] = [];
  });
  return cleared;
}

/**
 * Focuses the first focusable element from a list of refs or selectors.
 * Tries .focus() or .setFocus() for custom elements (e.g. Stencil).
 *
 * @param {Array} targets - Array of refs or CSS selectors (in order of priority)
 */
export function focusFirstElement(targets) {
  targets.some((target) => {
    // If it's a ref object
    if (
      target &&
      typeof target === 'object' &&
      'current' in target &&
      target.current
    ) {
      if (typeof target.current.setFocus === 'function') {
        target.current.setFocus();
        return true;
      }
      if (typeof target.current.focus === 'function') {
        target.current.focus();
        return true;
      }
    }
    // If it's a selector string
    if (typeof target === 'string') {
      const el = document.querySelector(target);
      if (el) {
        const tag = el.tagName.toLowerCase();
        const isCustomElement = tag.includes('-');
        if (typeof el.setFocus === 'function') {
          el.setFocus();
          return true;
        }
        const nativelyFocusable =
          el.tabIndex >= 0 ||
          ['a', 'button', 'input', 'select', 'textarea'].includes(tag);
        if (
          !isCustomElement &&
          nativelyFocusable &&
          typeof el.focus === 'function'
        ) {
          el.focus();
          return true;
        }
      }
    }
    return false;
  });
}
