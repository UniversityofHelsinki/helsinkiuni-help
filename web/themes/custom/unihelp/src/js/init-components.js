// Initial setup for UH Design System components, check: https://designsystem.helsinki.fi/2de013a32/p/78132e-usage-in-drupal

import { defineCustomElements } from '@uh-design-system/component-library/dist/loader/index.js';

document.addEventListener('DOMContentLoaded', () => {
  if (typeof defineCustomElements === 'function') {
    defineCustomElements(window, {
      resourcesUrl: '../node_modules/@uh-design-system/component-library/dist/',
    });
  }
});
