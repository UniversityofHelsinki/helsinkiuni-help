# Testing Documentation for UniHelp Webform Module

## Overview

This document describes the automated tests for the `unihelp_webform` module and how to run them.

## Test Coverage

The module includes comprehensive test coverage using unit tests:

### Unit Tests

#### `EfecteClientTest`

**Location**: `tests/src/Unit/EfecteClientTest.php`

**Purpose**: Tests the Efecte API client functionality in isolation.

**Test Cases**:

- ✅ Successful ticket creation with efecteId
- ✅ Failed ticket creation with error status
- ✅ HTTP exception handling (500 errors, network issues)
- ✅ Successful response without efecteId (logs warning)

**What it Tests**:

- API request/response handling
- Error handling and logging
- HTTP client integration
- JSON response parsing

#### `EfecteServiceRequestWebformHandlerTest`

**Location**: `tests/src/Unit/EfecteServiceRequestWebformHandlerTest.php`

**Purpose**: Tests the webform handler logic for condition evaluation and support group mapping.

**Test Cases**:

- ✅ Simple field condition matching
- ✅ Multiple field AND logic
- ✅ OR condition evaluation
- ✅ Support group ID resolution
- ✅ Edge cases (empty conditions, no matches)

**What it Tests**:

- Condition evaluation logic
- Support group mapping resolution
- YAML configuration processing
- Field value matching

## Running the Tests

### Prerequisites

Ensure your development environment is set up:

```bash
# Start your development environment
ddev start

# Install dependencies (if not already done)
ddev composer install

# Run database updates (if necessary) and import configuration
ddev drush updb -y
ddev drush cim -y
```

### Run All Tests

Run all tests for the module:

```bash
# Using DDEV
ddev exec phpunit --group unihelp_webform

# Or from vendor/bin
ddev exec ./vendor/bin/phpunit web/modules/custom/unihelp_webform/tests
```

### Run Specific Test Types

```bash
# Run only unit tests
ddev exec phpunit --testsuite unit web/modules/custom/unihelp_webform/tests

# Run specific test class
ddev exec phpunit web/modules/custom/unihelp_webform/tests/src/Unit/EfecteClientTest.php
```

### Run Specific Test Methods

```bash
# Run a specific test method
ddev exec phpunit --filter testPostTicketSuccess web/modules/custom/unihelp_webform/tests/src/Unit/EfecteClientTest.php

# Run tests matching a pattern
ddev exec phpunit --filter "condition" web/modules/custom/unihelp_webform/tests
```

## Test Results Interpretation

### Successful Test Run

```
PHPUnit 9.x.x by Sebastian Bergmann and contributors.

Testing
...............                                            15 / 15 (100%)

Time: 00:03.456, Memory: 64.00 MB

OK (15 tests, 45 assertions)
```

### Failed Test Example

```
PHPUnit 9.x.x by Sebastian Bergmann and contributors.

Testing
..F............                                            15 / 15 (100%)

Time: 00:03.456, Memory: 64.00 MB

FAILURES!
Tests: 15, Assertions: 44, Failures: 1.

1) Drupal\Tests\unihelp_webform\Unit\EfecteClientTest::testPostTicketSuccess
Failed asserting that false matches expected true.
```

## Test Maintenance

### Adding New Tests

1. Follow existing test patterns in the module
2. Use descriptive test method names starting with `test`
3. Include comprehensive docblocks
4. Group related assertions
5. Use data providers for testing multiple scenarios

### Updating Tests

When modifying the module functionality:

1. Update corresponding tests first (TDD approach)
2. Ensure all tests pass after changes
3. Add new tests for new features
4. Update this documentation if test commands change

## Best Practices

1. **Run tests before committing**: Always run the test suite before pushing changes
2. **Write tests for bugs**: When fixing a bug, write a test that reproduces it first
3. **Keep tests focused**: Test one concept per test method
4. **Isolate tests**: Each test should be independent and not rely on other tests
5. **Clear naming**: Use descriptive test names that explain what is being tested

## Resources

- [Drupal PHPUnit documentation](https://www.drupal.org/docs/automated-testing/phpunit-in-drupal)
- [PHPUnit documentation](https://phpunit.de/documentation.html)
- [Drupal Testing Best Practices](https://www.drupal.org/docs/automated-testing/testing-best-practices)

## Quick Reference

```bash
# Most common commands
ddev exec phpunit --group unihelp_webform                   # Run all tests
ddev exec phpunit --group unihelp_webform --testsuite unit  # Run specific test suite
ddev exec phpunit --filter testName                         # Run specific test
ddev drush cr                                               # Clear cache if needed
```
