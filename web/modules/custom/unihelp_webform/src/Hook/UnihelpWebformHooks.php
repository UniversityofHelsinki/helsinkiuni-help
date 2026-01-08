<?php

namespace Drupal\unihelp_webform\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\webform\WebformSubmissionForm;

/**
 * Hook implementations for unihelp_webform.
 */
class UnihelpWebformHooks {

  /**
   * Constructs a new UnihelpWebformHooks object.
   */
  public function __construct(
    protected MessengerInterface $messenger,
    protected LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  #[Hook('webform_submission_form_alter')]
  /**
   * Implements hook_webform_submission_form_alter().
   */
  public function webformSubmissionFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $form_object = $form_state->getFormObject();

    if (!$form_object instanceof WebformSubmissionForm) {
      return;
    }

    // Attach analytics library if form has analytics tracking attributes.
    if ($this->shouldAttachAnalytics($form)) {
      $form['#attached']['library'][] = 'unihelp_webform/analytics';
    }
  }

  /**
   * Checks if analytics library should be attached to the form.
   *
   * @param array $form
   *   The form array.
   *
   * @return bool
   *   TRUE if analytics should be attached, FALSE otherwise.
   */
  protected function shouldAttachAnalytics(array $form): bool {
    return isset($form['#attributes']['data-analytics-category']);
  }

}
