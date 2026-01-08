<?php

// phpcs:ignoreFile

/**
 * @file
 * Drupal site-specific configuration file.
 */

// Database settings, overridden per environment.
$databases['default']['default'] = [
  'database' => getenv('DB_NAME'),
  'username' => getenv('DB_USER'),
  'password' => getenv('DB_PASS'),
  'prefix' => '',
  'host' => getenv('DB_HOST'),
  'port' => '3306',
  'driver' => 'mysql',
];

// Salt for one-time login links, cancel links, form tokens, etc.
$settings['hash_salt'] = getenv('HASH_SALT');

// Public files path.
$settings['file_public_path']  = 'sites/default/files';

// Stage File Proxy origin site.
// $config['stage_file_proxy.settings']['origin'] = 'https://production.unihelp.finland.wdr.io';

// Load services definition file.
// Note: settings.silta.php defines Monolog services override via silta.services.yml.
// @see: https://github.com/wunderio/charts/blob/master/drupal/files/silta.services.yml
$settings['container_yamls'][] = DRUPAL_ROOT . '/sites/services.yml';

// The default list of directories that will be ignored by Drupal's file API.
$settings['file_scan_ignore_directories'] = [
  'node_modules',
  'bower_components',
];

// Varnish Purge configuration.
if (getenv('VARNISH_ADMIN_HOST')) {
  $config['varnish_purger.settings.c6013ef2d0']['hostname'] = trim(getenv('VARNISH_ADMIN_HOST'));
  $config['varnish_purger.settings.c6013ef2d0']['port'] = '80';
}

// Symfony Mailer configuration.
// @see: https://www.drupal.org/node/3369935
$config['system.mail']['interface'] = [ 'default' => 'symfony_mailer' ];

// Default SMTP settings.
$smtp_address_parts = explode(':', getenv('SMTP_ADDRESS'));
if (!empty($smtp_address_parts[0]) && !empty($smtp_address_parts[1])) {
  $config['system.mail']['mailer_dsn'] = [
    'scheme' => 'smtp',
    'host' => $smtp_address_parts[0],
    'port' => $smtp_address_parts[1],
  ];
}

// Location of the site configuration files.
$settings['config_sync_directory'] = '../config/sync';

// Elasticsearch configuration.
if (getenv('ELASTICSEARCH_HOST')) {
  // Data pipeline module configuration.
  $config['data_pipelines.dataset_destination.elasticsearch']['destinationSettings']['url'] = 'http://' . getenv('ELASTICSEARCH_HOST') . ':9200';

  // Elasticsearch helper module configuration.
  $config['elasticsearch_helper.settings']['hosts'][0]['host'] = getenv('ELASTICSEARCH_HOST');
}

// Azure OpenAI configuration.
if (getenv('AZURE_OPENAI_EMBEDDINGS_ENDPOINT')) {
  $config['ai.settings']['models']['azure']['embeddings']['openai-text-embedding-3-small']['endpoint'] = getenv('AZURE_OPENAI_EMBEDDINGS_ENDPOINT');
}

if (getenv('AZURE_OPENAI_COMPLETIONS_ENDPOINT')) {
  $config['ai.settings']['models']['azure']['chat']['openai-gpt-41-mini']['endpoint'] = getenv('AZURE_OPENAI_COMPLETIONS_ENDPOINT');
}

// Flamma authentication configuration.
$settings['flamma'] = [
  'base_url' => getenv('FLAMMA_BASE_URL') ?: 'https://fxp-qa-liferay1.it.helsinki.fi',
  'username' => getenv('FLAMMA_USERNAME'),
  'password' => getenv('FLAMMA_PASSWORD'),
  'session_ttl' => getenv('FLAMMA_SESSION_TTL') ? (int) getenv('FLAMMA_SESSION_TTL') : NULL,
];

// Default config_split settings to cover feature environments in Silta.
// Overrides for production, main and local environments
// are defined in environment-specific settings sections below.
$config['config_split.config_split.silta']['status'] = TRUE;
$config['config_split.config_split.production']['status'] = FALSE;
$config['config_split.config_split.main']['status'] = FALSE;
$config['config_split.config_split.local']['status'] = FALSE;

