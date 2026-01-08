<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Plugin\DatasetTransform;

use Drupal\data_pipelines\Attribute\DatasetTransform;
use Drupal\data_pipelines\DatasetData;
use Drupal\data_pipelines\Transform\TransformPluginBase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Defines a plugin that scrapes content from a URL field in dataset records.
 *
 * This plugin extracts content from a URL field using configurable CSS
 * selectors for title, body, and breadcrumbs. The scraped data can be spread
 * into separate fields or stored as a nested array, depending on configuration.
 * Optional authentication is supported for protected resources.
 *
 * Available configuration keys:
 * - as (string): Field name to store the scraped data. If empty, uses
 *   the original field name.
 * - spread (bool): If TRUE, spreads scraped data into separate fields;
 *   otherwise, stores as a nested array.
 * - authentication_service (string): Service ID for retrieving
 *   authentication headers.
 * - selector (array): CSS selectors for extracting 'title', 'content',
 *   'breadcrumb_container', and 'breadcrumb_item' from the page.
 *   Breadcrumb items are extracted as an array of plain strings.
 * - exclude_selectors (array): Array of CSS selectors for elements to exclude
 *   from the scraped content. Elements matching these selectors will be
 *   removed before extracting text content.
 *
 * Examples:
 *
 * @code
 * field:
 *   url:
 *   - plugin: scrape_url
 *     as: 'scraped'
 *     spread: TRUE
 *     selector:
 *       title: 'h1.page-title'
 *       content: 'div.article-body'
 *       breadcrumb_container: 'nav.breadcrumb'
 *       breadcrumb_item: 'a.breadcrumb-item'
 *     exclude_selectors:
 *       - '.advertisement'
 *       - '.sidebar'
 *       - 'nav.footer'
 * @endcode
 *
 * @package Drupal\unihelp_data_pipelines\Plugin\DatasetTransform
 */
#[DatasetTransform(
  id: 'scrape_url',
  fields: TRUE,
)]
class ScrapeUrl extends TransformPluginBase {

