<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines;

/**
 * Interface for Unihelp Data Pipelines authentication service.
 */
interface UnihelpDataPipelinesAuthenticationInterface {

  /**
   * Generate authentication headers for the Unihelp Data Pipelines requests.
   *
   * @return array
   *   An array of authentication headers.
   */
  public function getAuthenticationHeaders(): array;

}
