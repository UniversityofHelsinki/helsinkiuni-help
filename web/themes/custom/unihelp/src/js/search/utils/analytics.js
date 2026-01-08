/**
 * @file
 * Analytics utility functions for tracking search events.
 */

import { useRef, useEffect, useState } from 'react';

/**
 * Retrieves the Matomo tracker instance if available.
 *
 * @return {Object|boolean}
 *   Matomo tracker instance or false if not available.
 */
function getTrackerInstance() {
  if (typeof window !== 'undefined' && typeof window.Matomo !== 'undefined') {
    return window.Matomo.getTracker();
  }

  return false;
}

/**
 * Tracks a site search event.
 *
 * @param {string} keywords
 *   The search keywords used.
 * @param {string} category
 *   The search category.
 * @param {number} resultsCount
 *   The number of search results.
 */
export function trackSiteSearch(keywords, category, resultsCount) {
  const tracker = getTrackerInstance();

  if (tracker) {
    tracker.trackSiteSearch(keywords, category, resultsCount);
  }
}

/**
 * Tracks a generic event.
 *
 * @param {string} category
 *   The event category.
 * @param {string} action
 *   The event action.
 * @param {string|null} name
 *   The event name.
 * @param {number|null} value
 *   The event value.
 */
export function trackEvent(category, action, name = null, value = null) {
  const tracker = getTrackerInstance();

  if (tracker) {
    tracker.trackEvent(category, action, name, value);
  }
}

/**
 * Custom hook to track element visibility for analytics purposes.
 *
 * @param {boolean} shouldTrack
 *   Whether tracking should be active
 * @param {number} threshold
 *   Intersection threshold (0.5 = 50%)
 * @param {number} timeThreshold
 *   Time in milliseconds to wait before triggering
 * @param {Function} onVisibilityThreshold
 *   Callback function to execute when threshold is met
 *
 * @return {Object}
 *   { ref, isVisible, hasTriggered }
 */
export function useVisibilityTracker(
  shouldTrack = true,
  threshold = 0.5,
  timeThreshold = 10000,
  onVisibilityThreshold = null,
) {
  const ref = useRef(null);
  const timeoutRef = useRef(null);
  const [isVisible, setIsVisible] = useState(false);
  const [hasTriggered, setHasTriggered] = useState(false);

  useEffect(() => {
    const element = ref.current;

    // Only set up observer if all conditions are met.
    if (!element || !shouldTrack || hasTriggered || !onVisibilityThreshold) {
      return;
    }

    const observer = new IntersectionObserver(
      ([entry]) => {
        const visible = entry.isIntersecting;
        setIsVisible(visible);

        if (visible && !hasTriggered) {
          // Start the timer.
          timeoutRef.current = setTimeout(() => {
            // Call the callback.
            if (
              onVisibilityThreshold &&
              typeof onVisibilityThreshold === 'function'
            ) {
              onVisibilityThreshold();
            }

            setHasTriggered(true);
          }, timeThreshold);
        } else if (!visible && timeoutRef.current) {
          // Clear the timer if element goes out of view.
          clearTimeout(timeoutRef.current);
          timeoutRef.current = null;
        }
      },
      {
        threshold,
        rootMargin: '0px',
      },
    );

    observer.observe(element);

    return () => {
      observer.disconnect();
      if (timeoutRef.current) {
        clearTimeout(timeoutRef.current);
      }
    };
  }, [
    shouldTrack,
    threshold,
    timeThreshold,
    hasTriggered,
    onVisibilityThreshold,
  ]);

  // Reset hasTriggered when shouldTrack changes from false to true.
  useEffect(() => {
    if (shouldTrack) {
      setHasTriggered(false);
    }
  }, [shouldTrack]);

  return { ref, isVisible, hasTriggered };
}
