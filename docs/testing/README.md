# UniHelp Testing Guide - Streamlined Approach

This document provides instructions for running and maintaining the essential test suite for the UniHelp project during active development.

## Overview

The UniHelp project uses a focused testing strategy with representative tests for each layer:

- **PHPUnit Unit Test**: Tests the ExtractArrayValue transform plugin
- **PHPUnit Kernel Tests**: Example test demonstrating Queue API usage
- **Cypress E2E Test**: Tests homepage functionality and search form

## Prerequisites

### For PHPUnit Tests

- PHP 8.3+
- Drupal 11 development environment (DDEV or Lando)
- Composer dependencies installed

### For Cypress Tests

- Node.js 18+
- npm dependencies installed
- Running Drupal site accessible at configured base URL

## Installation

### Install PHP Dependencies

```bash
ddev composer install
```

### Install Node.js Dependencies

```bash
ddev npm install
```

### Install Cypress

```bash
ddev npm run cypress:install
```

## Running Tests

### All Tests

```bash
ddev npm test
```

### PHPUnit Tests Only

#### Unit Tests

```bash
ddev npm run test:unit
```

#### Kernel Tests

```bash
ddev npm run test:kernel
```

### Cypress E2E Tests

#### Run in Headless Mode

```bash
ddev npm run test:e2e
```

## Test Structure

### PHPUnit Test Files

```
web/modules/custom/unihelp_data_pipelines/tests/src/
├── Unit/Plugin/DatasetTransform/
│   └── ExtractArrayValueTest.php
└── Kernel/
    └── QueueApiKernelTest.php
```

### Cypress Test Files

```
cypress/
├── e2e/
│   └── homepage.cy.ts
├── support/
│   ├── e2e.ts
│   └── commands.ts
└── cypress.config.ts
```

## Writing Tests

### PHPUnit Guidelines

#### Unit Tests

- Test pure PHP logic without Drupal dependencies
- Use mocks for external services
- Focus on single responsibility

Example:

```php
public function testArrayValueExtraction(): void {
  // Given: DatasetData record with field containing array
  $record = new DatasetData(['content' => ['title' => 'Test', 'body' => 'Content']]);

  // When: Plugin processes the record
  $result = $this->plugin->doTransformField('content', $record);

  // Then: Field value becomes extracted value
  $this->assertEquals('Test', $result['content']);
}
```

#### Kernel Tests

- Test Drupal service integration and core APIs
- Use real database and configuration
- Minimal module dependencies for fast execution

Example (Queue API):

```php
public function testQueueEnqueueClaimDelete(): void {
  // Given: Queue factory service
  $queue_factory = $this->container->get('queue');
  $queue = $queue_factory->get('unihelp_demo_queue');

  // When: Enqueue items and process them
  $queue->createItem(['type' => 'job', 'id' => 101]);
  $item = $queue->claimItem();

  // Then: Items can be processed and removed
  $this->assertEquals(101, $item->data['id']);
  $queue->deleteItem($item);
}
```

### Cypress Guidelines

#### Test Structure

- Use descriptive test names
- Follow Given/When/Then pattern
- Test actual frontend functionality

Example:

```typescript
it('should load homepage with UniHelp branding and search form', () => {
  // Given: User navigates to the homepage
  cy.visit('/');

  // When: Page loads completely
  cy.get('body').should('be.visible');

  // Then: Page title contains "UniHelp"
  cy.title().should('contain', 'UniHelp');
});
```

## Environment Configuration

### PHPUnit Configuration

Configuration in `phpunit.xml`:

- Test suites defined for unit, kernel, functional
- Environment variables for test database

### Cypress Configuration

Configuration in `cypress.config.ts`:

- Base URL for test environment
- Viewport settings
- Basic setup without complex mocking

## Continuous Integration

### CircleCI Integration

Tests run automatically in CI pipeline:

1. PHPUnit tests run with code quality checks
2. Cypress tests run against deployed test environment

### Local CI Simulation

```bash
# Code quality
vendor/bin/phpcs
vendor/bin/phpstan analyse

# Tests
npm test

# Linting
npm run lint
```

## Troubleshooting

### Common PHPUnit Issues

#### "Class not found" errors

- Ensure autoloader is up to date: `composer dump-autoload`
- Check namespace declarations match file paths
- Verify module dependencies are installed

#### Database connection errors

- Ensure test database is configured in `phpunit.xml`
- For DDEV: use `ddev exec vendor/bin/phpunit`

### Common Cypress Issues

#### Base URL connection errors

- Verify Drupal site is running and accessible
- Check `baseUrl` in `cypress.config.ts`

#### Element not found errors

- Verify search form exists with id "unihelp-search"
- Check for timing issues - add appropriate waits

### Getting Help

1. Check test output for specific error messages
2. Verify environment setup matches requirements
3. Ensure the search form is implemented with correct markup
4. Check CI logs for additional context

## Expanding the Test Suite

As functionality stabilizes, additional tests can be added:

### Unit Tests

- Add more transform plugins
- Test data validation and normalization
- Add edge case handling

### Kernel Tests

- Test additional Drupal core APIs (Entity API, Cache API, etc.)
- Test custom service integration
- Test configuration management scenarios

### E2E Tests

- Test search functionality once implemented
- Test form submissions and results
- Test user interactions and workflows

## Maintenance

### Adding New Tests

1. Follow established patterns in existing tests
2. Update test plan documentation
3. Keep tests focused and maintainable

### Performance Monitoring

- Monitor test execution times
- Keep test suite lightweight during development
- Add comprehensive tests as features mature

This streamlined approach provides essential test coverage while remaining flexible during active development.
