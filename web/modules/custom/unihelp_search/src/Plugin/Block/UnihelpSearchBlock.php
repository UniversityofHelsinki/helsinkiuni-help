<?php

namespace Drupal\unihelp_search\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\State;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides an UniHelp Search block.
 *
 * @Block(
 *   id = "unihelp_search_block",
 *   admin_label = @Translation("UniHelp Search"),
 *   category = @Translation("UniHelp")
 * )
 */
class UnihelpSearchBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Language Manager service.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected $languageManager;

  /**
   * State service.
   *
   * @var \Drupal\Core\State\State
   */
  protected $state;

  /**
   * Constructs a new UnihelpSearchBlock instance.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, LanguageManagerInterface $language_manager, State $state) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->languageManager = $language_manager;
    $this->state = $state;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('language_manager'),
      $container->get('state'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    $langcode = $this->languageManager->getCurrentLanguage()->getId();

    return [
      '#theme' => 'unihelp_search',
      '#attached' => [
        'drupalSettings' => [
          'search' => [
            'langcode' => $langcode,
            'base_url' => Settings::get('unihelp_search_api_base_url', ''),
            'search_filters_enabled' => $this->state->get('unihelp.search_filters_enabled', TRUE),
            'ai_summary_enabled' => $this->state->get('unihelp.ai_summary_enabled', TRUE),
          ],
        ],
      ],
    ];
  }

}
