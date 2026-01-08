<?php

namespace Drupal\unihelp_webform;

use Drupal\Core\Http\ClientFactory;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;

/**
 * Client for posting tickets to Efecte.
 */
class EfecteClient {

  /**
   * The HTTP client.
   */
  private Client $client;

  /**
   * Constructs a new EfecteClient object.
   *
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger factory.
   * @param \Drupal\Core\Http\ClientFactory $clientFactory
   *   The HTTP client factory.
   * @param string $endpoint_url
   *   The Efecte endpoint base URL.
   * @param string $api_key
   *   The Efecte API key.
   */
  public function __construct(
    protected LoggerChannelFactoryInterface $loggerFactory,
    ClientFactory $clientFactory,
    string $endpoint_url,
    string $api_key,
  ) {
    $headers = [
      'X-Api-Key' => $api_key,
    ];
    $this->client = $clientFactory->fromOptions([
      'base_uri' => $endpoint_url,
      'headers' => $headers,
    ]);
  }

  /**
   * Post a new ticket to Efecte.
   *
   * @param array $data
   *   The ticket data in JSON (associative array) format.
   *
   * @return bool
   *   TRUE if the ticket was created successfully, FALSE otherwise.
   */
  public function postTicket($data): bool {
    $logger = $this->loggerFactory->get('unihelp_webform');

    try {
      $response = $this->client->post('ticket/post', [
        RequestOptions::JSON => $data,
      ]);

      $json_response = json_decode((string) $response->getBody());

      if (!$json_response || $json_response->status != 'success') {
        $logger->error(
          'Creating ticket for event failed with valid code but %reason.',
          ['%reason' => (string) $response->getBody()],
        );
        return FALSE;
      }

      // Log the Efecte ID if available.
      if (isset($json_response->efecteId)) {
        $logger->info(
          'Ticket created successfully with ID: %efecte_id',
          ['%efecte_id' => $json_response->efecteId]
        );
      }
      else {
        $logger->warning(
          'Ticket creation succeeded but no efecteId found in response: %response',
          ['%response' => (string) $response->getBody()],
        );
      }

      return TRUE;
    }
    catch (RequestException $e) {
      if ($e->hasResponse()) {
        $response = $e->getResponse();
        $logger->error('Creating ticket for event failed with code %code and reason %reason.', [
          '%code' => $response->getStatusCode(),
          '%reason' => $response->getReasonPhrase(),
        ]);
      }
      return FALSE;
    }
    // Catch any other unexpected exceptions.
    catch (\Exception $e) {
      $logger->error('Unexpected error while creating ticket: %message', [
        '%message' => $e->getMessage(),
      ]);
      return FALSE;
    }
  }

}