  /**
   * List of HTML node types to skip during scraping.
   *
   * @var array<string>
   */
  private $skippedTypes = [
    'script',
    'style',
    'noscript',
  ];

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return parent::defaultConfiguration() + [
      'as' => '',
      'spread' => FALSE,
      'authentication_service' => '',
      'selector' => [
        'title' => 'title',
        'content' => 'body',
        'breadcrumb_container' => '',
        'breadcrumb_item' => '',
      ],
      'exclude_selectors' => [],
    ];
  }

  /**
   * {@inheritdoc}
   */
  protected function doTransformField(string $field_name, DatasetData $record): DatasetData {
    $record = parent::doTransformField($field_name, $record);

    // If the field does not exist, return the record as is.
    if (!$record->offsetExists($field_name)) {
      return $record;
    }

    // If the field value is not a valid URL, return the record as is.
    if (!filter_var($record[$field_name], FILTER_VALIDATE_URL)) {
      return $record;
    }

    try {
      $scraped_data = $this->scrapePage($record[$field_name]);

      // If 'spread' is enabled, spread scraped data into separate fields.
      if ($this->configuration['spread'] ?? FALSE) {
        foreach ($scraped_data as $key => $val) {
          $record[$key] = $val;
        }

        $record->offsetUnset($field_name);
      }
      // Otherwise, store the scraped data in a single field.
      else {
        // Use the 'as' config value as the field name,
        // or fallback to the original field name.
        $key = !empty($this->configuration['as']) ? $this->configuration['as'] : $field_name;
        $record[$key] = $scraped_data;

        if ($key !== $field_name) {
          $record->offsetUnset($field_name);
        }
      }
    }
    catch (\Exception $e) {
      // Log scraping errors but do not interrupt processing.
      $this->logger->error($e->getMessage());
      return $record;
    }

    return $record;
  }

  /**
   * Validates and returns a selector value, or falls back to default.
   *
   * @param mixed $value
   *   The selector value to validate.
   * @param string $default
   *   The default selector to use if value is invalid.
   *
   * @return string
   *   A valid non-empty string selector.
   */
  private function getValidSelector(mixed $value, string $default): string {
    return (is_string($value) && $value !== '') ? $value : $default;
  }

  /**
   * Processes the given URL and returns the scraped result.
   *
   * @param string $url
   *   The URL to process.
   *
   * @return array
   *   The processed result.
   */
  public function scrapePage(string $url): array {
    $html = $this->getPageContent($url);

    // Selectors can be customized via plugin configuration.
    // Ensure selectors are non-empty strings, fallback to defaults if not.
    $title_selector = $this->getValidSelector(
      $this->configuration['selector']['title'] ?? NULL,
      'title'
    );
    $content_selector = $this->getValidSelector(
      $this->configuration['selector']['content'] ?? NULL,
      'body'
    );

    $crawler = new Crawler($html);

    // Remove excluded elements before extracting content.
    $this->removeExcludedElements($crawler);

    // Try to extract the title using the selector, fallback to <title>.
    if ($crawler->filter($title_selector)->count()) {
      $title = $crawler->filter($title_selector)->text('no title with selector found');
    }
    else {
      // Fallback to page title if custom selector fails.
      $title = $crawler->filter('title')->text('no title found');
    }

    // Try to extract the body/content using the selector,
    // fallback to #content, then <body>.
    if ($crawler->filter($content_selector)->count()) {
      $selected = $crawler->filter($content_selector);
      $body = $this->getNodesAsText($selected);
    }
    elseif ($crawler->filter('#content')->count()) {
      // Fallback to #content element if custom selector fails.
      $selected = $crawler->filter('#content');
      $body = $this->getNodesAsText($selected);
    }
    else {
      // Fallback to page body if both custom selector and #content fail.
      $selected = $crawler->filter('body');
      $body = $this->getNodesAsText($selected);
    }

    // First, try JSON-LD BreadcrumbList.
    $breadcrumbs = $this->extractJsonLdBreadcrumbs($crawler);
    // If no JSON-LD breadcrumbs found, fall back to DOM selectors.
    if (empty($breadcrumbs)) {
      $breadcrumb_container_selector = $this->configuration['selector']['breadcrumb_container'] ?? '';
      $breadcrumb_item_selector = $this->configuration['selector']['breadcrumb_item'] ?? '';
      $breadcrumbs = $this->extractBreadcrumbs($crawler, $breadcrumb_container_selector, $breadcrumb_item_selector);
    }

    // Return the scraped data as an associative array.
    return [
      'title' => $title,
      'body' => $body,
      'url' => $url,
      'breadcrumbs' => $breadcrumbs,
    ];
  }

  /**
   * Extracts breadcrumb items from the page using configured selectors.
   *
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler instance containing the page HTML.
   * @param string $container_selector
   *   CSS selector for the breadcrumb container element.
   * @param string $item_selector
   *   CSS selector for individual breadcrumb items within the container.
   *
   * @return array<string>
   *   Array of breadcrumb items as plain strings, empty array if not found.
   */
  protected function extractBreadcrumbs(Crawler $crawler, string $container_selector, string $item_selector): array {
    $breadcrumbs = [];

    if (empty($container_selector) || empty($item_selector)) {
      return $breadcrumbs;
    }

    if ($crawler->filter($container_selector)->count()) {
      $breadcrumb_container = $crawler->filter($container_selector);
      if ($breadcrumb_container->filter($item_selector)->count()) {
        $breadcrumb_items = $breadcrumb_container->filter($item_selector);
        $breadcrumbs_raw = $breadcrumb_items->each(function (Crawler $node) {
          return trim($node->text(''));
        });
        // Filter out empty breadcrumb items.
        foreach ($breadcrumbs_raw as $item) {
          if (!empty($item)) {
            $breadcrumbs[] = $item;
          }
        }
      }
    }

    return $breadcrumbs;
  }

  /**
   * Extracts breadcrumbs from JSON-LD BreadcrumbList, if present.
   *
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler instance containing the page HTML.
   *
   * @return array<string>
   *   Breadcrumb labels in order, or an empty array if not found.
   */
  protected function extractJsonLdBreadcrumbs(Crawler $crawler): array {
    $breadcrumbs = [];

    // Find all <script type="application/ld+json"> blocks.
    if (!$crawler->filter('script[type="application/ld+json"]')->count()) {
      return $breadcrumbs;
    }

    $crawler->filter('script[type="application/ld+json"]')->each(function (Crawler $node) use (&$breadcrumbs) {
      if (!empty($breadcrumbs)) {
        // We already found a BreadcrumbList, no need to parse more.
        return;
      }

      $json = trim($node->text(''));
      if ($json === '') {
        return;
      }

      $data = json_decode($json, TRUE);
      if (json_last_error() !== JSON_ERROR_NONE || $data === NULL) {
        return;
      }

      // Normalise into a list of "objects".
      $objects = [];
      if (isset($data['@graph']) && is_array($data['@graph'])) {
        $objects = $data['@graph'];
      }
      elseif (is_array($data) && array_is_list($data)) {
        // Top-level array of things.
        $objects = $data;
      }
      else {
        // Single object.
        $objects = [$data];
      }

      foreach ($objects as $obj) {
        if (!is_array($obj)) {
          continue;
        }

        $type = $obj['@type'] ?? NULL;
        // @type can be a string or an array.
        $is_breadcrumb_list = FALSE;
        if (is_array($type)) {
          $is_breadcrumb_list = in_array('BreadcrumbList', $type, TRUE);
        }
        elseif (is_string($type)) {
          $is_breadcrumb_list = $type === 'BreadcrumbList';
        }

        if (!$is_breadcrumb_list) {
          continue;
        }

        $items = $obj['itemListElement'] ?? [];
        if (!is_array($items) || empty($items)) {
          continue;
        }

        $found = [];
        foreach ($items as $item) {
          if (!is_array($item)) {
            continue;
          }

          // "ListItem" structure: { "@type": "ListItem", "position": ...,
          // "name": ..., "item": ... }
          $name = $item['name'] ?? NULL;
          // Some implementations nest "item": { "name": "...", "@id": "url" }.
          if (!$name && isset($item['item']) && is_array($item['item'])) {
            $name = $item['item']['name'] ?? NULL;
          }

          if (is_string($name) && $name !== '') {
            $found[] = trim($name);
          }
        }

        if (!empty($found)) {
          // De-duplicate and keep order.
          $breadcrumbs = array_values(array_unique($found));
          // Stop scanning other objects/scripts.
          return;
        }
      }
    });

    return $breadcrumbs;
  }

  /**
   * Removes elements matching configured exclude selectors from the crawler.
   *
   * @param \Symfony\Component\DomCrawler\Crawler $crawler
   *   The crawler instance to clean.
   */
  protected function removeExcludedElements(Crawler &$crawler): void {
    $exclude_selectors = $this->configuration['exclude_selectors'] ?? [];
    if (empty($exclude_selectors)) {
      return;
    }

    foreach ($exclude_selectors as $selector) {
      if (empty($selector) || !is_string($selector)) {
        continue;
      }

      try {
        $crawler->filter($selector)->each(function (Crawler $node) {
          $dom_node = $node->getNode(0);
          if ($dom_node && $dom_node->parentNode) {
            $dom_node->parentNode->removeChild($dom_node);
          }
        });
      }
      catch (\Exception $e) {
        // Log invalid selector but continue processing.
        $this->logger->warning('Invalid exclude selector: @selector - @message', [
          '@selector' => $selector,
          '@message' => $e->getMessage(),
        ]);
      }
    }
  }

  /**
   * Cleans the specified skipped HTML node types from the given nodes.
   *
   * @param \Symfony\Component\DomCrawler\Crawler $nodes
   *   The nodes to clean.
   */
  protected function cleanSkippedTypes(Crawler &$nodes) {
    foreach ($this->skippedTypes as $type) {
      $nodes->filterXPath('//' . $type)->each(function (Crawler $node) {
        $node->getNode(0)->parentNode->removeChild($node->getNode(0));
      });
    }
  }

  /**
   * Get all the nodes as combined text.
   *
   * @param \Symfony\Component\DomCrawler\Crawler $nodes
   *   The nodes to extract text from.
   */
  protected function getNodesAsText(Crawler $nodes) {
    try {
      // Remove skipped types before extracting text.
      $this->cleanSkippedTypes($nodes);

      $texts = $nodes->each(function (Crawler $node) {
        return $node->text('');
      });
    }
    catch (\Exception $e) {
      return '';
    }

    return implode('\n', $texts);
  }

  /**
   * Get the content of the given URL.
   *
   * @param string $url
   *   The URL to fetch.
   *
   * @return string
   *   The content of the URL.
   */
  protected function getPageContent(string $url): string {
    $client = \Drupal::httpClient();

    $headers = [];
    // Optionally retrieve authentication headers from a configured service.
    if (!empty($this->configuration['authentication_service'])) {
      $auth_service = \Drupal::service($this->configuration['authentication_service']);
      $headers = $auth_service->getAuthenticationHeaders();
    }

    try {
      $response = $client->request('GET', $url, [
        'headers' => $headers,
        // In production, certificate verification is enabled.
        // In other environments, it is disabled.
        'verify' => getenv('ENVIRONMENT_NAME') === 'production' ? TRUE : FALSE,
      ]);
      return $response->getBody()->getContents();
    }
    catch (\Exception $e) {
      $this->logger->error($e->getMessage());
    }

    return '';
  }

}
