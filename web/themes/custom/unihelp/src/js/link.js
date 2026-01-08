Drupal.behaviors.link = {
  attach(document) {
    // Select all anchor tags in the document with an href attribute that starts with "http"
    const links = document.querySelectorAll('a[href^="http"]');

    links.forEach((link) => {
      // Check if the link is external
      if (link.origin !== window.location.origin) {
        // Make sure it opens in a new tab
        link.target = '_blank';

        // Optional: Add rel="noopener noreferrer" for security and performance reasons
        link.rel = 'noopener noreferrer';

        // Add a external link class
        link.classList.add('link--external');
      }
    });
  },
};
