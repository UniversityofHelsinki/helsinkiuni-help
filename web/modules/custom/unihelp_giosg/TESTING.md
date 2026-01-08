# Testing Documentation for UniHelp Giosg Module

## Overview

This document describes the automated tests for the `unihelp_giosg` module and how to run them.

## Test Coverage

The module includes comprehensive test coverage using kernel tests:

### Kernel Tests (`GiosgAttachmentTest`)

**Location**: `tests/src/Kernel/GiosgAttachmentTest.php`

**Purpose**: Tests the core logic of the module using Drupal's kernel testing framework.

**Test Cases**:

- ✅ Library is attached on non-admin pages
- ✅ Library is NOT attached on admin pages
- ✅ Library definition exists and is valid
- ✅ Multiple attachment calls work correctly
- ✅ Existing page attachments are preserved

**What it Tests**:

- Hook implementation (`hook_page_attachments`)
- Admin context detection
- Library attachment logic
- Service integration

## Running the Tests

### Prerequisites

Ensure your development environment is set up:

```bash
# Start your development environment
ddev start

# Install dependencies (if not already done)
ddev composer install

# Enable the module
ddev drush en unihelp_giosg -y
```

### Run All Tests

Run all tests for the module:

```bash
# Using DDEV
ddev exec phpunit --group unihelp_giosg

# Or from vendor/bin
ddev exec ./vendor/bin/phpunit web/modules/custom/unihelp_giosg/tests
```

### Run Specific Test Class

```bash
ddev exec phpunit web/modules/custom/unihelp_giosg/tests/src/Kernel/GiosgAttachmentTest.php
```

### Run Specific Test Methods

```bash
# Run a specific test method
ddev exec phpunit --filter testLibraryAttachedOnNonAdminPages web/modules/custom/unihelp_giosg/tests/src/Kernel/GiosgAttachmentTest.php
```

## Test Results Interpretation

### Successful Test Run

```
PHPUnit 9.x.x by Sebastian Bergmann and contributors.

Testing
.....                                                       5 / 5 (100%)

Time: 00:02.123, Memory: 32.00 MB

OK (5 tests, 20 assertions)
```

### Failed Test Example

```
PHPUnit 9.x.x by Sebastian Bergmann and contributors.

Testing
.....                                                       5 / 5 (100%)

Time: 00:02.123, Memory: 32.00 MB

FAILURES!
Tests: 5, Assertions: 19, Failures: 1.
```

## Continuous Integration

These tests should be run as part of your CI/CD pipeline:

```yaml
# Example CircleCI configuration
- run:
    name: Test Giosg Module
    command: |
      ddev exec phpunit --group unihelp_giosg
```

## Common Issues and Troubleshooting

### Issue: "Call to undefined function unihelp_giosg_page_attachments"

**Solution**: Make sure the module is enabled:

```bash
ddev drush en unihelp_giosg -y
ddev drush cr
```

### Issue: "Library 'unihelp_giosg/giosg_widget' does not exist"

**Solution**: Clear cache and rebuild:

```bash
ddev drush cr
```

### Issue: Tests are slow

**Solution**:

- Use `--filter` to run specific tests during development
- Consider using faster test database (SQLite vs MySQL)
- Disable Xdebug when not generating coverage reports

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
ddev exec phpunit --group unihelp_giosg              # Run all tests
ddev exec phpunit --filter testName                   # Run specific test
ddev drush cr                                         # Clear cache if needed
```
