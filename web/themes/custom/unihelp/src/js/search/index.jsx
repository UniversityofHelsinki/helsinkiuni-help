import React from 'react';
import ReactDOM from 'react-dom/client';
import Search from './Search';

// Render the React app into the single mount point.
const domContainer = document.getElementById('search-app');

// Get the language code from the HTML document's lang attribute with drupalSettings as fallback.
const language = document.documentElement.getAttribute('lang') || window.drupalSettings?.search?.langcode;

if (domContainer) {
  const root = ReactDOM.createRoot(domContainer);
  root.render(<Search language={language} />);
}
