<?php

namespace Drupal\unihelp_data_pipelines;

/**
 * Contains data pipelines utility methods which are used by the module.
 */
class Utils {

  /**
   * Accepts a value and returns its hash.
   *
   * @param string $value
   *   The value to hash.
   *
   * @return string
   *   The hash of the value.
   */
  public static function hash(string $value): string {
    return hash('sha256', $value);
  }

}
