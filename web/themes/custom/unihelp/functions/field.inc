<?php

/**
 * @file
 * Functions to support theming.
 */

/**
 * Preprocesses the field variables for theming.
 *
 * @param array $variables
 *   An associative array containing the field variables.
 */
function unihelp_preprocess_field(&$variables) {
  // Only apply this logic to the 'field_paragraphs'
  // field on the 'cards' paragraph bundle.
  if ($variables['element']['#field_name'] === 'field_paragraphs' && $variables['element']['#bundle'] === 'cards') {
    // Get the parent paragraph entity.
    $parent = $variables['element']['#object'];
    // If the parent has a 'field_card_type' field, retrieve its value.
    if ($parent->hasField('field_card_type')) {
      $card_type = $parent->get('field_card_type')->value;
      // Pass the card type value to the field template.
      $variables['card_type'] = $card_type;
      // Pass the card type value to each child card paragraph's render array.
      foreach ($variables['items'] as &$item) {
        $item['content']['#card_type'] = $card_type;
      }
    }
  }
}
