<?php

namespace Drupal\unihelp_webform\Plugin\WebformHandler;

use Drupal\Component\Serialization\Yaml;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Http\ClientFactory;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\file\Entity\File;
use Drupal\unihelp_webform\EfecteClient;
use Drupal\webform\Plugin\WebformElementManagerInterface;
use Drupal\webform\Plugin\WebformHandlerBase;
use Drupal\webform\WebformSubmissionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Webform handler to post service request data to Efecte.
 *
 * @WebformHandler(
 *   id = "efecte_webform_handler",
 *   label = @Translation("Efecte"),
 *   category = @Translation("Unihelp"),
 *   description = @Translation("Post data to Efecte."),
 *   cardinality = \Drupal\webform\Plugin\WebformHandlerInterface::CARDINALITY_UNLIMITED,
 *   results = \Drupal\webform\Plugin\WebformHandlerInterface::RESULTS_PROCESSED,
 *   submission = \Drupal\webform\Plugin\WebformHandlerInterface::SUBMISSION_OPTIONAL,
 * )
 */
class EfecteWebformHandler extends WebformHandlerBase {

  use StringTranslationTrait;

  /**
   * The HTTP client factory.
   */
  protected ClientFactory $httpClientFactory;

  /**
   * The webform element.
   */
  protected WebformElementManagerInterface $elementManager;

