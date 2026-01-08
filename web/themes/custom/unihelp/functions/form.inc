<?php

/**
 * @file
 * Functions to support theming.
 */

use Drupal\Core\Render\Markup;

/**
 * Preprocesses the checkbox input field to determine if the title is HTML.
 *
 * @param array $variables
 *   An associative array containing the form element variables.
 */
function unihelp_preprocess_input__checkbox(&$variables) {
  $title = $variables['element']['#title'];
  // Mark as HTML if it's a Markup object.
  $variables['title_is_html'] = $title instanceof Markup;
}
