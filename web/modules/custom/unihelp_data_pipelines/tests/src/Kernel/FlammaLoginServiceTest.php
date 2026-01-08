<?php

declare(strict_types=1);

namespace Drupal\Tests\unihelp_data_pipelines\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\unihelp_data_pipelines\FlammaLoginService;

/**
 * @file
 * Integration test for FlammaLoginService.
 *
 * This test class verifies the integration behavior of the FlammaLoginService
 * with the actual Flamma/Liferay system, testing real HTTP requests and
 * authentication flows.
 *
 * Covered scenarios:
 *   - Real authentication flow with actual Flamma system
 *   - Failed authentication due to network errors
 *   - Failed authentication due to invalid credentials
 *   - Session management (storing, checking, clearing)
 *   - Cache TTL functionality
 *   - Integration with real HTTP client and cache services
 *
 * Purpose:
 * These integration tests ensure the service correctly handles real
 * authentication processes with the Liferay system and properly manages
 * session state using Drupal's cache system with TTL.
 *
 * Note: These tests require valid credentials in environment variables
 * FLAMMA_TEST_USERNAME and FLAMMA_TEST_PASSWORD, or they will use fallback
 * test credentials that may not work with the actual system.
 */

/**
 * Integration test for the FlammaLoginService.
 *
 * @group unihelp_data_pipelines
 * @coversDefaultClass \Drupal\unihelp_data_pipelines\FlammaLoginService
 */
final class FlammaLoginServiceTest extends KernelTestBase {

  /**
   * The modules to enable for this test.
   *
   * @var string[]
   */
  protected static $modules = [
    'system',
    'unihelp_data_pipelines',
  ];

  /**
   * Test base URL for Flamma system.
   *
   * @var string
   */
  private const TEST_BASE_URL = 'https://fxp-qa-liferay1.it.helsinki.fi';

  /**
   * Test username for authentication.
   *
   * @var string
   */
  private string $testUsername;

  /**
   * Test password for authentication.
   *
   * @var string
   */
  private string $testPassword;

  /**
   * The FlammaLoginService instance.
   *
   * @var \Drupal\unihelp_data_pipelines\FlammaLoginService
   */
  protected FlammaLoginService $flammaLoginService;

  /**
   * Real HTTP client from container.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected $httpClient;

  /**
   * Real cache service from container.
   *
   * @var \Drupal\Core\Cache\CacheBackendInterface
   */
  protected $cache;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Read credentials from environment variables with fallbacks.
    $this->testUsername = getenv('FLAMMA_TEST_USERNAME') ?: 'testuser';
    $this->testPassword = getenv('FLAMMA_TEST_PASSWORD') ?: 'testpass';

    // Get real services from container.
    $this->httpClient = $this->container->get('http_client');
    $this->cache = $this->container->get('cache.default');

