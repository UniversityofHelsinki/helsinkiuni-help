<?php

namespace Drupal\Tests\unihelp_webform\Unit;

use Drupal\Tests\UnitTestCase;
use Drupal\unihelp_webform\EfecteClient;
use Drupal\Core\Http\ClientFactory;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Unit tests for EfecteClient.
 *
 * @coversDefaultClass \Drupal\unihelp_webform\EfecteClient
 * @group unihelp_webform
 */
class EfecteClientTest extends UnitTestCase {

  /**
   * The logger factory mock.
   */
  protected LoggerChannelFactoryInterface|MockObject $loggerFactory;

  /**
   * The logger mock.
   */
  protected LoggerChannelInterface|MockObject $logger;

  /**
   * The HTTP client factory mock.
   */
  protected ClientFactory|MockObject $clientFactory;

  /**
   * The HTTP client mock.
   */
  protected Client|MockObject $httpClient;

  /**
   * The Efecte client under test.
   */
  protected EfecteClient $efecteClient;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->logger = $this->createMock(LoggerChannelInterface::class);
    $this->loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $this->loggerFactory->method('get')->willReturn($this->logger);

    $this->httpClient = $this->createMock(Client::class);
    $this->clientFactory = $this->createMock(ClientFactory::class);
    $this->clientFactory->method('fromOptions')->willReturn($this->httpClient);

    $this->efecteClient = new EfecteClient(
      $this->loggerFactory,
      $this->clientFactory,
      'https://mock-api.com',
      'test-api-key'
    );
  }

  /**
   * Tests successful ticket creation.
   *
   * @covers ::postTicket
   */
  public function testPostTicketSuccess(): void {
    $ticket_data = [
      'title' => 'Test Ticket',
      'description' => 'Test Description',
    ];

    $response_body = json_encode([
      'status' => 'success',
      'efecteId' => 'TICKET-12345',
    ]);

    $response = new Response(200, [], $response_body);
    $this->httpClient->expects($this->once())
      ->method('post')
      ->with('ticket/post', $this->anything())
      ->willReturn($response);

    $this->logger->expects($this->once())
      ->method('info')
      ->with('Ticket created successfully with ID: %efecte_id', ['%efecte_id' => 'TICKET-12345']);

    $result = $this->efecteClient->postTicket($ticket_data);
    $this->assertTrue($result);
  }

  /**
   * Tests failed ticket creation with error status.
   *
   * @covers ::postTicket
   */
  public function testPostTicketFailureErrorStatus(): void {
    $ticket_data = ['title' => 'Test Ticket'];

    $response_body = json_encode([
      'status' => 'error',
      'message' => 'Invalid data',
    ]);

    $response = new Response(200, [], $response_body);
    $this->httpClient->expects($this->once())
      ->method('post')
      ->willReturn($response);

    $this->logger->expects($this->once())
      ->method('error')
      ->with('Creating ticket for event failed with valid code but %reason.', $this->anything());

    $result = $this->efecteClient->postTicket($ticket_data);
    $this->assertFalse($result);
  }

  /**
   * Tests HTTP exception handling.
   *
   * @covers ::postTicket
   */
  public function testPostTicketHttpException(): void {
    $ticket_data = ['title' => 'Test Ticket'];

    $request = new Request('POST', 'ticket/post');
    $response = new Response(500, [], 'Internal Server Error');
    $exception = new RequestException('Server Error', $request, $response);

    $this->httpClient->expects($this->once())
      ->method('post')
      ->willThrowException($exception);

    $this->logger->expects($this->once())
      ->method('error')
      ->with('Creating ticket for event failed with code %code and reason %reason.', [
        '%code' => 500,
        '%reason' => 'Internal Server Error',
      ]);

    $result = $this->efecteClient->postTicket($ticket_data);
    $this->assertFalse($result);
  }

  /**
   * Tests successful response without efecteId.
   *
   * @covers ::postTicket
   */
  public function testPostTicketSuccessWithoutEfecteId(): void {
    $ticket_data = ['title' => 'Test Ticket'];

    $response_body = json_encode(['status' => 'success']);
    $response = new Response(200, [], $response_body);
    $this->httpClient->expects($this->once())
      ->method('post')
      ->willReturn($response);

    $this->logger->expects($this->once())
      ->method('warning')
      ->with('Ticket creation succeeded but no efecteId found in response: %response', $this->anything());

    $result = $this->efecteClient->postTicket($ticket_data);
    $this->assertTrue($result);
  }

}
