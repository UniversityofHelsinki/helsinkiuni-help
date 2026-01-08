<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Cookie\CookieJarInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Service for authenticating with Flamma/Liferay system.
 *
 * This service handles the complex authentication flow required by the Flamma
 * system, which is built on Liferay. The authentication process involves:
 *
 * 1. Retrieving the login form to extract hidden fields and CSRF tokens
 * 2. Submitting the form with credentials and maintaining session state
 * 3. Extracting and storing the session ID for subsequent API calls
 *
 * The service uses cookie jars to maintain session state across requests,
 * similar to how a browser would handle authentication.
 *
 * Session storage uses Drupal's cache system with configurable TTL
 * to handle session expiration from the Flamma/Liferay side.
 */
final class FlammaLoginService {

  /**
   * Cache key for storing the Flamma session ID.
   */
  private const CACHE_KEY = 'unihelp_data_pipelines:flamma_access_token';

  /**
   * Default cache TTL in seconds (30 minutes).
   */
  private const DEFAULT_CACHE_TTL = 1800;

  /**
   * Constructs a FlammaLoginService object.
   *
   * @param \GuzzleHttp\ClientInterface $httpClient
   *   HTTP client for making requests to the Flamma system.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache
   *   Drupal cache service for storing session tokens with expiration.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   Logger factory for creating log channels.
   */
  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly CacheBackendInterface $cache,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Authenticates with Flamma and stores the session ID with expiration.
   *
   * This method orchestrates the complete authentication flow:
   * 1. Retrieves the login form to extract required hidden fields
   * 2. Submits the login form with credentials
   * 3. Extracts and stores the session ID with TTL for future use.
   *
   * @param string $baseUrl
   *   The base URL of the Flamma system.
   * @param string $username
   *   The username for authentication.
   * @param string $password
   *   The password for authentication.
   * @param int|null $cacheTtl
   *   Cache TTL in seconds. If NULL, uses default TTL.
   *
   * @return bool
   *   TRUE if authentication was successful, FALSE otherwise.
   */
  public function authenticate(string $baseUrl, string $username, string $password, ?int $cacheTtl = NULL): bool {
    $logger = $this->loggerFactory->get('unihelp_data_pipelines');

    try {
      // Create a cookie jar to maintain session state across requests.
      // This is essential for Liferay's session management.
      $cookieJar = new CookieJar();

      // Step 1: Get the login form to extract hidden fields and CSRF tokens.
      // The Flamma system uses a specific URL path for the login form.
      $loginUrl = rtrim($baseUrl, '/') . '/fi/web/flamma/kirjautuminen';
      $formData = $this->getLoginForm($loginUrl, $cookieJar);

      if (!$formData) {
        $logger->error('Failed to retrieve login form from @url', ['@url' => $loginUrl]);
        return FALSE;
      }

      // Step 2: Submit the login form using the same cookie jar to maintain
      // session continuity. The form submission includes all hidden fields
      // and the user credentials.
      $sessionId = $this->submitLoginForm($formData['actionUrl'], $formData['hiddenFields'], $username, $password, $cookieJar, $loginUrl);

      if (!$sessionId) {
        $logger->error('Failed to authenticate with Flamma - no session ID returned');
        return FALSE;
      }

      // Step 3: Store the session ID in Drupal's cache system with TTL.
      // This allows the service to reuse the session for subsequent API calls
      // without re-authenticating, but with automatic expiration.
      $ttl = $cacheTtl ?? self::DEFAULT_CACHE_TTL;
      $this->cache->set(self::CACHE_KEY, $sessionId, time() + $ttl);
      // Get the stored session ID to verify it was stored correctly.
      $storedSessionId = $this->getStoredSessionId();

      $logger->info('Session ID extracted: @sessionId, storing with TTL: @ttl seconds and verifying stored session ID: @storedSessionId', [
        '@sessionId' => $this->truncateSessionId($sessionId),
        '@ttl' => $ttl,
        '@storedSessionId' => $this->truncateSessionId($storedSessionId),
      ]);

      return TRUE;

    }
    catch (GuzzleException $e) {
      $logger->error('Guzzle exception during Flamma authentication: @message', ['@message' => $e->getMessage()]);
      return FALSE;
    }
    catch (\Exception $e) {
      $logger->error('Unexpected error during Flamma authentication: @message', ['@message' => $e->getMessage()]);
      return FALSE;
    }
  }

