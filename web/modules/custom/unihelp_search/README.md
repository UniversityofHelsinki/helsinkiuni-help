# UniHelp Search Module

This module provides backend-related logic for the React-based search implementation.

---

## Main features

- Search block that renders a container for the React app.
- React frontend (bundled in the theme) for the search functionalities.
- University of Helsinki design system is utilised for React components.

---

## Architecture

### Backend (Drupal)

- The module registers a **search block** that outputs a placeholder element for React to mount. Drupal configurations can be passed via `drupalSettings`.
- A **SearchController** provides a route (`/api/search/{index}`) which queries Elasticsearch (ES Helper).
  - This will later be deprecated in favor of a node-based search proxy.

### Frontend (React)

React part of the application is located in the **unihelp** theme. The application aims to use ds-components whenever possible.

Design system package is defined as a unihelp library and initialised in `init-components.js`. The library is added as a dependency for the search-app.
Web components can be used directly in JSX. See [Design System](https://designsystem.helsinki.fi/) documentation for information about usage, available components and properties.

Key app components:

| Component                     | Responsibility                                     |
|-------------------------------|----------------------------------------------------|
| `index.js`                    | Mount app to Drupal template, determine langcode   |
| `Search.js`                   | Manages search state, queries API, handles paging  |
| `components/SearchField.js`   | Input field and submit handler                     |
| `components/SearchResults.js` | Displays search results and count                  |
| `components/ResultCard.js`    | Renders a single result as a card component        |


**File structure:**

```
unihelp/
  src/
    js/
      search/
        components/
          ResultCard.js
          SearchField.js
          SearchResults.js
        index.js
        Search.js
        ...
```

---

## Translations

- Frontend strings are localized using `Drupal.t()` with search context.
- Translation strings are combined in i18n file inside theme (`unihelp/src/js/i18n/index.js`).

Search query language is based on current HTML `lang` attribute if available. `drupalSettings` also contain a current page langcode variable that is passed through the block. Results are queried with a langcode wildcard (e.g. `*_fi`) from all available indices.

---

## Developer Notes

- React frontend is implemented in the **theme**, not in this module. This is due to the fact that Design System is already initialised in theme which makes the components available for the search app as well. Design system lazy-loads components when needed and separating React app build to the module folder caused issues with file locations in early development.

---

## Links

- UH Design System: https://designsystem.helsinki.fi/
- Base for React implementation: [wunderio/drupal_react_app](https://github.com/wunderio/drupal_react_app)

---

## Future Improvements

- Filters
- AI summary
