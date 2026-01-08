# UniHelp Testing Plan - Streamlined Approach

## Overview

This document outlines a focused testing strategy for the UniHelp project during active development. The approach includes minimal, essential test scenarios that provide a solid foundation for developers while avoiding over-engineering during the construction phase.

## Test Structure

### PHPUnit Unit Tests (Pure Logic)

Focus: Testing individual plugins and data processing components in isolation.

### PHPUnit Kernel Tests (Drupal Integration)

Focus: Testing Drupal core API integration with minimal dependencies for fast execution.

### Cypress E2E Tests (User Workflows)

Focus: Verifying the frontend interface and core user interactions.

---

## PHPUnit Unit Test Scenarios

### File Structure

```
web/modules/custom/unihelp_data_pipelines/tests/src/Unit/Plugin/DatasetTransform/
└── ExtractArrayValueTest.php
```

### UNIT-ID-001

**ID:** UNIT-ID-001
**Title:** ExtractArrayValue Transform Plugin
**Layer:** Unit
**Purpose:** Test array value extraction from nested data structures
**Preconditions/Fixtures:** Mock DatasetData records with nested arrays
**Steps (Given/When/Then):**

- Given: DatasetData record with field containing array `['title' => 'Test', 'body' => 'Content']`
- When: ExtractArrayValue plugin configured with field='title' processes the record
- Then: Field value becomes 'Test' instead of the full array
- And: Missing fields or non-array values are handled gracefully

**Expected Results:** Correct array value extraction and error handling
**Notes/Mocks:** Mock DatasetData objects with various data structures

---

## PHPUnit Kernel Test Scenarios

### File Structure

```
web/modules/custom/unihelp_data_pipelines/tests/src/Kernel/
└── QueueApiKernelTest.php
```

### KERNEL-ID-001

**ID:** KERNEL-ID-001
**Title:** Queue API Integration
**Layer:** Kernel
**Purpose:** Demonstrate Drupal Queue API usage (enqueue/claim/delete operations)
**Preconditions/Fixtures:** Minimal kernel setup with system module only
**Steps (Given/When/Then):**

- Given: Queue factory service and demo queue instance
- When: Enqueue multiple items with different data
- Then: Items can be claimed for processing in correct order
- And: Processed items can be deleted from queue
- And: Queue becomes empty after all items processed

**Expected Results:** Queue API operations work correctly with proper item lifecycle
**Notes/Mocks:** No mocks required - uses real Drupal queue system

---

## Cypress E2E Test Scenarios

### File Structure

```
cypress/
├── e2e/
│   └── homepage.cy.ts
├── fixtures/
├── support/
└── cypress.config.ts
```

### E2E-ID-001

**ID:** E2E-ID-001
**Title:** Homepage and Search Form Verification
**Layer:** E2E
**Purpose:** Verify homepage loads correctly with search functionality
**Preconditions/Fixtures:** Clean Drupal installation with UniHelp theme
**Steps (Given/When/Then):**

- Given: User navigates to the homepage
- When: Page loads completely
- Then: Page title contains "UniHelp"
- And: Search form with id "unihelp-search" is present
- And: Search input field is visible and functional
- And: Search submit button is present in the form

**Expected Results:** Homepage loads with proper branding and search interface
**Notes/Mocks:** None required - tests actual frontend

---

## Fixture Plan

### Fixture Files and Contents

**PHP Unit Test Fixtures**

- `fixtures/dataset_data_samples.json` - Mock DatasetData objects with various array structures

**Drupal Kernel Test Fixtures**

- `fixtures/studies_helsinki_api_response.json` - Mock JSON API response from studies.helsinki.fi
- `fixtures/elasticsearch_responses.json` - Mock Elasticsearch indexing responses

**Cypress E2E Fixtures**

- No fixtures required - tests actual frontend functionality

---

## Traceability Matrix

| Requirement              | UNIT Tests  | KERNEL Tests  | E2E Tests  |
| ------------------------ | ----------- | ------------- | ---------- |
| Array value extraction   | UNIT-ID-001 | -             | -          |
| Data pipeline processing | UNIT-ID-001 | -             | -          |
| Queue API integration    | -           | KERNEL-ID-001 | -          |
| Homepage functionality   | -           | -             | E2E-ID-001 |
| Search form interface    | -           | -             | E2E-ID-001 |

---

## Mocks and Fakes Required

### Unit Test Mocks

- **DatasetData Objects**: Mock data structures with various array configurations

### Kernel Test Fakes

- **Queue Factory**: Real Drupal queue system (no mocks needed)
- **Container Services**: Real Drupal service container

### E2E Test Stubs

- No mocks required - tests actual frontend functionality

---

## Next Steps Checklist

1. **Setup Infrastructure**

   - [ ] Add Cypress to package.json dependencies
   - [ ] Configure cypress.config.ts with base URL and viewport
   - [ ] Create cypress directory structure
   - [ ] Update phpunit.xml to include custom module test paths

2. **Implement Test Stubs**

   - [ ] Create ExtractArrayValue unit test
   - [x] Create Queue API kernel test example
   - [ ] Create homepage E2E test
   - [ ] Add necessary fixture files

3. **Configure CI/CD**

   - [ ] Add PHPUnit test execution to CircleCI config
   - [ ] Configure Cypress test execution
   - [ ] Set up test result reporting

4. **Documentation**
   - [ ] Create testing README with execution instructions
   - [ ] Document fixture management
   - [ ] Add troubleshooting guide

This streamlined approach provides essential test coverage while remaining flexible during active development. Additional test scenarios can be added as functionality stabilizes.