  /**
   * Retrieves the login form and extracts hidden fields.
   *
   * This method performs the first step of authentication by:
   * 1. Making a GET request to the login page
   * 2. Parsing the HTML to find the login form
   * 3. Extracting hidden fields and CSRF tokens required for submission.
   *
   * The method uses browser-like headers to avoid detection as a bot.
   *
   * @param string $loginUrl
   *   The login form URL.
   * @param \GuzzleHttp\Cookie\CookieJarInterface $cookieJar
   *   Cookie jar to maintain session state.
   *
   * @return array|null
   *   Array containing actionUrl and hiddenFields, or NULL on failure.
   */
  private function getLoginForm(string $loginUrl, CookieJarInterface $cookieJar): ?array {
    try {
      // Make a GET request to the login page with browser-like headers
      // to avoid being detected as a bot by the Liferay system.
      $response = $this->httpClient->request('GET', $loginUrl, [
        'headers' => [
          'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8,application/signed-exchange;v=b3;q=0.7',
          'Accept-Language' => 'en-US,en;q=0.9',
          'Cache-Control' => 'max-age=0',
          'Connection' => 'keep-alive',
          'Upgrade-Insecure-Requests' => '1',
          'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
          'sec-ch-ua' => '"Chromium";v="140", "Not=A?Brand";v="24", "Google Chrome";v="140"',
          'sec-ch-ua-mobile' => '?0',
          'sec-ch-ua-platform' => '"macOS"',
        ],
        'cookies' => $cookieJar,
        // In production, certificate verification is enabled.
        // In other environments, it is disabled.
        'verify' => getenv('ENVIRONMENT_NAME') === 'production' ? TRUE : FALSE,
        'allow_redirects' => TRUE,
        // Don't throw exceptions on HTTP error statuses
        // so we can inspect responses.
        'http_errors' => FALSE,
      ]);

      // Check if the response is successful.
      if ($response->getStatusCode() !== 200) {
        return NULL;
      }

      $html = $response->getBody()->getContents();

      // Extract the action URL from the form - this tells us where to submit
      // the login credentials.
      $actionUrl = $this->extractActionUrl($html, $loginUrl);

      // Log the action URL for debugging purposes.
      $logger = $this->loggerFactory->get('unihelp_data_pipelines');
      $logger->info('Extracted action URL: @url', ['@url' => $actionUrl]);

      // Extract all hidden input fields from the form. These are required
      // for successful form submission and include CSRF tokens.
      $hiddenFields = $this->extractHiddenFields($html);

      // Extract CSRF token from action URL if not found in hidden fields.
      // Liferay often includes CSRF tokens in the form action URL.
      if (!isset($hiddenFields['p_auth'])) {
        $csrfTokenFromUrl = $this->extractCsrfTokenFromUrl($actionUrl);
        if ($csrfTokenFromUrl) {
          $hiddenFields['p_auth'] = $csrfTokenFromUrl;
          $logger->info('CSRF token extracted from action URL: @token', ['@token' => $csrfTokenFromUrl]);
        }
      }

      return [
        'actionUrl' => $actionUrl,
        'hiddenFields' => $hiddenFields,
      ];

    }
    catch (GuzzleException $e) {
      return NULL;
    }
  }

