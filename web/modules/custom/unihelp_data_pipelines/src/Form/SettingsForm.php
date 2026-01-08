<?php

declare(strict_types=1);

namespace Drupal\unihelp_data_pipelines\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configure Unihelp Data Pipelines settings for this site.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'unihelp_data_pipelines_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['unihelp_data_pipelines.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['summary_generation_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Summary Generation Prompt'),
      '#default_value' => $this->config('unihelp_data_pipelines.settings')->get('summary_generation_prompt') ?? '',
      '#description' => $this->t('The prompt template used for generating summaries of content items. The prompt should inform the AI model to output the summary in JSON format with short_summary and long_summary fields.'),
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('unihelp_data_pipelines.settings')
      ->set('summary_generation_prompt', $form_state->getValue('summary_generation_prompt'))
      ->save();
    parent::submitForm($form, $form_state);
  }

}
