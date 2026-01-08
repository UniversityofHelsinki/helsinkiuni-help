<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Site\Settings;

/**
 * Provides authentication headers for Flamma requests.
 *
 * This class implements the UnihelpDataPipelinesAuthenticationInterface
 * and is responsible for generating the authentication headers needed
 * to interact with the Flamma service.
 *
 * The authentication process is now automated using the FlammaLoginService.
 * When authentication headers are requested, this class will:
 * 1. Check if there's a valid session stored in cache
 * 2. If no valid session exists, attempt automatic authentication
 * 3. Return the appropriate authentication headers
 *
 * Session management uses Drupal's cache system with automatic expiration
 * to handle session timeouts from the Flamma/Liferay side.
 */
final class FlammaAuthentication implements UnihelpDataPipelinesAuthenticationInterface {

  /**
   * Constructs a FlammaAuthentication object.
   *
   * @param \Drupal\unihelp_data_pipelines\FlammaLoginService $loginService
   *   The Flamma login service for automatic authentication.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   Logger factory for creating log channels.
   * @param \Drupal\Core\Site\Settings $settings
   *   Drupal settings service for accessing configuration.
   */
  public function __construct(
    private readonly FlammaLoginService $loginService,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly Settings $settings,
  ) {}

  /**
   * Returns the authentication headers for Flamma requests.
   *
   * This method automatically handles authentication by:
   * 1. Checking if there's a valid session stored in cache
   * 2. If no valid session exists, attempting automatic authentication
   * 3. Returning the appropriate authentication headers.
   *
   * @return array
   *   An associative array containing the HTTP headers required for Flamma
   *   authentication. For example:
   *   [
   *     'Cookie' => 'JSESSIONID=xyz123;',
   *   ]
   */
  public function getAuthenticationHeaders(): array {
    $logger = $this->loggerFactory->get('unihelp_data_pipelines');

    // Check if we have a valid session stored.
    if ($this->loginService->hasValidSession()) {
      $sessionId = $this->loginService->getStoredSessionId();
      $ttl = $this->loginService->getSessionTtl();
      return [
        'Cookie' => 'JSESSIONID=' . $sessionId . ';',
      ];
    }

    // No valid session found, attempt automatic authentication.
    $logger->info('No valid Flamma session found, attempting automatic authentication');

    // Get Flamma credentials from Drupal settings.
    $baseUrl = $this->getFlammaBaseUrl();
    $username = $this->getFlammaUsername();
    $password = $this->getFlammaPassword();

    if (!$baseUrl || !$username || !$password) {
      $logger->error('Flamma credentials not configured. Please set FLAMMA_BASE_URL, FLAMMA_USERNAME, and FLAMMA_PASSWORD environment variables.');
      return [];
    }

    // Attempt authentication with configurable TTL.
    // You can customize the TTL based on your Flamma session timeout.
    $sessionTtl = $this->getSessionTtl();
    if ($this->loginService->authenticate($baseUrl, $username, $password, $sessionTtl)) {
      $sessionId = $this->loginService->getStoredSessionId();
      return [
        'Cookie' => 'JSESSIONID=' . $sessionId . ';',
      ];
    }

    $logger->error('Failed to authenticate with Flamma automatically');
    return [];
  }

  /**
   * Gets the Flamma base URL from Drupal settings.
   *
   * @return string|null
   *   The Flamma base URL if configured, NULL otherwise.
   */
  private function getFlammaBaseUrl(): ?string {
    return $this->settings->get('flamma')['base_url'] ?? NULL;
  }

  /**
   * Gets the Flamma username from Drupal settings.
   *
   * @return string|null
   *   The Flamma username if configured, NULL otherwise.
   */
  private function getFlammaUsername(): ?string {
    return $this->settings->get('flamma')['username'] ?? NULL;
  }

  /**
   * Gets the Flamma password from Drupal settings.
   *
   * @return string|null
   *   The Flamma password if configured, NULL otherwise.
   */
  private function getFlammaPassword(): ?string {
    return $this->settings->get('flamma')['password'] ?? NULL;
  }

  /**
   * Gets the session TTL from Drupal settings or uses default.
   *
   * @return int|null
   *   The session TTL in seconds, or NULL to use default.
   */
  private function getSessionTtl(): ?int {
    return $this->settings->get('flamma')['session_ttl'] ?? NULL;
  }

}