  /**
   * Extracts the action URL from the login form.
   *
   * This method uses multiple regex patterns to find the form's action URL.
   * Liferay forms can have various structures, so we try multiple approaches:
   * 1. Look for forms with specific IDs (LoginPortlet)
   * 2. Look for forms with specific classes (sign-in-form)
   * 3. Fallback to any form that looks like a login form.
   *
   * @param string $html
   *   The HTML content of the login form.
   * @param string $baseUrl
   *   The base URL for resolving relative URLs.
   *
   * @return string
   *   The action URL.
   */
  private function extractActionUrl(string $html, string $baseUrl): string {
    $logger = $this->loggerFactory->get('unihelp_data_pipelines');

    // Define patterns to match different Liferay login form structures.
    // Each pattern targets a specific form identification method.
    $patterns = [
      // Look for form with LoginPortlet in the ID attribute.
      '/<form[^>]*id=["\'][^"\']*LoginPortlet[^"\']*["\'][^>]*action=["\']([^"\']*)["\'][^>]*>/',
      // Look for form with LoginPortlet in the action URL.
      '/<form[^>]*action=["\']([^"\']*LoginPortlet[^"\']*)["\'][^>]*>/',
      // Look for form with sign-in-form class.
      '/<form[^>]*class=["\'][^"\']*sign-in-form[^"\']*["\'][^>]*action=["\']([^"\']*)["\'][^>]*>/',
    ];

    // Debug: Log all form tags found for troubleshooting.
    if (preg_match_all('/<form[^>]*>/', $html, $allForms)) {
      $logger->info('All forms found in extractActionUrl: @forms', ['@forms' => json_encode($allForms[0])]);
    }

    // Try each pattern to find the login form.
    foreach ($patterns as $index => $pattern) {
      if (preg_match($pattern, $html, $matches)) {
        $actionUrl = html_entity_decode($matches[1]);
        $logger->info('Login form found using pattern @index: @url', ['@index' => $index, '@url' => $actionUrl]);

        // Convert relative URLs to absolute URLs.
        if (strpos($actionUrl, 'http') !== 0) {
          $actionUrl = rtrim($baseUrl, '/') . '/' . ltrim($actionUrl, '/');
        }

        return $actionUrl;
      }
    }

    $logger->warning('No login form found using specific patterns, trying fallback');
    // Fallback: Look for any form action attribute and try to identify
    // login-related forms by their action URL content.
    if (preg_match_all('/<form[^>]*action=["\']([^"\']*)["\'][^>]*>/', $html, $matches)) {
      foreach ($matches[1] as $actionUrl) {
        if (strpos($actionUrl, 'login') !== FALSE ||
            strpos($actionUrl, 'LoginPortlet') !== FALSE) {
          $actionUrl = html_entity_decode($actionUrl);
          $logger->info('Using fallback login form: @url', ['@url' => $actionUrl]);

          // Convert relative URLs to absolute URLs.
          if (strpos($actionUrl, 'http') !== 0) {
            $actionUrl = rtrim($baseUrl, '/') . '/' . ltrim($actionUrl, '/');
          }

          return $actionUrl;
        }
      }
    }

    $logger->warning('No login form found at all, using base URL');
    // Final fallback to the original login URL.
    return $baseUrl;
  }

