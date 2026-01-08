// E2E-ID-001: Homepage and Search Form Verification
// Purpose: Verify homepage loads correctly with search functionality
import 'cypress-axe';
import { terminalLog } from '../support/axe-log';

describe('Homepage and Search Form', () => {
  it('should load homepage with UniHelp title', () => {
    // Given: User navigates to the homepage
    cy.visit('/');

    // When: Page loads completely
    cy.get('body').should('be.visible');

    // Then: Page title contains "UniHelp"
    cy.title().should('contain', 'UniHelp');
  });

  it('should see search form on the homepage', () => {
    // Given: User navigates to the homepage
    cy.visit('/');

    // And: Search form with id "unihelp-search" is present
    cy.get('#block-unihelp-search').should('exist').and('be.visible');

    // And: Search input field is visible and functional
    cy.get('#block-unihelp-search ds-text-input[ds-type="search"]')
      .should('be.visible')
      .and('not.be.disabled');

    // And: Search submit button is present in the form
    cy.get('#block-unihelp-search ds-button[ds-type="submit"]')
      .should('exist')
      .and('be.visible')
      .and('not.be.disabled');
  });

  it('should allow typing in the search input field', () => {
    cy.visit('/');

    // Test that the search input accepts text input
    cy.get('#block-unihelp-search input[type="text"], #block-unihelp-search input[type="search"]')
      .type('test search query')
      .should('have.value', 'test search query');
  });

  it('should have proper form structure', () => {
    cy.visit('/');

    // Verify the form element structure
    cy.get('#block-unihelp-search')
      .should('be.visible')
      .within(() => {
        // Should contain an input field
        cy.get('input').should('exist');

        // Should contain a submit button
        cy.get('button[type="submit"], input[type="submit"]').should('exist');
      });
  });
});

describe('Homepage Accessibility', () => {
  it('has no detectable accessibility violations on load', () => {
    cy.visit('/');
    cy.injectAxe();
    cy.checkA11y(undefined, undefined, terminalLog);
  });
});
