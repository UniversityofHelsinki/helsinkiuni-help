# UniHelp Giosg

## Overview

This module integrates the Giosg chat widget into the UniHelp site, providing live chat functionality for site visitors.

## Features

- Automatically loads the Giosg chat widget on all non-administrative pages
- Excludes the widget from administrative interfaces to avoid interfering with content management
- Follows Drupal 11 best practices and security guidelines

## Installation

1. Enable the module using Drush:

   ```
   ddev drush en unihelp_giosg -y
   ```

2. Clear the cache:
   ```
   ddev drush cr
   ```

## Configuration

The Giosg widget ID is currently hardcoded in the JavaScript file (`js/giosg-widget.js`). If you need to change the widget ID:

1. Edit `web/modules/custom/unihelp_giosg/js/giosg-widget.js`
2. Replace the widget ID in the last line of the script
3. Clear the Drupal cache

Current widget ID: `b624b636-40b7-11e9-8d7e-0242ac110012`

## Technical Details

- **Module Name**: unihelp_giosg
- **Package**: Unihelp
- **Drupal Version**: 10.x || 11.x
- **Implementation**: Uses `hook_page_attachments()` to attach the JavaScript library
- **Admin Detection**: Uses the `router.admin_context` service to exclude administrative pages

## Security

- The JavaScript is loaded asynchronously to avoid blocking page rendering
- The script is placed in the footer for better performance
- The module uses Drupal's library system for proper asset management
- No inline JavaScript is used; all code is in external files

## Uninstallation

To remove the module:

```
ddev drush pmu unihelp_giosg -y
ddev drush cr
```

## Testing

The module includes comprehensive automated tests. See `TESTING.md` for detailed testing documentation.

### Quick Test Commands

```bash
# Run all tests (currently only Kernel tests implemented)
ddev exec phpunit --group unihelp_giosg

# Or directly asking to run only kernel tests
ddev exec phpunit web/modules/custom/unihelp_giosg/tests/src/Kernel
```

## Support

For issues or questions related to the Giosg service itself, contact Giosg support at https://www.giosg.com/support