  /**
   * Extracts hidden fields from the login form.
   *
   * This method is crucial for successful authentication as it extracts:
   * 1. CSRF tokens (p_auth) required by Liferay
   * 2. Form state tokens for maintaining form context
   * 3. Other hidden fields that Liferay expects in the submission.
   *
   * The method uses multiple approaches to find hidden fields:
   * 1. Target specific login forms first
   * 2. Fall back to scanning all hidden inputs
   * 3. Extract CSRF tokens from various sources if not found in forms
   *
   * @param string $html
   *   The HTML content of the login form.
   *
   * @return array
   *   Array of hidden field names and values.
   */
  private function extractHiddenFields(string $html): array {
    $hiddenFields = [];
    $logger = $this->loggerFactory->get('unihelp_data_pipelines');

    // Try to find the login form specifically by ID, class, or action URL.
    // This approach is more reliable than scanning all forms.
    $loginFormPatterns = [
      // Look for form with LoginPortlet in the ID.
      '/<form[^>]*id=["\'][^"\']*LoginPortlet[^"\']*["\'][^>]*>.*?<\/form>/s',
      // Look for form with LoginPortlet in the action URL.
      '/<form[^>]*action=["\'][^"\']*LoginPortlet[^"\']*["\'][^>]*>.*?<\/form>/s',
      // Look for form with sign-in-form class.
      '/<form[^>]*class=["\'][^"\']*sign-in-form[^"\']*["\'][^>]*>.*?<\/form>/s',
    ];

    // Debug: Log all form tags found for troubleshooting.
    if (preg_match_all('/<form[^>]*>/', $html, $allForms)) {
      $logger->info('All forms found: @forms', ['@forms' => json_encode($allForms[0])]);
    }

    $loginFormFound = FALSE;
    foreach ($loginFormPatterns as $index => $pattern) {
      if (preg_match($pattern, $html, $formMatch)) {
        $logger->info('Hidden fields - login form found using pattern @index', ['@index' => $index]);
        $logger->info('Form match length: @length characters', ['@length' => strlen($formMatch[0])]);

        // Debug: Log a sample of the form content to see the HTML structure.
        $formSample = substr($formMatch[0], 0, 1000);
        $logger->info('Form content sample: @sample', ['@sample' => $formSample]);

        // Extract hidden fields from the matched login form.
        // Use multiple regex patterns to handle different HTML structures.
        $hiddenInputPatterns = [
          // Type first, then name, then value.
          '/<input[^>]*type=["\']hidden["\'][^>]*name=["\']([^"\']*)["\'][^>]*value=["\']([^"\']*)["\'][^>]*>/i',
          // Name first, then type, then value.
          '/<input[^>]*name=["\']([^"\']*)["\'][^>]*type=["\']hidden["\'][^>]*value=["\']([^"\']*)["\'][^>]*>/i',
          // Value first, then type, then name.
          '/<input[^>]*value=["\']([^"\']*)["\'][^>]*type=["\']hidden["\'][^>]*name=["\']([^"\']*)["\'][^>]*>/i',
        ];

        $foundHiddenFields = FALSE;
        foreach ($hiddenInputPatterns as $patternIndex => $hiddenPattern) {
          if (preg_match_all($hiddenPattern, $formMatch[0], $matches)) {
            $logger->info('Hidden fields found using pattern @pattern', ['@pattern' => $patternIndex]);
            // Handle different capture group orders based on pattern.
            if ($patternIndex === 2) {
              // Pattern 2 has value first, then name.
              for ($i = 0; $i < count($matches[1]); $i++) {
                $hiddenFields[$matches[2][$i]] = $matches[1][$i];
              }
            }
            else {
              // Patterns 0 and 1 have name first, then value.
              for ($i = 0; $i < count($matches[1]); $i++) {
                $hiddenFields[$matches[1][$i]] = $matches[2][$i];
              }
            }
            $foundHiddenFields = TRUE;
            break;
          }
        }

        if ($foundHiddenFields) {
          $logger->info('Extracted @count hidden fields from login form', ['@count' => count($hiddenFields)]);
        }
        else {
          $logger->warning('No hidden fields found in matched login form');
        }
        $loginFormFound = TRUE;
        break;
      }
    }

    if (!$loginFormFound) {
      // Fallback: Extract all hidden input fields if login form not found.
      // Filter for fields that look like they belong to login forms.
      if (preg_match_all('/<input[^>]*type=["\']hidden["\'][^>]*name=["\']([^"\']*)["\'][^>]*value=["\']([^"\']*)["\'][^>]*>/', $html, $matches)) {
        for ($i = 0; $i < count($matches[1]); $i++) {
          $fieldName = $matches[1][$i];
          // Only include fields that look like they belong to login forms.
          if (strpos($fieldName, '_com_liferay_login_web_portlet_LoginPortlet_') !== FALSE ||
              strpos($fieldName, 'p_auth') !== FALSE ||
              strpos($fieldName, 'p_p_') !== FALSE) {
            $hiddenFields[$fieldName] = $matches[2][$i];
          }
        }
      }
    }

    // Also extract CSRF token (p_auth) from meta tags or other sources
    // if not found in the form fields.
    if (!isset($hiddenFields['p_auth'])) {
      $csrfToken = $this->extractCsrfToken($html);
      if ($csrfToken) {
        $hiddenFields['p_auth'] = $csrfToken;
      }
    }

    return $hiddenFields;
  }

