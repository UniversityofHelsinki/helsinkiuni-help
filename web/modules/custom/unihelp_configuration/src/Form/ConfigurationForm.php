<?php

declare(strict_types=1);

namespace Drupal\unihelp_configuration\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\State;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides the Unihelp site Configuration form.
 *
 * Contains configuration controls for various Unihelp features.
 */
final class ConfigurationForm extends FormBase {

  /**
   * Constructs a ConfigurationForm object.
   *
   * @param \Drupal\Core\State\State $state
   *   The state service.
   */
  public function __construct(
    private readonly State $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('state'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'unihelp_configuration_configuration';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['search_filters_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable search filters'),
      '#default_value' => $this->state->get('unihelp.search_filters_enabled', TRUE),
    ];

    $form['ai_summary_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable AI summaries'),
      '#default_value' => $this->state->get('unihelp.ai_summary_enabled', TRUE),
    ];

    $form['excluded_urls'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Excluded URLs'),
      '#description' => $this->t('Enter one URL per line.'),
      '#default_value' => implode("\n", $this->state->get('unihelp.excluded_urls', [])),
      '#rows' => 5,
    ];

    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Save configuration'),
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $urls = $form_state->getValue('excluded_urls');

    $url_lines = [];

    foreach (explode("\n", $urls) as $line) {
      $trimmed = trim($line);
      if (!empty($trimmed)) {
        $url_lines[] = $trimmed;
      }
    }

    foreach ($url_lines as $line_number => $url) {
      if (!filter_var($url, FILTER_VALIDATE_URL)) {
        $form_state->setErrorByName('excluded_urls',
          $this->t('Invalid URL on line @line: @url', [
            '@line' => $line_number + 1,
            '@url' => $url,
          ])
        );
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->messenger()->addStatus($this->t('The configuration has been saved.'));

    $this->state->set('unihelp.search_filters_enabled', (bool) $form_state->getValue('search_filters_enabled'));
    $this->state->set('unihelp.ai_summary_enabled', (bool) $form_state->getValue('ai_summary_enabled'));

    // Process excluded URLs.
    $urls = $form_state->getValue('excluded_urls');

    $url_list = [];

    if (!empty($urls)) {
      foreach (explode("\n", $urls) as $line) {
        $trimmed = trim($line);
        if (!empty($trimmed)) {
          $url_list[] = $trimmed;
        }
      }
    }

    $this->state->set('unihelp.excluded_urls', $url_list);
  }

}
