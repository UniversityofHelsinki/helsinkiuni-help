# UniHelp Webform

## Overview

The UniHelp Webform module extends Drupal's Webform functionality by integrating with Efecte, a service management platform. It enables the submission of webform data directly to Efecte through custom Webform handler.

## Features

- Webform handler for Efecte service request integration
  - Environment-based handler configuration 
  - Support group mapping configuration
  - File attachment support
  - Comprehensive error handling and logging
- Analytics tracking utility for webform field interactions
  - Fine-grained field-level tracking control
  - Integration with Matomo analytics
  - AJAX-compatible form monitoring

## Translation

The module includes built-in support for multiple languages with translation files for Finnish and Swedish. All user-facing strings in the module are translatable.

### Available Languages

- **Finnish (fi)**: Complete translation for Finnish users
- **Swedish (sv)**: Complete translation for Swedish users
- **English (en)**: Default language (source strings)

### Translation Files

Translation files are located in the `translations/` directory:
- `translations/fi.po` - Finnish translations
- `translations/sv.po` - Swedish translations

### Importing Translations

After installing the module or updating translation files, import the translations using Drush:

```bash
# Import Finnish translations
ddev drush locale-import fi modules/custom/unihelp_webform/translations/fi.po --type=customized --override=all

# Import Swedish translations
ddev drush locale-import sv modules/custom/unihelp_webform/translations/sv.po --type=customized --override=all

# Clear cache after importing
ddev drush cr
```

### Managing Translations

```bash
# Check translation status
ddev drush locale-check

# Update all translations from available translation files
ddev drush locale-update

# View translation statistics
ddev drush locale-export fi --types=customized
```

### Translation Coverage

The translations cover:
- Webform handler configuration interface
- Validation error messages
- User feedback messages (success/error)
- Environment warning messages
- Admin interface labels and descriptions

### Updating Translations

When adding new translatable strings to the module:

1. Update the source code with `$this->t('Your new string')`
2. Add the new string to both `fi.po` and `sv.po` files
3. Re-import the updated translation files using the Drush commands above

## Local Development and Testing

### Prerequisites