  /**
   * Extracts CSRF token from HTML content.
   *
   * Liferay uses CSRF tokens (p_auth) for security. This method searches
   * multiple locations where the token might be stored:
   * 1. Meta tags in the HTML head
   * 2. JavaScript variables (Liferay.authToken)
   * 3. Form action URLs
   * 4. Hidden input fields
   * 5. URL parameters.
   *
   * @param string $html
   *   The HTML content to search for CSRF token.
   *
   * @return string|null
   *   The CSRF token if found, NULL otherwise.
   */
  private function extractCsrfToken(string $html): ?string {
    $logger = $this->loggerFactory->get('unihelp_data_pipelines');

    // Look for p_auth in meta tags - common Liferay pattern.
    if (preg_match('/<meta[^>]*name=["\']p_auth["\'][^>]*content=["\']([^"\']*)["\'][^>]*>/', $html, $matches)) {
      $logger->info('Found p_auth in meta tag: @token', ['@token' => $matches[1]]);
      return $matches[1];
    }

    // Look for Liferay.authToken JavaScript variable - another common pattern.
    if (preg_match('/Liferay\.authToken\s*=\s*["\']([^"\']+)["\']/', $html, $matches)) {
      $logger->info('Found Liferay.authToken: @token', ['@token' => $matches[1]]);
      return $matches[1];
    }

    // Look for p_auth in form action URLs specifically.
    if (preg_match('/<form[^>]*action=["\']([^"\']*p_auth=([^"\']+)[^"\']*)["\'][^>]*>/', $html, $matches)) {
      $logger->info('Found p_auth in form action URL: @token', ['@token' => $matches[2]]);
      return $matches[2];
    }

    // Look for p_auth in JavaScript variables.
    if (preg_match('/p_auth["\']?\s*[:=]\s*["\']([^"\']+)["\']/', $html, $matches)) {
      $logger->info('Found p_auth in JavaScript: @token', ['@token' => $matches[1]]);
      return $matches[1];
    }

    // Look for p_auth in hidden input fields.
    $pattern = '/<input[^>]*name=["\']p_auth["\'][^>]*value=["\']([^"\']*)["\'][^>]*>/';
    if (preg_match($pattern, $html, $matches)) {
      $logger->info('Found p_auth in hidden input: @token', ['@token' => $matches[1]]);
      return $matches[1];
    }

    // Look for p_auth in URL parameters or other patterns.
    if (preg_match('/p_auth=([^&\s"\'<>]+)/', $html, $matches)) {
      $logger->info('Found p_auth in URL parameter: @token', ['@token' => $matches[1]]);
      return $matches[1];
    }

    $logger->warning('No CSRF token found in any expected location');
    return NULL;
  }

  /**
   * Extracts CSRF token from URL parameters.
   *
   * Sometimes Liferay includes CSRF tokens directly in URLs as parameters.
   * This method extracts the p_auth parameter from a URL.
   *
   * @param string $url
   *   The URL to extract the token from.
   *
   * @return string|null
   *   The CSRF token if found, NULL otherwise.
   */
  private function extractCsrfTokenFromUrl(string $url): ?string {
    if (preg_match('/[?&]p_auth=([^&]+)/', $url, $matches)) {
      return $matches[1];
    }
    return NULL;
  }

