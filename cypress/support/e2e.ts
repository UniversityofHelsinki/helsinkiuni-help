// Cypress E2E support file for UniHelp project
// This file is processed and loaded automatically before test files

import './commands';

// Global configuration
Cypress.on('uncaught:exception', (err, runnable) => {
  // Prevent Cypress from failing on uncaught exceptions
  // that might come from the application under test
  console.log('Uncaught exception:', err.message);
  return false;
});

// Add any global before/after hooks here if needed
beforeEach(() => {
  // Clear any previous state before each test
  cy.clearCookies();
  cy.clearLocalStorage();
});
