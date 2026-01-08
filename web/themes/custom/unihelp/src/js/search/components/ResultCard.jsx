import React, { useEffect, useRef } from 'react';
import PropTypes from 'prop-types';
import styled from 'styled-components';
import DOMPurify from 'dompurify';

import { search as strings } from '../../i18n';
import { trackEvent } from '../utils/analytics';
import formatDate from '../utils/formatDate';
import collapseMiddleDirs from '../utils/collapseUrl';

// Maximum length for the body content in the accordion
const MAX_BODY_LENGTH = 2000;

const ResultCardContainer = styled.li`
  background-color: var(--ds-bgColor-neutral);
  border-bottom: var(--ds-borderWidth-hairline) solid var(--ds-borderColor-light);
  margin-bottom: var(--ds-spacing-medium);

  ds-card {
    article {
      margin-bottom: 0 !important;
    }
  }

  ds-accordion {
    > div {
      border-left: var(--ds-borderWidth-hairline) solid var(--ds-borderColor-light);
      border-right: var(--ds-borderWidth-hairline) solid var(--ds-borderColor-light);
    }

    [slot="content"] {
      font-size: var(--ds-fontSize-16);

      * {
        font-size: inherit;
      }

      p {
        margin: 0 0 var(--ds-spacing-small);

        &:last-child {
          margin-bottom: 0;
        }
      }
    }
  }
`;

/**
 * Creates a text snippet from the body content for preview.
 *
 * @param {string} text - The full text content
 * @param {number} maxLength - Maximum length of the snippet (default: 150)
 * @returns {string} The truncated snippet with ellipsis if needed
 */
function createSnippet(text, maxLength = 150) {
  if (!text || typeof text !== 'string') return '';

  // Remove HTML tags and extra whitespace
  const cleanText = text
    .replace(/&nbsp;/gi, ' ')
    .replace(/<[^>]*>/g, '')
    .replace(/\s+/g, ' ')
    .trim();

  if (cleanText.length <= maxLength) return cleanText;

  // Truncate at word boundary
  const truncated = cleanText.substring(0, maxLength);
  const lastSpaceIndex = truncated.lastIndexOf(' ');

  if (lastSpaceIndex > 0) {
    return truncated.substring(0, lastSpaceIndex) + '...';
  }

  return truncated + '...';
}

/**
 * ResultCard component that renders an individual search result as a card with an accordion for details.
 * Consists of ds-card and ds-accordion Design System components.
 *
 * @param {string} id - The unique identifier of the search result
 * @param {string} title - The title of the search result
 * @param {string} body - The body/content of the search result
 * @param {string} url - The URL to link to the full content
 * @param {string} source - The source or category of the content
 * @param {string} changed - The last modified date string
 * @param {string} query - The current search query
 * @param {string} short_summary - The short summary of the search result
 */
function ResultCard({ id, title, body, url, source, changed, query, short_summary }) {
  const accordionEl = useRef(null);
  const formattedDate = formatDate(changed);
  let subtitleSource = source || '';

  if (url) {
    try {
      /**
       * Prefer the actual URL (without scheme) so users can see the exact path
       * where the result was found, falling back to the provided source label.
       * Collapse middle directories for cleaner visual display.
       *
       * Accessibility note:
       * The subtitle displays a shortened version of the URL by collapsing
       * middle path segments (e.g. /fi/.../hammaslaaketiede/hae-opiskelijaksi).
       * This improves visual scanning and avoids extremely long, noisy URLs in
       * screen readers.
      *
      * The full destination URL is still provided via `ds-url`, so navigation
      * and semantics remain intact. The card’s accessible name comes from the
      * human-readable title, not the raw URL, which aligns with WCAG guidance
      * that link purpose should be clear from context rather than from the
      * literal URL. As long as the title is descriptive, shortening the URL in
      * the subtitle does not reduce accessibility and typically enhances it.
      */
      subtitleSource = collapseMiddleDirs(url, { keepFirst: false, keepLast: 2, maxSegmentLength: 20 }) || subtitleSource;
    } catch (error) {
      // Fallback: try to strip scheme manually
      subtitleSource = url.replace(/^[a-zA-Z]+:\/\//, '') || subtitleSource;
    }
  }

  // Visual subtitle with collapsed URL
  const subtitle = [subtitleSource, formattedDate && `${strings.lastEdited}: ${formattedDate}`]
    .filter(Boolean)
    .join(' | ');

  // Use short_summary if available, otherwise fallback to body snippet
  const snippet = short_summary?.trim()
    ? short_summary.trim()
    : createSnippet(body);

  // Process content for accordion
  let formattedBody = '';

  if (body) {
    // Replace all &nbsp; with regular spaces and headings with <strong> tags
    // and replace multiple consecutive <br> tags with a single <br>.
    let processedBody = body
      .replace(/&nbsp;/gi, ' ')
      .replace(/<h[1-6]>(.*?)<\/h[1-6]>/gi, '<strong>$1</strong>')
      .replace(/<br\s*\/?>/gi, '\n');

    // Sanitize the HTML
    processedBody = DOMPurify.sanitize(processedBody);

    // Truncate if body exceeds maximum length
    if (processedBody.length > MAX_BODY_LENGTH) {
      // Cut between words, not characters.
      const truncated = processedBody.substring(0, MAX_BODY_LENGTH);
      const lastSpaceIndex = truncated.lastIndexOf(' ');
      if (lastSpaceIndex > 0) {
        formattedBody = truncated.substring(0, lastSpaceIndex) + '...';
      } else {
        formattedBody = truncated + '...';
      }
    }
    else {
      formattedBody = processedBody;
    }
  }

  // Listen for accordion toggle event to track when user expands it.
  useEffect(() => {
    const accordion = accordionEl.current;
    const accordionToggleHandler = () => {
      trackEvent('Content', 'Search Content preview opened', title);
    };

    accordion?.addEventListener('dsToggle', accordionToggleHandler, { once: true });

    return () => {
      accordion?.removeEventListener('dsToggle', accordionToggleHandler);
    };
  }, []);

  return (
    <ResultCardContainer>
      <ds-card
        ds-heading={title}
        ds-subtitle={subtitle}
        ds-description={snippet}
        ds-url={url}
      ></ds-card>

      <ds-accordion key={`accordion-${id}-${query || ''}`} ref={accordionEl}>
        <div slot="header">{strings.cardAccordionHeader}</div>
        <div
          slot="content"
          dangerouslySetInnerHTML={{ __html: formattedBody }}
        />
      </ds-accordion>
    </ResultCardContainer>
  );
}

ResultCard.propTypes = {
  id: PropTypes.string,
  title: PropTypes.string.isRequired,
  body: PropTypes.string,
  url: PropTypes.string,
  source: PropTypes.string,
  changed: PropTypes.string,
  query: PropTypes.string,
  short_summary: PropTypes.string,
};

export default ResultCard;