  /**
   * Submits the login form and returns the session ID.
   *
   * This method performs the actual authentication by:
   * 1. Preparing form data with credentials and hidden fields
   * 2. Submitting the form with proper headers and cookies
   * 3. Extracting the session ID from the response.
   *
   * The method handles various response scenarios:
   * - Successful authentication with session cookies
   * - Failed authentication with error responses
   * - CSRF token validation failures
   *
   * @param string $actionUrl
   *   The form action URL.
   * @param array $hiddenFields
   *   The hidden form fields.
   * @param string $username
   *   The username.
   * @param string $password
   *   The password.
   * @param \GuzzleHttp\Cookie\CookieJarInterface $cookieJar
   *   Cookie jar to maintain session state.
   * @param string $refererUrl
   *   The referer URL for the request.
   *
   * @return string|null
   *   The session ID if successful, NULL otherwise.
   */
  private function submitLoginForm(string $actionUrl, array $hiddenFields, string $username, string $password, CookieJarInterface $cookieJar, string $refererUrl): ?string {
    $logger = $this->loggerFactory->get('unihelp_data_pipelines');

    try {
      // Log extracted hidden fields for debugging.
      $logger->info('Extracted hidden fields: @fields', ['@fields' => json_encode($hiddenFields)]);

      // Check if we have a CSRF token (p_auth) - this is critical for success.
      if (isset($hiddenFields['p_auth'])) {
        $logger->info('CSRF token (p_auth) found: @token', ['@token' => $hiddenFields['p_auth']]);
      }
      else {
        $logger->warning('No CSRF token (p_auth) found in hidden fields');
      }

      // Prepare the POST data to match the working curl request format.
      // These field names are specific to Liferay's login portlet.
      $postData = array_merge($hiddenFields, [
        // Current timestamp in milliseconds - Liferay expects this.
        '_com_liferay_login_web_portlet_LoginPortlet_formDate' => (string) (time() * 1000),
        '_com_liferay_login_web_portlet_LoginPortlet_saveLastPath' => 'false',
        '_com_liferay_login_web_portlet_LoginPortlet_redirect' => '',
        '_com_liferay_login_web_portlet_LoginPortlet_doActionAfterLogin' => 'false',
        '_com_liferay_login_web_portlet_LoginPortlet_login' => $username,
        '_com_liferay_login_web_portlet_LoginPortlet_password' => $password,
        // Changed from 'true' to 'on' to match browser behavior.
        '_com_liferay_login_web_portlet_LoginPortlet_rememberMe' => 'on',
        '_com_liferay_login_web_portlet_LoginPortlet_checkboxNames' => 'rememberMe',
      ]);

      $logger->info('Submitting form to: @url', ['@url' => $actionUrl]);
      $logger->info('POST data: @data', ['@data' => json_encode($postData)]);

      // Submit the form with browser-like headers and proper content type.
      $response = $this->httpClient->request('POST', $actionUrl, [
        'form_params' => $postData,
        'headers' => [
          'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8,application/signed-exchange;v=b3;q=0.7',
          'Accept-Language' => 'en-US,en;q=0.9',
          'Cache-Control' => 'max-age=0',
          'Connection' => 'keep-alive',
          'Content-Type' => 'application/x-www-form-urlencoded',
          'Origin' => parse_url($refererUrl, PHP_URL_SCHEME) . '://' . parse_url($refererUrl, PHP_URL_HOST),
          'Referer' => $refererUrl,
          'Sec-Fetch-Dest' => 'document',
          'Sec-Fetch-Mode' => 'navigate',
          'Sec-Fetch-Site' => 'same-origin',
          'Sec-Fetch-User' => '?1',
          'Upgrade-Insecure-Requests' => '1',
          'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
          'sec-ch-ua' => '"Chromium";v="140", "Not=A?Brand";v="24", "Google Chrome";v="140"',
          'sec-ch-ua-mobile' => '?0',
          'sec-ch-ua-platform' => '"macOS"',
        ],
        'cookies' => $cookieJar,
        // In production, certificate verification is enabled.
        // In other environments, it is disabled.
        'verify' => getenv('ENVIRONMENT_NAME') === 'production' ? TRUE : FALSE,
        // Track redirects to simulate browser behavior.
        // Cookies may be set mid-chain.
        'allow_redirects' => ['track_redirects' => TRUE],
        // Don't throw exceptions on HTTP error statuses
        // so we can inspect responses.
        'http_errors' => FALSE,
      ]);

      // Debug: Log response details for troubleshooting.
      $logger->info('Response status: @status', ['@status' => $response->getStatusCode()]);
      $logger->info('Response headers: @headers', ['@headers' => json_encode($response->getHeaders())]);

      // Handle 403 Forbidden response (likely CSRF issue).
      if ($response->getStatusCode() === 403) {
        $logger->error('403 Forbidden response - likely CSRF token issue. Check if p_auth token is present and valid.');
        $responseBody = $response->getBody()->getContents();
        $logger->error('403 Response body: @body', [
          '@body' => substr($responseBody, 0, 500),
        ]);
        return NULL;
      }

      // Prefer extracting session from
      // the cookie jar (covers cookies set during redirects).
      // This is the most reliable method as it captures
      // all cookies set during the request chain.
      $host = (string) parse_url($actionUrl, PHP_URL_HOST);
      $sessionId = $this->extractSessionIdFromJar($cookieJar, $host);
      $logger->info('Extracted session ID from cookie jar: @sessionId', ['@sessionId' => $this->truncateSessionId($sessionId)]);

      if (!$sessionId) {
        // Fallback: extract session ID from the final response headers.
        $cookies = $response->getHeader('Set-Cookie');
        $logger->info('Set-Cookie headers: @cookies', ['@cookies' => implode('; ', $cookies)]);
        $sessionId = $this->extractSessionId($cookies);
        $logger->info('Extracted session ID from Set-Cookie: @sessionId', ['@sessionId' => $this->truncateSessionId($sessionId)]);
      }

      if (!$sessionId) {
        // Check if login was successful by looking for
        // indicators in the response.
        $responseBody = $response->getBody()->getContents();
        $logger->info('No session ID from cookies, checking response body for success indicators');

        // Debug: Log a sample of the response body to see what we got.
        $responseSample = substr($responseBody, 0, 2000);
        $logger->info('Response body sample: @sample', ['@sample' => $responseSample]);

        // Check for error indicators first to identify failed logins.
        $errorIndicators = [
          'error',
          'invalid',
          'incorrect',
          'failed',
          'virhe',
          'väärä',
          'epäonnistui',
        ];

        foreach ($errorIndicators as $errorIndicator) {
          if (stripos($responseBody, $errorIndicator) !== FALSE) {
            $logger->warning('Login error detected: found "@indicator" in response', ['@indicator' => $errorIndicator]);
            break;
          }
        }

        if ($this->isLoginSuccessful($responseBody)) {
          $logger->info('Login appears successful, trying to extract session ID from body');
          // Try to extract session ID from the response body or headers.
          $sessionId = $this->extractSessionIdFromBody($responseBody);
          $logger->info('Session ID from body: @sessionId', ['@sessionId' => $this->truncateSessionId($sessionId)]);
        }
        else {
          $logger->warning('Login does not appear successful based on response content');
          // Check if we got redirected back to login page.
          if (stripos($responseBody, 'login') !== FALSE || stripos($responseBody, 'kirjaudu') !== FALSE) {
            $logger->warning('Response appears to contain login form - authentication may have failed');
          }
        }
      }

      return $sessionId;

    }
    catch (GuzzleException $e) {
      $logger->error('Guzzle exception during form submission: @message', ['@message' => $e->getMessage()]);
      return NULL;
    }
  }

