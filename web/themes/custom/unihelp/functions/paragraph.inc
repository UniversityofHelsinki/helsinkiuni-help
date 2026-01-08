<?php

/**
 * @file
 * Functions to support theming.
 */

/**
 * Preprocess function for the card paragraph type.
 *
 * @param array $variables
 *   An associative array containing the variables for the paragraph.
 */
function unihelp_preprocess_paragraph__card(&$variables) {
  // Check if card_type is set in parent.
  if (isset($variables['elements']['#card_type'])) {
    $variables['card_type'] = $variables['elements']['#card_type'];
  }
}
