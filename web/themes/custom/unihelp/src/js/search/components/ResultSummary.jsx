import React, { useState, useEffect, useCallback } from 'react';
import styled from 'styled-components';
import { search as strings } from '../../i18n';
import Markdown from 'react-markdown';
import { trackEvent, useVisibilityTracker } from '../utils/analytics';

const Accordion = styled.div`
  border: 1px solid var(--ds-borderColor-light);
  margin-bottom: var(--ds-spacing-small);
  background: white;
`;

const AccordionHeader = styled.div`
  display: flex;
  flex-direction: column;
  padding: var(--ds-spacing-small);
  border-bottom: ${(props) =>
    props.open ? '1px solid var(--ds-borderColor-light)' : 'none'};
`;

const AccordionHeaderButton = styled.button`
  width: 100%;
  border: none;
  cursor: pointer;
  display: flex;
  align-items: center;
  background: white;
  padding: 0;
  gap: var(--ds-spacing-2xSmall);
`;

const DescriptionStyle = styled.div`
  margin-top: var(--ds-spacing-small);
  border: 1px solid var(--ds-borderColor-info);
  background-color: var(--ds-bgColor-info);
  padding: var(--ds-spacing-small);
  display: flex;
  flex-direction: row;
  color: var(--ds-textColor-secondary);
  gap: var(--ds-spacing-small);
`;

const DescriptionText = styled.div`
  display: flex;
  flex-direction: column;
  flex-wrap: wrap;
`;

const AccordionContent = styled.div`
  display: ${(props) => (props.open ? 'block' : 'none')};
  padding: var(--ds-spacing-small);
`;

const Section = styled.div`
  &:not(:last-child) {
    padding-bottom: var(--ds-spacing-small);
    border-bottom: 1px solid var(--ds-borderColor-light);
  }

  &:first-child {
    padding-top: 0;
  }
`;

const StyledSectionHeader = styled.div`
  display: flex;
  align-items: center;
  gap: var(--ds-spacing-2xSmall);

  ds-icon {
    position: relative;
  }

  h3 {
    margin: 0;
  }
`;

const ListItem = styled.li`
  margin-bottom: var(--ds-spacing-2xSmall);
  display: flex;
  gap: var(--ds-spacing-small);
  font-size: var(--ds-fontSize-14);
`;

const StyledSpan = styled.span`
  display: flex;
  align-items: center;
  margin-left: auto;
`;

const SummaryContent = styled.div``;

const MarkdownList = styled.ul`
  list-style-type: disc;
  margin: var(--ds-spacing-2xSmall) 0;
  padding-left: var(--ds-spacing-medium);
`;

const MarkdownOrderedList = styled.ol`
  list-style-type: decimal;
  margin: var(--ds-spacing-2xSmall) 0;
  padding-left: var(--ds-spacing-medium);
`;

const MarkdownListItem = styled.li`
  margin-bottom: var(--ds-spacing-2xSmall);
`;

const MarkdownParagraph = styled.p`
  margin: 0 0 var(--ds-spacing-small);

  &:last-child {
    margin-bottom: 0;
  }
`;

const MarkdownStrong = styled.strong`
  font-weight: var(--ds-fontWeight-semibold, 600);
`;

const MarkdownH2 = styled.h2`
  margin: var(--ds-spacing-small) 0 var(--ds-spacing-2xSmall);
  font-weight: var(--ds-fontWeight-semibold, 600);
  font-size: var(--ds-fontSize-18);
`;

const MarkdownH3 = styled.h3`
  margin: var(--ds-spacing-small) 0 var(--ds-spacing-2xSmall);
  font-weight: var(--ds-fontWeight-semibold, 600);
  font-size: var(--ds-fontSize-16);
`;

const MarkdownH4 = styled.h4`
  margin: var(--ds-spacing-small) 0 var(--ds-spacing-2xSmall);
  font-weight: var(--ds-fontWeight-semibold, 600);
  font-size: var(--ds-fontSize-14);
  `;

const NoSummaryNote = styled.p`
  margin: 0 0 var(--ds-spacing-small);
  font-style: italic;
  `;

/**
 * ResultSummary component displays an AI-generated summary of search results
 * in an accordion format with optional collapsible functionality.
 *
 * The component renders markdown-formatted summary text and displays source
 * references when available. It handles loading states and provides feedback
 * when no information is found.
 *
 * @param {Object} props - Component props
 * @param {string} props.summary - AI-generated summary text in markdown format.
 *   Rendered using react-markdown with custom styled components.
 * @param {Array<{title: string, url: string}>} props.references - Array of
 *   source references with title and URL. Only displayed when hasInformation
 *   is true and the array is not empty.
 * @param {boolean} [props.hideable=true] - Whether the accordion can be
 *   collapsed/expanded by the user. When false, the header is hidden and
 *   content is always visible.
 * @param {boolean} [props.loading=true] - Whether the summary is currently
 *   being generated. When true, displays a loading spinner instead of content.
 * @param {boolean} [props.hasInformation=false] - Indicates whether the AI
 *   found sufficient information to generate a meaningful summary. When false,
 *   displays a "no information" message instead of the summary.
 * @param {string} [props.id] - Optional HTML id attribute for the accordion
 *   container element.
 * @returns {JSX.Element} The rendered ResultSummary component
 */