- DDEV development environment
- [Mockoon](https://mockoon.com/) for API mocking

### Setting up Mockoon for Local Testing

1. **Install Mockoon**
   ```bash
   # macOS using Homebrew
   brew install --cask mockoon
   ```

   Or download from https://mockoon.com/download/

2. **Create a new Mockoon environment**
   - Open Mockoon
   - Create a new environment
   - Set the port to `3001`
     - **Note (Linux):** You may need to open port 3001 in your firewall (e.g., run `sudo ufw allow 3001`)
   - Set the hostname to `localhost`

3. **Configure the Efecte API endpoint**
   
   Create a route for the ticket submission:
   
   **Route Configuration:**
   - **Method:** `POST`
   - **Endpoint:** `/ticket/post`
   - **Status:** `200`
   - **Headers:**
     ```
     Content-Type: application/json
     ```
   
   **Response Body (Success):**
   ```json
   {
     "status": "success",
     "efecteId": "TKT-{{faker 'number.int' min=00000000 max=99999999}}"
   }
   ```

4. **Start the Mockoon server**
   - Click the play button in Mockoon
   - Verify the server is running on `http://localhost:3001`

### Configuring the Local Environment

1. **Enable the local handler**
   ```bash
   # Enable the local handler
   ddev drush config:set webform.webform.service_request handlers.efecte_local.status 1 -y
   
   # Disable other handlers
   ddev drush config:set webform.webform.service_request handlers.efecte_prod.status 0 -y
   ddev drush config:set webform.webform.service_request handlers.efecte_test.status 0 -y
   
   # Clear cache
   ddev drush cr
   ```

### Testing the Webform

1. **Access the webform**
   - Log in to Drupal as admin
   - Navigate to `/form/service-request/test` on your local site to test form with pre-filled values (reload page if first field is not pre-filled with "No")

2. **Test different user scenarios**

   **Test Case 1: General Applicant**
   - Select "No" for University credentials
   - Role: "Applicant: I have submitted an application"
   - Programme: select any except "Doctoral programme" or "International Master's Programme"
   - Complete and submit

   **Test Case 2: Doctoral Programme Applicant**
   - Select "No" for University credentials
   - Role: "Applicant: I have submitted an application"
   - Programme: "Doctoral programme"
   - Complete and submit

   **Test Case 3: International Master Applicant**
   - Select "No" for University credentials
   - Role: "Applicant: I am planning to apply"
   - Programme: "International Master's Programme"
   - Complete and submit

   **Test Case 4 Open University Student**
   - Select "No" for University credentials
   - Role: "Open University student"
   - Complete and submit

   **Test Case 5: Other**
   - Select "No" for University credentials
   - Role: "Other"
   - Complete and submit

   **Test Case 6: Multiple attachment**
   - Select "No" for University credentials
   - Upload more than one attachment files
   - Complete and submit

3. **Verify the API calls**
   - Check Mockoon logs to see incoming requests
   - Verify the request payload contains correct data: pay attention to the correct support group and unit IDs with different test scenarios
   - Form submission with multiple attachment files creates one request per attachment with same `onifyId` in each request's payload

4. **Check Drupal logs**
   ```bash
   # View webform-related logs
   ddev drush watchdog:show --type=unihelp_webform
   ```

### Testing Error Scenarios

1. **Test connection errors**
   - Stop the Mockoon server
   - Submit a form
   - Check that error is logged and handled gracefully

2. **Test API errors**
   - Configure Mockoon to return 500 errors
   - Submit a form
   - Verify error handling

3. **Test wrong environment handler**
   - Enable the production handler in local environment:
     ```bash
     ddev drush config:set webform.webform.service_request handlers.efecte_prod.status 1 -y
     ```
   - Try to access the webform
   - Should see: "This form is disabled because the production handler is enabled in a non-production environment."

## Analytics Utility

The module includes a JavaScript library for tracking user interactions with webform fields. This enables detailed analytics on how users interact with forms for optimization and conversion analysis.

### Features

- **Event delegation**: Uses form-level event listeners for efficient tracking
- **Selective tracking**: Only tracks fields explicitly marked for analytics
- **Grouped field tracking**: Tracks completion of field groups with same action name
- **Privacy protection**: Only tracks predefined values or generic "field filled" indicators
- **AJAX compatibility**: Works with dynamic webforms that show/hide fields
- **Matomo integration**: Built-in support for Matomo analytics tracking
- **Duplicate prevention**: Prevents multiple event listeners on the same form

### Setup

#### 1. Enable Analytics on a Webform

1. Navigate to **Structure > Webforms** (`/admin/structure/webform`)
2. Find your webform and click **Settings**
3. Go to **Form** tab (`/admin/structure/webform/manage/[webform_id]/settings/form`)
4. Scroll down to **Form attributes** section
5. Add the following attributes:
   - **Attribute name**: `data-analytics-category` (required to enable analytics)
   - **Attribute value**: Category name for analytics (e.g., "Contact Form") or leave empty for default "Webform"
   - **Attribute name**: `data-analytics-identifier-field` (optional, for grouped actions)
   - **Attribute value**: Field name to use as identifier for grouped events (e.g., "category")

#### 2. Mark Fields for Tracking

For each form element you want to track:

1. Navigate to **Structure > Webforms** (`/admin/structure/webform`)
2. Find your webform and click **Build**
3. Click on the field you want to track
4. Click **Edit**
5. Go to **Advanced** tab
6. Scroll down to **Element custom attributes** section
7. Add the following attribute:
   - **Attribute name**: `data-analytics-action`
   - **Attribute value**: The action name you want to track (e.g., "Personal Info Completed")

### How It Works

#### Single Field Actions
- When a field has a unique `data-analytics-action` value (only one field uses that action name)
- Event is tracked immediately when the field value changes
- Uses the actual field value for predefined fields (select, radio, checkbox)
- Uses "`field name` filled" for free-text fields to protect privacy

#### Grouped Field Actions
- When multiple fields share the same `data-analytics-action` value
- Event is only tracked when **all fields** in the group have been filled
- Uses the value from the `data-analytics-identifier-field` as the event name
- Provides completion milestone tracking for related field groups

### Analytics Events

Events are tracked with the following structure, e.g.:

```javascript
trackEvent("Unihelp_ServiceRequest", "Step 1: Yes/no");
trackEvent("Unihelp_ServiceRequest", "Step 2: Form type", "applicant_applied");
trackEvent("Unihelp_ServiceRequest", "Step 3: Contact information filled", "other");
```
