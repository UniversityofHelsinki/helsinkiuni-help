<?php

declare(strict_types=1);

namespace Drupal\unihelp_configuration\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\State\StateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Returns responses for Unihelp Configuration routes.
 */
final class UnihelpConfigurationController extends ControllerBase {

  /**
   * The controller constructor.
   */
  public function __construct(
    private readonly StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('state'),
    );
  }

  /**
   * Gets the excluded URLs from state.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   The JSON response containing excluded URLs.
   */
  public function getExcludedUrls(): JsonResponse {
    $excluded_urls = $this->state->get('unihelp.excluded_urls', []);
    if (!is_array($excluded_urls)) {
      $excluded_urls = [];
    }

    return new JsonResponse(['excluded_urls' => $excluded_urls]);
  }

}
