<?php

namespace Drupal\Tests\unihelp\Kernel;

use Drupal\KernelTests\KernelTestBase;

/**
 * @file
 * Kernel test: Queue API basics (enqueue/claim/delete) with no entities.
 *
 * This is a minimal kernel test example:
 * - Boots the Drupal kernel.
 * - Uses a core service from the container (queue).
 * - Enqueues items, claims them for "processing", and deletes them.
 *
 * No nodes, users, or custom entities are created. Only the "system" module
 * is required, so the test is fast and stable.
 *
 * @group unihelp_examples
 */

/**
 * Tests for the Queue API basics.
 */
final class QueueApiKernelTest extends KernelTestBase {

  /**
   * Keep the module list tiny so the test is quick and generic.
   *
   * @var string[]
   */
  protected static $modules = [
    'system',
  ];

  /**
   * Tests the Queue API basics.
   */
  public function testQueueEnqueueClaimDelete(): void {
    /** @var \Drupal\Core\Queue\QueueFactory $queue_factory */
    $queue_factory = $this->container->get('queue');

    $queue_name = 'unihelp_demo_queue';
    $queue = $queue_factory->get($queue_name);

    // Enqueue two lightweight items.
    $queue->createItem(['type' => 'job', 'id' => 101]);
    $queue->createItem(['type' => 'job', 'id' => 102]);

    // Claim/process first item.
    $item1 = $queue->claimItem();
    $this->assertIsObject($item1);
    $this->assertNotFalse($item1, 'First item can be claimed.');
    $this->assertEquals(101, $item1->data['id']);
    $queue->deleteItem($item1);

    // Claim/process second item.
    $item2 = $queue->claimItem();
    $this->assertIsObject($item2);
    $this->assertNotFalse($item2, 'Second item can be claimed.');
    $this->assertEquals(102, $item2->data['id']);
    $queue->deleteItem($item2);

    // Queue should now be empty.
    $this->assertFalse($queue->claimItem(), 'No items left to claim.');
  }

}