  /**
   * The UUID service.
   */
  protected UuidInterface $uuid;

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form['efecte_endpoint_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Efecte Endpoint base URL'),
      '#default_value' => $this->configuration['efecte_endpoint_url'] ?? '',
      '#required' => TRUE,
    ];

    $form['efecte_api_key'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Efecte API Key'),
      '#default_value' => $this->configuration['efecte_api_key'] ?? '',
      '#required' => TRUE,
    ];

    $form['subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Subject'),
      '#description' => $this->t('The subject line for the Efecte ticket. You can use webform tokens like [webform_submission:values:field_name].'),
      '#default_value' => $this->configuration['subject'] ?? '',
      '#maxlength' => 512,
    ];

    $form['message_body'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Message body template'),
      '#description' => $this->t('Template for the message body. You can use webform tokens like [webform_submission:values:field_name].'),
      '#default_value' => $this->configuration['message_body'] ?? '',
      '#required' => TRUE,
      '#rows' => 10,
    ];

    $form['field_mappings'] = [
      '#type' => 'webform_codemirror',
      '#title' => $this->t('Field mappings'),
      '#description' => $this->t('Define conditional field mappings based on form field values in YAML format. Leave empty if no conditional routing is needed.<br><strong>Format:</strong><pre>-
  fields:
    supportGroup: "SG-STUDENTS"
    unit: "UNIT-ACADEMIC"
  condition:
    - role: student
-
  fields:
    categoryLevel1: "CAT-123"
    supportGroup: "SG-STAFF"
    unit: "UNIT-ADMIN"
  condition:
    - role: staff
      department: IT
-
  fields:
    supportGroup: "SG-DOCTORAL"
    unit: "UNIT-RESEARCH"
  condition:
    - role: applicant_applied
      programme_applicant_applied: doctoral_programme
    - or
    - role: applicant_not_applied
      programme_applicant_not_applied: doctoral_programme
-
  fields:
    supportGroup: "SG-GENERAL"
    unit: "UNIT-GENERAL"
  # No condition = always matches (useful as fallback)</pre>Use <code>fields</code> to define fields and their values. Use <code>condition</code> array with field conditions. Include <code>or</code> as array item for OR logic. Omit <code>condition</code> to always match (useful for fallback). Priority is determined by array order (first = highest priority).'),
      '#default_value' => $this->getYamlMappings(),
      '#required' => FALSE,
      '#mode' => 'yaml',
    ];

    return $form;
  }

  /**
   * Get the current mappings in YAML format.
   *
   * @return string
   *   The YAML-encoded mappings.
   */
  private function getYamlMappings(): string {
    $mappings = $this->configuration['field_mappings'] ?? [];

    if (empty($mappings)) {
      return '';
    }

    return Yaml::encode(array_values($mappings));
  }

  /**
   * {@inheritdoc}
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ) {
    $instance = parent::create(
      $container,
      $configuration,
      $plugin_id,
      $plugin_definition,
    );
    $instance->elementManager = $container->get('plugin.manager.webform.element');
    $instance->httpClientFactory = $container->get('http_client_factory');
    $instance->uuid = $container->get('uuid');

    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(
    array &$form,
    FormStateInterface $form_state,
    WebformSubmissionInterface $webform_submission,
  ) {
    parent::validateForm($form, $form_state, $webform_submission);

    // Check for personal identity codes in form values.
    foreach ($form_state->getValues() as $key => $value) {
      if (
        is_string($value) &&
        preg_match('/\b\d{6}[+-A]\d{3}[0-9A-Z]\b/', $value)
      ) {
        $form_state->setErrorByName(
          $key,
          $this->t(
            'Personal identity codes are not allowed in form submissions. Please remove any such codes from your input.'
          ),
        );
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::validateConfigurationForm($form, $form_state);

    $yaml_value = $form_state->getValue('field_mappings');

    if (!empty($yaml_value)) {
      try {
        $mappings = Yaml::decode($yaml_value);

        if (!is_array($mappings)) {
          $form_state->setErrorByName('field_mappings', $this->t('Invalid YAML format. Must be an array of mappings.'));
          return;
        }

        // Validate each mapping.
        foreach ($mappings as $index => $mapping_config) {
          if (!is_array($mapping_config)) {
            $form_state->setErrorByName('field_mappings', $this->t('Mapping @index must be an object with keys.', ['@index' => $index + 1]));
            continue;
          }

          // Check if mapping has the 'fields' field.
          if (empty($mapping_config['fields']) || !is_array($mapping_config['fields'])) {
            $form_state->setErrorByName('field_mappings', $this->t('Mapping @index is missing required field: fields (must be an array)', ['@index' => $index + 1]));
          }

          // Check if mapping has condition array (optional).
          if (isset($mapping_config['condition'])) {
            if (!is_array($mapping_config['condition'])) {
              $form_state->setErrorByName('field_mappings', $this->t('Mapping @index: condition must be an array', ['@index' => $index + 1]));
            }
            else {
              // Validate condition array items.
              foreach ($mapping_config['condition'] as $condition_index => $condition_item) {
                if ($condition_item === 'or') {
                  // 'or' is a valid string item
                  continue;
                }
                elseif (is_array($condition_item)) {
                  // Condition object should have field conditions.
                  if (empty($condition_item)) {
                    $form_state->setErrorByName(
                      'field_mappings',
                      $this->t(
                        'Mapping @index, condition @condition_index: empty condition object',
                        ['@index' => $index + 1, '@condition_index' => $condition_index + 1]
                      ),
                    );
                  }
                }
                else {
                  $form_state->setErrorByName(
                    'field_mappings',
                    $this->t(
                      'Mapping @index, condition @condition_index: must be either "or" or a condition object',
                      ['@index' => $index + 1, '@condition_index' => $condition_index + 1]
                    ),
                  );
                }
              }
            }
          }
        }

        // Store the parsed mappings for later use in submitConfigurationForm.
        $form_state->setValue('parsed_mappings', $mappings);

      }
      catch (\Exception $e) {
        $form_state->setErrorByName('field_mappings', $this->t('Invalid YAML format: @error', ['@error' => $e->getMessage()]));
      }
    }
  }

  /**
   * Get mapped fields based on form data and field mappings.
   *
   * @param array $data
   *   The webform submission data.
   *
   * @return array
   *   Array with mapped field values.
   */
  private function getMappedFields($data): array {
    $mappings = $this->configuration['field_mappings'] ?? [];

    // Check each mapping in priority order (first = highest priority)
    foreach ($mappings as $mapping_config) {
      if (self::evaluateFieldConditions($mapping_config, $data)) {
        return $mapping_config['fields'] ?? [];
      }
    }

    return [];
  }

  /**
   * Evaluate field conditions in a mapping against form data.
   *
   * @param array $mapping_config
   *   The mapping configuration with field conditions.
   * @param array $data
   *   The webform submission data.
   *
   * @return bool
   *   TRUE if the conditions are met, or if no conditions are specified.
   */
  private static function evaluateFieldConditions($mapping_config, $data): bool {
    // If no condition is specified, always return TRUE
    // (fallback/default mapping).
    if (empty($mapping_config['condition']) || !is_array($mapping_config['condition'])) {
      return TRUE;
    }

    $condition_groups = [];
    $current_group = [];

    // Parse the condition array into groups separated by 'or'.
    foreach ($mapping_config['condition'] as $condition_item) {
      if ($condition_item === 'or') {
        // End current group and start a new one.
        if (!empty($current_group)) {
          $condition_groups[] = $current_group;
          $current_group = [];
        }
      }
      elseif (is_array($condition_item)) {
        // Add condition object to current group.
        $current_group[] = $condition_item;
      }
    }

    // Add the last group if it has conditions.
    if (!empty($current_group)) {
      $condition_groups[] = $current_group;
    }

    // Empty condition array = always match.
    if (empty($condition_groups)) {
      return TRUE;
    }

    // Evaluate each condition group (OR logic between groups)
    foreach ($condition_groups as $group) {
      // All condition objects in a group must match (AND logic within group)
      $group_matches = TRUE;
      foreach ($group as $condition_object) {
        // All field conditions in the object must match (AND logic within
        // object)
        foreach ($condition_object as $field_name => $expected_value) {
          if (!isset($data[$field_name]) || $data[$field_name] !== $expected_value) {
            $group_matches = FALSE;
            // Exit both loops if any condition fails.
            break 2;
          }
        }
      }
      // If all condition objects in the group match, the group matches.
      if ($group_matches) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Format the ticket data for Efecte.
   *
   * @param array $data
   *   The webform submission data.
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The webform submission entity.
   *
   * @return array
   *   The formatted ticket data.
   */
  private function formatTicketData($data, WebformSubmissionInterface $webform_submission): array {
    $customer = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));

    // Get the mapped fields based on conditions.
    $mapped_fields = $this->getMappedFields($data);

    // Process the subject with token replacement.
    $subject = $this->replaceTokens($this->configuration['subject'], $webform_submission);
    $subject = $this->trimSubject($subject);

    // Process the message body with token replacement including labels.
    $description = $this->replaceTokensWithLabels($this->configuration['message_body'], $webform_submission);

    // Merge base data with mapped fields.
    return [
      'customer' => $customer ?: ($data['email'] ?? ''),
      'customerEmail' => $data['email'] ?? '',
      'subject' => !empty($subject) ? $subject : $webform_submission->getWebform()->label(),
      'description' => $description,
      'contactType' => 'Aloituskanava',
    ] + $mapped_fields;
  }

  /**
   * Replace tokens with labels for webform field tokens.
   *
   * This function replaces webform field tokens with "Label: value" format.
   * For example: [webform_submission:values:first_name] becomes
   * "First name: John"
   *
   * @param string $text
   *   The text containing tokens.
   * @param \Drupal\webform\WebformSubmissionInterface $webform_submission
   *   The webform submission entity.
   *
   * @return string
   *   The text with tokens replaced including labels.
   */
  private function replaceTokensWithLabels(string $text, WebformSubmissionInterface $webform_submission): string {
    if (strpos($text, '[') === FALSE) {
      // No tokens to replace.
      return $text;
    }

    $webform = $webform_submission->getWebform();
    $elements = $webform->getElementsInitializedFlattenedAndHasValue();
    $data = $webform_submission->getData();

    // Find all webform field value tokens in the text.
    $pattern = '/\[webform_submission:values:([^\]]+)\]/';
    $matches = [];
    if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
      foreach ($matches as $match) {
        $full_token = $match[0];
        $field_name = $match[1];

        // Check if this field exists in the webform elements.
        if (!isset($elements[$field_name])) {
          // Field not found, replace with empty string.
          $text = str_replace($full_token, '', $text);
          continue;
        }

        $label = $elements[$field_name]['#title'] ?? $field_name;
        $value = $data[$field_name] ?? '';

        // If this is a select field with options, get the human-readable value.
        if (isset($elements[$field_name]['#options']) && !empty($value)) {
          $options = $elements[$field_name]['#options'];
          $value = $options[$value] ?? $value;
        }

        // Create replacement text: "Label: value" if we have a value.
        $replacement = !empty($value) ? $label . ': ' . $value : '';

        // Replace the token in the text.
        $text = str_replace($full_token, $replacement, $text);
      }
    }

    // Replace any remaining non-webform-field tokens.
    $text = $this->replaceTokens($text, $webform_submission);

    // Clean up any double line breaks or extra whitespace that might result
    // from empty token replacements.
    $text = preg_replace('/\n\s*\n/', "\n\n", $text);
    $text = trim($text);

    return $text;
  }

  /**
   * Trim subject string to ensure it ends with an alphanumeric character.
   *
   * @param string $subject
   *   The subject string to trim.
   *
   * @return string
   *   The trimmed subject string.
   */
  private function trimSubject(string $subject): string {
    $subject = trim($subject);

    // Replace multiple consecutive whitespace with single space.
    $subject = preg_replace('/\s+/u', ' ', $subject);

    // Remove any non-word characters from the end (keeps letters, numbers,
    // underscores).
    // The 'u' flag enables Unicode support for Finnish characters.
    $subject = preg_replace('/[^\w\s]+$/u', '', $subject);

    return rtrim($subject);
  }

  /**
   * Delete files by their file IDs.
   *
   * @param array $fids
   *   Array of file IDs to delete.
   */
  private static function deleteFiles(array $fids): void {
    $files = File::loadMultiple($fids);

    foreach ($files as $file) {
      $file->delete();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(
    array &$form,
    FormStateInterface $form_state,
    WebformSubmissionInterface $webform_submission,
  ) {
    $data = $webform_submission->getData();
    $webform = $webform_submission->getWebform();

    $client = new EfecteClient(
      $this->loggerFactory,
      $this->httpClientFactory,
      $this->configuration['efecte_endpoint_url'],
      $this->configuration['efecte_api_key'],
    );

    $post_data = $this->formatTicketData($data, $webform_submission);
    $post_failed = FALSE;

    // This generated ID is used to reference the ticket created in Efecte.
    $post_data['onifyId'] = $this->uuid->generate();

    // Submissions with files have to be sent one by one in separate requests.
    if (!empty($data['attachment_files'])) {
      $files = File::loadMultiple($data['attachment_files']);

      foreach ($files as $fid => $file) {
        $file_content = file_get_contents($file->getFileUri());

        if ($fid == $data['attachment_files'][0]) {
          // Post the first file with all post data.
          $post_data['attachmentFilename'] = $file->getFilename();
          $post_data['base64Attachment'] = base64_encode($file_content);
        }
        else {
          // Subsequent files only need the onifyId.
          $post_data = [
            'onifyId' => $post_data['onifyId'],
            'attachmentFilename' => $file->getFilename(),
            'base64Attachment' => base64_encode($file_content),
          ];
        }

        if (!$client->postTicket($post_data)) {
          $post_failed = TRUE;
        }
      }
    }
    // Submissions without files can be sent in a single request.
    else {
      if (!$client->postTicket($post_data)) {
        $post_failed = TRUE;
      }
    }

    if ($post_failed) {
      $this->messenger()->addError($this->t('There was an error submitting the form. Please try again later.'));
    }
    else {
      $form_state->set('efecte_submission_success', TRUE);

      // Delete files after successful submission.
      if (!empty($data['attachment_files'])) {
        self::deleteFiles($data['attachment_files']);
      }
    }

    // Set rebuild to preserve data on error or to hide form on success.
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function alterForm(
    array &$form,
    FormStateInterface $form_state,
    WebformSubmissionInterface $webform_submission,
  ) {
    // Check if we have success flag in form state.
    if ($form_state->get('efecte_submission_success')) {
      $webform = $webform_submission->getWebform();
      $message = $webform->getSetting('confirmation_message');

      // Replace the entire form with a webform status message.
      $form = [
        'status_message' => [
          '#type' => 'webform_message',
          '#message_message' => $message ?: $this->t('Your request has been sent successfully.'),
          '#message_type' => 'success',
          '#message_close' => FALSE,
          '#message_storage' => 'local',
        ],
      ];

      // Clear the success flag.
      $form_state->set('efecte_submission_success', FALSE);
    }

    // Check if this is a production handler in non-production environment.
    if (!$this->isProductionEnvironment() && $this->isProductionHandler()) {
      $environment = $this->getCurrentEnvironment();

      if ($this->isSiltaEnvironment()) {
        // Show warning in Silta environments (staging, dev).
        $this->messenger()->addWarning($this->t('Warning: Production Efecte handler is enabled in a non-production environment (@env).', [
          '@env' => $environment,
        ]));
      }
      else {
        // Disable form in local environments.
        $form['#access'] = FALSE;
        $this->messenger()->addError($this->t('This form is disabled because a production Efecte handler is enabled in a non-production environment.'));
        return;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::submitConfigurationForm($form, $form_state);
    $this->configuration['efecte_endpoint_url'] = $form_state->getValue('efecte_endpoint_url');
    $this->configuration['efecte_api_key'] = $form_state->getValue('efecte_api_key');
    $this->configuration['subject'] = $form_state->getValue('subject');
    $this->configuration['message_body'] = $form_state->getValue('message_body');

    // Process the field mappings from YAML.
    $parsed_mappings = $form_state->getValue('parsed_mappings', []);

    if (!empty($parsed_mappings)) {
      $this->configuration['field_mappings'] = array_values($parsed_mappings);
    }
    else {
      $this->configuration['field_mappings'] = [];
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getSummary(): array {
    return [
      '#markup' => $this->t('Endpoint: %url<br>Field mappings: %mappings', [
        '%url' => $this->configuration['efecte_endpoint_url'],
        '%mappings' => !empty($this->configuration['field_mappings']) ? $this->t('Enabled') : $this->t('None'),
      ]),
    ];
  }

  /**
   * Check if we're in a production environment.
   *
   * @return bool
   *   TRUE if production environment, FALSE otherwise.
   */
  private function isProductionEnvironment(): bool {
    return $this->getCurrentEnvironment() === 'production';
  }

  /**
   * Check if we're in a Silta environment.
   *
   * @return bool
   *   TRUE if Silta environment, FALSE otherwise.
   */
  private function isSiltaEnvironment(): bool {
    return !empty(getenv('SILTA_CLUSTER'));
  }

  /**
   * Get the current environment name.
   *
   * @return string
   *   The current environment name.
   */
  private function getCurrentEnvironment(): string {
    return getenv('ENVIRONMENT_NAME') ?: 'local';
  }

  /**
   * Check if this handler is configured as a production handler.
   *
   * @return bool
   *   TRUE if this appears to be a production handler.
   */
  private function isProductionHandler(): bool {
    $endpoint_url = $this->configuration['efecte_endpoint_url'] ?? '';
    $handler_id = $this->getHandlerId();

    // If endpoint contains production URL, it's a production handler.
    if (strpos($endpoint_url, 'api.helsinki.fi') !== FALSE) {
      return TRUE;
    }

    // If handler ID indicates production, treat as production handler.
    if (strpos($handler_id, 'prod') !== FALSE) {
      return TRUE;
    }

    return FALSE;
  }

}
