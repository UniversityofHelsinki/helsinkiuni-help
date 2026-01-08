export function terminalLog(violations: any[]) {
  cy.task(
    'log',
    `${violations.length} accessibility violation${violations.length === 1 ? '' : 's'} detected`
  );
  const violationData = violations.map(({ id, impact, description, nodes }) => ({
    id,
    impact,
    description,
    nodes: nodes.length,
    selectors: nodes.map((node: any) => node.target).flat().join(', ')
  }));

  cy.task('table', violationData);

  // Log selectors for each violation
  violations.forEach((violation) => {
    violation.nodes.forEach((node: any) => {
      cy.task('log', `Selector: ${node.target.join(', ')}`);
    });
  });
}
