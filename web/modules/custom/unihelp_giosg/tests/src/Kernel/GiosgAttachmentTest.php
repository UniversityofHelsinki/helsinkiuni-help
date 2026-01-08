<?php

declare(strict_types=1);

namespace Drupal\Tests\unihelp_giosg\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Core\Routing\AdminContext;

/**
 * @file
 * Kernel test for Giosg widget attachment logic.
 *
 * This test class verifies that the Giosg widget library is correctly
 * attached to non-administrative pages and excluded from administrative pages.
 *
 * Covered scenarios:
 *   - Library is attached on regular content pages
 *   - Library is NOT attached on administrative pages
 *   - Admin route detection works correctly
 *   - Hook implementation follows Drupal best practices
 *
 * Purpose:
 * These tests ensure the module correctly identifies admin vs non-admin
 * contexts and attaches the widget library appropriately without interfering
 * with the administrative interface.
 */

/**
 * Tests for the Giosg widget attachment behavior.
 *
 * @group unihelp_giosg
 * @coversDefaultClass \Drupal\unihelp_giosg
 */
final class GiosgAttachmentTest extends KernelTestBase {

  /**
   * The modules to enable for this test.
   *
   * @var string[]
   */
  protected static $modules = [
    'system',
    'user',
    'unihelp_giosg',
  ];

  /**
   * The admin context service.
   *
   * @var \Drupal\Core\Routing\AdminContext
   */
  protected AdminContext $adminContext;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Get the admin context service from container.
    $this->adminContext = $this->container->get('router.admin_context');
  }

  /**
   * Tests that the library is attached on non-admin pages.
   *
   * @covers ::unihelp_giosg_page_attachments
   */
  public function testLibraryAttachedOnNonAdminPages(): void {
    // Simulate a non-admin page by creating attachments array.
    $attachments = [];

    // Mock the admin context to return false (non-admin page).
    $admin_context = $this->createMock(AdminContext::class);
    $admin_context->expects($this->any())
      ->method('isAdminRoute')
      ->willReturn(FALSE);

    // Replace the service in the container.
    $this->container->set('router.admin_context', $admin_context);

    // Call the hook implementation.
    unihelp_giosg_page_attachments($attachments);

    // Assert that the library was attached.
    $this->assertArrayHasKey('#attached', $attachments, 'Attachments array should have #attached key');
    $this->assertArrayHasKey('library', $attachments['#attached'], 'Attachments should have library key');
    $this->assertContains(
      'unihelp_giosg/giosg_widget',
      $attachments['#attached']['library'],
      'Giosg widget library should be attached on non-admin pages'
    );
  }

  /**
   * Tests that the library is NOT attached on admin pages.
   *
   * @covers ::unihelp_giosg_page_attachments
   */
  public function testLibraryNotAttachedOnAdminPages(): void {
    // Simulate an admin page by creating attachments array.
    $attachments = [];

    // Mock the admin context to return true (admin page).
    $admin_context = $this->createMock(AdminContext::class);
    $admin_context->expects($this->any())
      ->method('isAdminRoute')
      ->willReturn(TRUE);

    // Replace the service in the container.
    $this->container->set('router.admin_context', $admin_context);

    // Call the hook implementation.
    unihelp_giosg_page_attachments($attachments);

    // Assert that the library was NOT attached.
    if (isset($attachments['#attached']['library'])) {
      $this->assertNotContains(
        'unihelp_giosg/giosg_widget',
        $attachments['#attached']['library'],
        'Giosg widget should NOT be attached on admin pages'
      );
    }
    else {
      // If library key doesn't exist, nothing was attached.
      $this->addToAssertionCount(1);
    }
  }

  /**
   * Tests that the library definition exists and is valid.
   *
   * @covers ::unihelp_giosg_page_attachments
   */
  public function testLibraryDefinitionExists(): void {
    // Get the library discovery service.
    $library_discovery = $this->container->get('library.discovery');

    // Get the library definition.
    $library = $library_discovery->getLibraryByName('unihelp_giosg', 'giosg_widget');

    // Assert that the library exists.
    $this->assertNotFalse($library, 'Giosg widget library should be defined');
    $this->assertIsArray($library, 'Library definition should be an array');
    $this->assertArrayHasKey('js', $library, 'Library should have JavaScript files');
  }

  /**
   * Tests multiple calls to page attachments.
   *
   * Ensures that calling the hook multiple times doesn't cause issues.
   *
   * @covers ::unihelp_giosg_page_attachments
   */
  public function testMultipleAttachmentCalls(): void {
    // Mock the admin context to return false (non-admin page).
    $admin_context = $this->createMock(AdminContext::class);
    $admin_context->expects($this->any())
      ->method('isAdminRoute')
      ->willReturn(FALSE);

    // Replace the service in the container.
    $this->container->set('router.admin_context', $admin_context);

    // First call.
    $attachments1 = [];
    unihelp_giosg_page_attachments($attachments1);
    $this->assertContains(
      'unihelp_giosg/giosg_widget',
      $attachments1['#attached']['library'],
      'Library should be attached on first call'
    );

    // Second call.
    $attachments2 = [];
    unihelp_giosg_page_attachments($attachments2);
    $this->assertContains(
      'unihelp_giosg/giosg_widget',
      $attachments2['#attached']['library'],
      'Library should be attached on second call'
    );

    // Both should have the same result.
    $this->assertEquals(
      $attachments1['#attached']['library'],
      $attachments2['#attached']['library'],
      'Multiple calls should produce consistent results'
    );
  }

  /**
   * Tests that existing attachments are preserved.
   *
   * Ensures that the hook doesn't overwrite existing attachments.
   *
   * @covers ::unihelp_giosg_page_attachments
   */
  public function testExistingAttachmentsPreserved(): void {
    // Mock the admin context to return false (non-admin page).
    $admin_context = $this->createMock(AdminContext::class);
    $admin_context->expects($this->any())
      ->method('isAdminRoute')
      ->willReturn(FALSE);

    // Replace the service in the container.
    $this->container->set('router.admin_context', $admin_context);

    // Create attachments with existing libraries.
    $attachments = [
      '#attached' => [
        'library' => [
          'core/drupal',
          'some_other_module/some_library',
        ],
      ],
    ];

    // Call the hook implementation.
    unihelp_giosg_page_attachments($attachments);

    // Assert that existing libraries are preserved.
    $this->assertContains(
      'core/drupal',
      $attachments['#attached']['library'],
      'Existing library should be preserved'
    );
    $this->assertContains(
      'some_other_module/some_library',
      $attachments['#attached']['library'],
      'Existing library should be preserved'
    );

    // Assert that the Giosg library was added.
    $this->assertContains(
      'unihelp_giosg/giosg_widget',
      $attachments['#attached']['library'],
      'Giosg widget library should be added to existing attachments'
    );

    // Assert that we have exactly 3 libraries.
    $this->assertCount(
      3,
      $attachments['#attached']['library'],
      'Should have all three libraries attached'
    );
  }

}
