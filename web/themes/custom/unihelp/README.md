# UniHelp Theme Development

> This theme uses the [University of Helsinki Design System](https://designsystem.helsinki.fi/2de013a32/p/910b8c-university-of-helsinki-design-system) for components and styles.

## Project Structure

```code
unihelp/
├── dist/                # Compiled assets (CSS, JS, fonts, images)
├── fonts/               # Custom and design system fonts
├── images/              # Theme images
├── src/
│   ├── js/              # JavaScript entry points (main.js, init-components.js)
│   └── scss/            # SCSS source files
│       ├── base/        # Base styles (e.g., _main.scss, _colors.scss, _headings.scss)
│       ├── content/     # Content-specific styles
│       ├── form/        # Form styles
│       ├── mixins/      # Sass mixins
│       ├── navigation/  # Navigation styles
│       └── styles.scss  # Main SCSS entry file
├── templates/           # Twig templates for blocks, content, layout, navigation
├── unihelp.breakpoints.yml
├── unihelp.info.yml
├── unihelp.libraries.yml
├── unihelp.theme        # PHP theme file
├── webpack.config.js    # Webpack build configuration
├── package.json         # Node.js dependencies and scripts
```

## Development Workflow

1. **Install dependencies:**

    ```bash
    npm install
    ```

2. **Start development mode:**

    ```bash
    npm run dev
    ```

    - Watches SCSS and JS files for changes and recompiles assets automatically.

3. **Production build:**

    ```bash
    npm run build
    ```

    - Compiles and minifies all assets for deployment.

## Key Notes

- All style changes should be made in the `src/scss` folder.
- Compiled assets in `dist/` are not tracked in git to avoid conflicts.
- Twig templates are in the `templates/` folder and use the design system components.
- Webpack handles asset compilation and bundling.
- Remember to update translations files in `translations` directory when adding translatable strings to theme. Translations can be imported with drush commands e.g.:

    ```bash
    drush locale-import fi themes/custom/unihelp/translations/fi.po --type=customized --override=all
    drush locale-import sv themes/custom/unihelp/translations/sv.po --type=customized --override=all
    ```

## Useful References

- [Design System Documentation](https://designsystem.helsinki.fi/2de013a32/p/910b8c-university-of-helsinki-design-system)
- [Drupal Theme Development](https://www.drupal.org/docs/theming-drupal)