// Environment-specific settings.
$env = getenv('ENVIRONMENT_NAME');
switch ($env) {
  case 'production':
    $settings['simple_environment_indicator'] = 'DarkRed Production';
    $config['config_split.config_split.production']['status'] = TRUE;
    $config['config_split.config_split.silta']['status'] = FALSE;
    $settings['unihelp_search_api_base_url'] = getenv('UNIHELP_SEARCH_API_BASE_URL') ?: '';
    break;

  case 'main':
    $settings['simple_environment_indicator'] = 'DarkBlue Stage';
    $config['config_split.config_split.main']['status'] = TRUE;
    $config['config_split.config_split.silta']['status'] = FALSE;
    $settings['unihelp_search_api_base_url'] = getenv('UNIHELP_SEARCH_API_BASE_URL') ?: '';
    break;

  case 'ddev':
  case 'local':
  case 'lando':
    $settings['simple_environment_indicator'] = 'DarkGreen Local';
    $config['config_split.config_split.local']['status'] = TRUE;
    $config['config_split.config_split.silta']['status'] = FALSE;

    // (Optionally) Disable vector embeddigs generation in local environment
    // to save API costs and to run the imports faster.
    // $settings['disable_vector_embeddings_generation'] = TRUE;

    // Skip file system permissions hardening.
    $settings['skip_permissions_hardening'] = TRUE;
    // Skip trusted host pattern.
    $settings['trusted_host_patterns'] = ['.*'];

    // Enable debug mode in local environment, disable caching.
    // @see https://www.drupal.org/node/2598914.
    $settings['container_yamls'][] = DRUPAL_ROOT . '/sites/development.services.yml';
    $config['system.performance']['css']['preprocess'] = FALSE;
    $config['system.performance']['js']['preprocess'] = FALSE;
    $settings['cache']['bins']['render'] = 'cache.backend.null';
    $settings['cache']['bins']['dynamic_page_cache'] = 'cache.backend.null';
    $settings['cache']['bins']['page'] = 'cache.backend.null';
    $settings['extension_discovery_scan_tests'] = FALSE;
    $settings['unihelp_search_api_base_url'] = getenv('UNIHELP_SEARCH_API_BASE_URL') ?: ''; // Use env file to set search API URL in local environment.
    $settings['file_private_path'] = 'sites/default/files/private';
    break;

  // In feature branch, we fallback to default settings.
  // TODO: Consider adding a separate case for feature branches.
  // TODO: Change unihelp_search_api_base_url to point to a main search API once its index is ready.
  default:
    $settings['unihelp_search_api_base_url'] = 'https://main-search-service.unihelp-search-service.dev.wdr.io'; // Defaults to main branch search API in feature branches.
    $settings['simple_environment_indicator'] = '#2F2942 Test';
    break;
}

// Defines the number of items to be processed per batch in the pipeline.
// Removing this would cause issues with data pipeline batch processing when
// importing multi-batch imports such as JSON:API with pages.
$settings['data_pipelines_items_per_batch'] = 10;

// Defines the number of items that would be processed per batch in the queue.
// This number should not exceed the number of items that is processed per
// batch in the pipeline. (See $settings['data_pipelines_items_per_batch'])
$config['data_pipelines.dataset_destination.elasticsearch']['destinationSettings']['chunk_size'] = 5;

// Per pipeline API key variables.
$settings['x_api_key_studies_helsinki_articles_pipeline_fi'] = getenv('X_API_KEY_STUDIES_HELSINKI_ARTICLES_PIPELINE') ?: '';
$settings['x_api_key_studies_helsinki_articles_pipeline_en'] = getenv('X_API_KEY_STUDIES_HELSINKI_ARTICLES_PIPELINE') ?: '';
$settings['x_api_key_studies_helsinki_articles_pipeline_sv'] = getenv('X_API_KEY_STUDIES_HELSINKI_ARTICLES_PIPELINE') ?: '';
$settings['x_api_key_www_helsinki_fi_pipeline_fi'] = getenv('X_API_KEY_WWW_HELSINKI_FI_PIPELINE') ?: '';
$settings['x_api_key_www_helsinki_fi_pipeline_en'] = getenv('X_API_KEY_WWW_HELSINKI_FI_PIPELINE') ?: '';
$settings['x_api_key_www_helsinki_fi_pipeline_sv'] = getenv('X_API_KEY_WWW_HELSINKI_FI_PIPELINE') ?: '';

// Search instructions links
$settings['search_instructions_links'] = [
  'fi' => '/fi/ohjeet',
  'en' => '/en/instructions',
  'sv' => '/sv/instruktioner',
];

// Search contact links
$settings['search_contact_links'] = [
  'fi' => '/fi/palaute',
  'en' => '/en/feedback',
  'sv' => '/sv/respons',
];

// Local environment configuration overrides.
if (file_exists(DRUPAL_ROOT . '/sites/default/settings.local.php')) {
  include DRUPAL_ROOT . '/sites/default/settings.local.php';
}

// Silta cluster configuration overrides.
// @see: https://github.com/wunderio/charts/blob/master/drupal/files/settings.silta.php
if (getenv('SILTA_CLUSTER') && file_exists(DRUPAL_ROOT . '/sites/default/settings.silta.php')) {
  include DRUPAL_ROOT . '/sites/default/settings.silta.php';
}