function ResultSummary({
  summary,
  references,
  hideable = true,
  loading = true,
  hasInformation = false,
  id,
}) {
  const [open, setOpen] = useState(true);

  // Get instruction links from Drupal settings
  const instructionLinks = window.drupalSettings?.searchInstructionsLinks;
  const lang = document.documentElement.lang || 'en';
  const instructionsLink = instructionLinks?.[lang] || instructionLinks?.en || '/en/searchinstructions';

  // Callback for when visibility threshold is met.
  const handleVisibilityThreshold = useCallback(() => {
    trackEvent('Content', 'AI overview viewed');
  }, []);

  // Track summary content visibility for analytics.
  const { ref: summaryContentRef } = useVisibilityTracker(
    hasInformation && !loading,
    0.5,
    10000,
    handleVisibilityThreshold
  );

  // Calculate references count and determine if references section should be displayed.
  // References are only shown when the AI found sufficient information and
  // at least one reference exists.
  const referencesCount = references ? references.length : 0;
  const shouldShowReferences = hasInformation && referencesCount > 0;

  // Map markdown HTML elements to styled components for consistent theming.
  // This ensures markdown content matches the design system styles.
  const markdownComponents = {
    ul: MarkdownList,
    ol: MarkdownOrderedList,
    li: MarkdownListItem,
    p: MarkdownParagraph,
    strong: MarkdownStrong,
    h2: MarkdownH2,
    h3: MarkdownH3,
    h4: MarkdownH4,
  };

  return (
    <Accordion id={id}>
      {hideable && (
        <AccordionHeader open={open}>
          <AccordionHeaderButton
            className="ds-heading-sm"
            type="button"
            onClick={() => setOpen((prev) => !prev)}
          >
            <ds-icon ds-name="list_alt" ds-size="1.5rem"></ds-icon>
            {strings.summaryHeader}
            <StyledSpan className="ds-text-semibold-sm">
              {open ? strings.summaryHeaderHide : strings.summaryHeaderShow}
              <ds-icon
                ds-name={open ? 'keyboard_arrow_up' : 'keyboard_arrow_down'}
              ></ds-icon>
            </StyledSpan>
          </AccordionHeaderButton>

          {hasInformation && (
            <DescriptionStyle className="ds-bodytext-sm">
              <ds-icon ds-name="info_fill" ds-size="1.25rem" ds-colour="ds-palette-blue-70"></ds-icon>
              <DescriptionText>
                <span>{strings.summaryDisclaimer}</span>
                <ds-link
                  ds-href={instructionsLink}
                  ds-text={strings.summaryDisclaimerLink}
                  ds-icon="arrow_forward"
                  ds-icon-position="end"
                ></ds-link>
              </DescriptionText>
            </DescriptionStyle>
          )}
        </AccordionHeader>
      )}
      <AccordionContent open={open}>
        <Section>
          {loading ? (
            <ds-spinner ds-colour="black" ds-size="small"></ds-spinner>
          ) : (
            <SummaryContent ref={summaryContentRef} className="summary-text">
              {!hasInformation ? (
                <NoSummaryNote>
                  {strings.summaryNoInformation}
                </NoSummaryNote>
              ) : (
                <Markdown components={markdownComponents} skipHtml={true}>
                  {summary}
                </Markdown>
              )}
            </SummaryContent>
          )}
        </Section>
        {!loading && shouldShowReferences && (
          <ds-accordion ds-variant="compact" ds-hide-bottom-border="false">
            <StyledSectionHeader slot="header">
              <h3 className="ds-heading-2xs">
                {strings.summarySources}
                {referencesCount > 0 && ` (${referencesCount})`}
              </h3>
              <ds-icon ds-name="link"></ds-icon>
            </StyledSectionHeader>
            <div slot="content">
              <ul>
                {references &&
                  references.map((src, idx) => (
                    <ListItem key={idx}>
                      <a
                        href={src.url}
                        target="_blank"
                        rel="noopener"
                      >
                        {src.title}
                      </a>
                    </ListItem>
                  ))}
              </ul>
            </div>
          </ds-accordion>
        )}
      </AccordionContent>
    </Accordion>
  );
}

export default ResultSummary;
