<?php

/**
 * @file
 * Functions to support theming.
 */

/**
 * Implements hook_preprocess_block().
 */
function unihelp_preprocess_links__language_block(array &$variables) {
  $language_manager = \Drupal::languageManager();
  $current_language = $language_manager->getCurrentLanguage();
  $current_langcode = $current_language->getId();
  $variables['current_langcode'] = $current_langcode;
  $variables['current_language'] = $current_language;
  $variables['current_language_name'] = $current_language->getName();

  // Mark the active language in the links array.
  foreach ($variables['links'] as $langcode => &$link) {
    $link['active'] = ($langcode === $current_langcode);
    $link['langcode'] = $langcode;
    $upper_langcode = strtoupper($langcode);
    if (isset($link['text'])) {
      $link['text'] = sprintf('%s (%s)', $link['text'], $upper_langcode);
    }
    if (isset($link['link']['#title'])) {
      $link['link']['#title'] = sprintf('%s (%s)', $link['link']['#title'], $upper_langcode);
    }
    // Ensure each link has proper language context.
    if (isset($link['link']['#url'])) {
      // Force the URL to use the target language.
      $link['link']['#url']->setOption('language', $language_manager->getLanguage($langcode));
    }
  }
}

/**
 * Implements hook_preprocess_block().
 */
function unihelp_preprocess_block(&$variables) {
  if ($variables['plugin_id'] === 'unihelp_search_block') {
    // Get instructions links from settings.php.
    $instructions_links = \Drupal::service('settings')->get('search_instructions_links');
    $variables['search_instructions_links'] = $instructions_links;

    // Get contact links from settings.php.
    $contact_links = \Drupal::service('settings')->get('search_contact_links');
    $variables['search_contact_links'] = $contact_links;

    // Get current language code.
    $langcode = \Drupal::languageManager()->getCurrentLanguage()->getId();

    // Correct link for the current language, fallback to 'en' if not set.
    $variables['search_instructions_link'] = $instructions_links[$langcode] ?? $instructions_links['en'] ?? '#';
    $variables['search_contact_link'] = $contact_links[$langcode] ?? $contact_links['en'] ?? '#';
  }

  // Target only the unihelp_footer_content block.
  if (strpos($variables['plugin_id'], 'block_content') === 0) {
    $variables['site_name'] = \Drupal::config('system.site')->get('name');
  }

  // Add is_front variable for page title block.
  if ($variables['plugin_id'] === 'page_title_block') {
    $variables['is_front'] = \Drupal::service('path.matcher')->isFrontPage();
  }
}