  /**
   * Extracts session ID from cookie headers.
   *
   * This method looks for various session cookie patterns that Liferay
   * might use, including JSESSIONID and LFR_SESSION_STATE cookies.
   *
   * @param array $cookies
   *   Array of cookie headers.
   *
   * @return string|null
   *   The session ID if found, NULL otherwise.
   */
  private function extractSessionId(array $cookies): ?string {
    $logger = $this->loggerFactory->get('unihelp_data_pipelines');

    // Look for various session cookie patterns used by different systems.
    $sessionPatterns = [
      '/JSESSIONID=([^;]+)/i',
      '/SESSION=([^;]+)/i',
      '/PHPSESSID=([^;]+)/i',
      // Liferay session state cookies (company-specific suffix optional).
      '/LFR_SESSION_STATE(?:_\d+)?=([^;]+)/i',
    ];

    foreach ($cookies as $cookie) {
      foreach ($sessionPatterns as $pattern) {
        if (preg_match($pattern, $cookie, $matches)) {
          $logger->info('Found session cookie: @cookie', ['@cookie' => $cookie]);
          return $matches[1];
        }
      }
    }

    $logger->info('No session cookies found in: @cookies', ['@cookies' => implode(', ', $cookies)]);
    return NULL;
  }

  /**
   * Extracts session ID from response body (fallback method).
   *
   * This is a fallback method that looks for session IDs embedded in
   * JavaScript or other parts of the response body.
   *
   * @param string $responseBody
   *   The response body content.
   *
   * @return string|null
   *   The session ID if found, NULL otherwise.
   */
  private function extractSessionIdFromBody(string $responseBody): ?string {
    // Look for session ID in JavaScript or other patterns.
    if (preg_match('/JSESSIONID["\']?\s*[:=]\s*["\']?([^"\'\s,;]+)/', $responseBody, $matches)) {
      return $matches[1];
    }
    return NULL;
  }