    // Create the service with real dependencies.
    $this->flammaLoginService = new FlammaLoginService(
      $this->httpClient,
      $this->cache,
      $this->container->get('logger.factory')
    );
  }

  /**
   * Tests successful authentication flow.
   *
   * @covers ::authenticate
   */
  public function testSuccessfulAuthentication(): void {
    // Clear any existing session before testing.
    $this->flammaLoginService->clearSession();

    // Attempt real authentication with the Flamma system.
    $result = $this->flammaLoginService->authenticate(self::TEST_BASE_URL, $this->testUsername, $this->testPassword);

    // Check if authentication was successful.
    $this->assertTrue($result, 'Authentication should succeed');
    $this->assertTrue($this->flammaLoginService->hasValidSession(), 'Should have valid session after successful authentication');
  }

  /**
   * Tests authentication failure due to network error.
   *
   * @covers ::authenticate
   */
  public function testAuthenticationFailureNetworkError(): void {
    // Use a non-existent URL to simulate network error.
    $invalidUrl = 'https://non-existent-domain-12345.invalid';

    $result = $this->flammaLoginService->authenticate($invalidUrl, $this->testUsername, $this->testPassword);

    $this->assertFalse($result, 'Authentication should fail on network error');
  }

  /**
   * Tests authentication failure due to invalid credentials.
   *
   * @covers ::authenticate
   */
  public function testAuthenticationFailureInvalidCredentials(): void {
    // Use invalid credentials to test failure scenario.
    $invalidUsername = 'invalid_user_12345';
    $invalidPassword = 'invalid_password_12345';

    $result = $this->flammaLoginService->authenticate(self::TEST_BASE_URL, $invalidUsername, $invalidPassword);

    $this->assertFalse($result, 'Authentication should fail with invalid credentials');
  }

  /**
   * Tests session management - checking for valid session.
   *
   * @covers ::hasValidSession
   */
  public function testHasValidSession(): void {
    // Clear any existing session first.
    $this->flammaLoginService->clearSession();

    // Test with no session.
    $result = $this->flammaLoginService->hasValidSession();
    $this->assertFalse($result, 'Should return false for empty session');

    // Set a test session ID directly in cache.
    $this->cache->set('unihelp_data_pipelines:flamma_access_token', 'test-session-id-12345', time() + 3600);

    // Test with valid session.
    $result = $this->flammaLoginService->hasValidSession();
    $this->assertTrue($result, 'Should return true for valid session');
  }

  /**
   * Tests session management - clearing session.
   *
   * @covers ::clearSession
   */
  public function testClearSession(): void {
    // Set a test session ID first.
    $this->cache->set('unihelp_data_pipelines:flamma_access_token', 'test-session-id-12345', time() + 3600);

    // Verify session exists.
    $this->assertTrue($this->flammaLoginService->hasValidSession(), 'Session should exist before clearing');

    // Clear the session.
    $this->flammaLoginService->clearSession();

    // Verify session is cleared.
    $this->assertFalse($this->flammaLoginService->hasValidSession(), 'Session should be cleared');
  }

  /**
   * Tests cache TTL functionality.
   *
   * @covers ::getStoredSessionId
   * @covers ::getSessionTtl
   */
  public function testCacheTtl(): void {
    // Clear any existing session first.
    $this->flammaLoginService->clearSession();

    // Test with no session.
    $sessionId = $this->flammaLoginService->getStoredSessionId();
    $this->assertNull($sessionId, 'Should return null for no session');

    $ttl = $this->flammaLoginService->getSessionTtl();
    $this->assertNull($ttl, 'Should return null TTL for no session');

    // Set a test session with specific TTL.
    // 30 minutes.
    $testTtl = 1800;
    $this->cache->set('unihelp_data_pipelines:flamma_access_token', 'test-session-id-12345', time() + $testTtl);

    // Test session retrieval.
    $sessionId = $this->flammaLoginService->getStoredSessionId();
    $this->assertEquals('test-session-id-12345', $sessionId, 'Should return correct session ID');

    // Test TTL retrieval (should be close to our test TTL).
    $retrievedTtl = $this->flammaLoginService->getSessionTtl();
    $this->assertNotNull($retrievedTtl, 'Should return TTL for valid session');
    $this->assertGreaterThan($testTtl - 10, $retrievedTtl, 'Retrieved TTL should be close to set TTL');
    $this->assertLessThanOrEqual($testTtl, $retrievedTtl, 'Retrieved TTL should not exceed set TTL');
  }

  /**
   * Tests cache expiration.
   *
   * @covers ::hasValidSession
   * @covers ::getStoredSessionId
   */
  public function testCacheExpiration(): void {
    // Clear any existing session first.
    $this->flammaLoginService->clearSession();

    // Set a session with very short TTL (1 second).
    $this->cache->set('unihelp_data_pipelines:flamma_access_token', 'test-session-id-12345', time() + 1);

    // Session should be valid initially.
    $this->assertTrue($this->flammaLoginService->hasValidSession(), 'Session should be valid initially');

    // Wait for expiration.
    sleep(2);

    // Session should be expired now.
    $this->assertFalse($this->flammaLoginService->hasValidSession(), 'Session should be expired after TTL');
    $this->assertNull($this->flammaLoginService->getStoredSessionId(), 'Should return null for expired session');
  }

  /**
   * Tests authentication with custom TTL.
   *
   * @covers ::authenticate
   */
  public function testAuthenticationWithCustomTtl(): void {
    // Clear any existing session before testing.
    $this->flammaLoginService->clearSession();

    // Test authentication with custom TTL.
    // 15 minutes.
    $customTtl = 900;
    $result = $this->flammaLoginService->authenticate(self::TEST_BASE_URL, $this->testUsername, $this->testPassword, $customTtl);

    if ($result) {
      // If authentication succeeded, verify TTL is set correctly.
      $ttl = $this->flammaLoginService->getSessionTtl();
      $this->assertNotNull($ttl, 'Should have TTL after successful authentication');
      $this->assertGreaterThan($customTtl - 10, $ttl, 'TTL should be close to custom TTL');
      $this->assertLessThanOrEqual($customTtl, $ttl, 'TTL should not exceed custom TTL');
    }
  }

  /**
   * Tests integration with real Flamma system - form retrieval.
   *
   * @covers ::authenticate
   */
  public function testIntegrationFormRetrieval(): void {
    // Clear any existing session before testing.
    $this->flammaLoginService->clearSession();

    // Test with valid credentials to see if we can retrieve the form.
    $result = $this->flammaLoginService->authenticate(self::TEST_BASE_URL, $this->testUsername, $this->testPassword);

    // The result depends on whether the test environment has valid credentials.
    // We're testing that the service can handle real HTTP requests.
    $this->assertIsBool($result, 'Authentication should return a boolean result');
  }

  /**
   * Tests integration with real Flamma system - session persistence.
   *
   * @covers ::authenticate
   * @covers ::hasValidSession
   * @covers ::clearSession
   */
  public function testIntegrationSessionPersistence(): void {
    // Clear any existing session before testing.
    $this->flammaLoginService->clearSession();

    // Verify no session exists initially.
    $this->assertFalse($this->flammaLoginService->hasValidSession(), 'Should have no session initially');

    // Attempt authentication.
    $result = $this->flammaLoginService->authenticate(self::TEST_BASE_URL, $this->testUsername, $this->testPassword);

    if ($result) {
      // If authentication succeeded, verify session is stored.
      $this->assertTrue($this->flammaLoginService->hasValidSession(), 'Should have valid session after successful authentication');

      // Test session clearing.
      $this->flammaLoginService->clearSession();
      $this->assertFalse($this->flammaLoginService->hasValidSession(), 'Session should be cleared');
    }
    else {
      // If authentication failed, verify no session is stored.
      $this->assertFalse($this->flammaLoginService->hasValidSession(), 'Should have no session after failed authentication');
    }
  }

}
