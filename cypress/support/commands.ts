// Custom Cypress commands for UniHelp testing

// Add custom commands here as needed during development
// Example:
// Cypress.Commands.add('login', (username: string, password: string) => {
//   cy.visit('/user/login');
//   cy.get('#edit-name').type(username);
//   cy.get('#edit-pass').type(password);
//   cy.get('#edit-submit').click();
// });

// For now, we'll keep this minimal and add commands as needed

declare global {
  namespace Cypress {
    interface Chainable {
      mockMatomo(): Chainable<void>
      getMatomoEvents(): Chainable<any[]>
    }
  }
}

Cypress.Commands.add('mockMatomo', () => {
  cy.window().then((win) => {
    (win as any).matomoEvents = [];
    (win as any).Matomo = {
      getTracker: () => ({
        trackEvent: (category: string, action: string, name: string) => {
          (win as any).matomoEvents.push({ category, action, name });
          console.log('Matomo event tracked:', { category, action, name });
        }
      })
    };
  });
});

Cypress.Commands.add('getMatomoEvents', () => {
  return cy.window().then((win) => (win as any).matomoEvents || []);
});

export {};