  /**
   * Checks if login was successful based on response content.
   *
   * This method analyzes the response body to determine if authentication
   * was successful by looking for indicators like logout links or dashboard
   * content that would only appear for authenticated users.
   *
   * @param string $responseBody
   *   The response body content.
   *
   * @return bool
   *   TRUE if login appears successful, FALSE otherwise.
   */
  private function isLoginSuccessful(string $responseBody): bool {
    // Look for indicators of successful login that would only appear
    // for authenticated users.
    $successIndicators = [
      'logout',
      'Kirjaudu ulos',
      'Logout',
      'Sign out',
      'dashboard',
      'profile',
    ];

    foreach ($successIndicators as $indicator) {
      if (stripos($responseBody, $indicator) !== FALSE) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Extracts a session ID from a CookieJar.
   *
   * This method is more comprehensive than extractSessionId() as it can
   * capture cookies that were set during redirects in the request chain.
   * It filters cookies by domain to ensure we get the right session.
   *
   * @param \GuzzleHttp\Cookie\CookieJarInterface $cookieJar
   *   The shared cookie jar.
   * @param string $host
   *   Host used to filter relevant cookies.
   *
   * @return string|null
   *   The session ID if found, NULL otherwise.
   */
  private function extractSessionIdFromJar(CookieJarInterface $cookieJar, string $host): ?string {
    $cookies = $cookieJar->toArray();

    // Helper function to check if a cookie domain matches our target host.
    $matchesHost = static function (string $cookieDomain) use ($host): bool {
      $cookieDomain = ltrim($cookieDomain, '.');
      return $host === $cookieDomain || str_ends_with($host, '.' . $cookieDomain);
    };

    $candidates = [];
    foreach ($cookies as $cookie) {
      if (!isset($cookie['Name'], $cookie['Value'], $cookie['Domain'])) {
        continue;
      }
      if (!$matchesHost($cookie['Domain'])) {
        continue;
      }
      $name = $cookie['Name'];
      // Look for session cookies, prioritizing JSESSIONID.
      if ($name === 'JSESSIONID' || preg_match('/^LFR_SESSION_STATE(?:_\d+)?$/i', $name)) {
        $candidates[$name] = $cookie['Value'];
      }
    }

    // Return JSESSIONID if available, otherwise return any session cookie.
    if (isset($candidates['JSESSIONID'])) {
      return $candidates['JSESSIONID'];
    }
    foreach ($candidates as $value) {
      return $value;
    }

    return NULL;
  }

  /**
   * Checks if there's a valid stored session ID.
   *
   * This method checks Drupal's cache system for a previously stored
   * session ID from a successful authentication. The cache automatically
   * handles expiration based on the TTL set during storage.
   *
   * @return bool
   *   TRUE if there's a valid session ID stored, FALSE otherwise.
   */
  public function hasValidSession(): bool {
    $sessionId = $this->getStoredSessionId();
    return !empty($sessionId);
  }

  /**
   * Gets the stored session ID from cache.
   *
   * @return string|null
   *   The session ID if found and not expired, NULL otherwise.
   */
  public function getStoredSessionId(): ?string {
    $cacheItem = $this->cache->get(self::CACHE_KEY);
    return $cacheItem ? $cacheItem->data : NULL;
  }

  /**
   * Clears the stored session ID.
   *
   * This method removes the stored session ID from Drupal's cache system,
   * effectively logging out the user from the Flamma system.
   */
  public function clearSession(): void {
    $this->cache->delete(self::CACHE_KEY);
  }

  /**
   * Gets the remaining TTL for the current session.
   *
   * @return int|null
   *   The remaining TTL in seconds, or NULL if no session is stored.
   */
  public function getSessionTtl(): ?int {
    $cacheItem = $this->cache->get(self::CACHE_KEY);
    if (!$cacheItem) {
      return NULL;
    }

    $remainingTtl = $cacheItem->expire - time();
    return max(0, $remainingTtl);
  }

  /**
   * Truncates session ID for logging purposes to avoid logging sensitive data.
   *
   * @param string|null $sessionId
   *   The session ID to truncate.
   *
   * @return string
   *   Truncated session ID showing first 8 and last 4 characters.
   */
  private function truncateSessionId(?string $sessionId): string {
    if (empty($sessionId)) {
      return '[empty]';
    }

    $length = strlen($sessionId);
    if ($length <= 12) {
      // For short session IDs, show first 4 characters and mask the rest.
      return substr($sessionId, 0, 4) . str_repeat('*', $length - 4);
    }

    // For longer session IDs, show first 8 and last 4 characters.
    return substr($sessionId, 0, 8) . '...' . substr($sessionId, -4);
  }

}
