<?php

declare(strict_types=1);

namespace Drupal\pathologic\Plugin\Filter;

use Drupal\Component\Utility\Crypt;
use Drupal\Component\Utility\Html;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\filter\Attribute\Filter;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\filter\Plugin\FilterInterface;
use Drupal\pathologic\PathologicCommonSettingsTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Attempts to correct broken paths in content.
 *
 * We give the filter a weight of 50 in the annotation below because in almost
 * all cases Pathologic should be the last filter in the filter list. Is it
 * possible to put a comment inside an annotation? Man, annotations are such a
 * stupid idea.
 *
 * @Filter(
 *   id = "filter_pathologic",
 *   title = @Translation("Correct URLs with Pathologic"),
 *   type = Drupal\filter\Plugin\FilterInterface::TYPE_TRANSFORM_IRREVERSIBLE,
 *   settings = {
 *     "settings_source" = "global",
 *     "local_settings" = {
 *       "protocol_style" = "full",
 *       "local_paths" = ""
 *     }
 *   },
 *   weight = 50
 * )
 */
#[Filter(
  id: 'filter_pathologic',
  title: new TranslatableMarkup('Correct URLs with Pathologic'),
  type: FilterInterface::TYPE_TRANSFORM_IRREVERSIBLE,
  settings: [
    'settings_source' => 'global',
    'local_settings' => [
      'protocol_style' => 'full',
      'local_paths' => '',
    ],
  ],
  weight: 50
)]
class FilterPathologic extends FilterBase implements ContainerFactoryPluginInterface {

  use PathologicCommonSettingsTrait;

  /**
   * An array to be passed around during processing.
   *
   * @var array
   */
  protected static array $cachedSettings = [];

  /**
   * The Symfony request.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected RequestStack $requestStack;

  /**
   * Drupal's language manager service.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface
   */
  protected LanguageManagerInterface $languageManager;

  /**
   * Drupal's File Generator service.
   *
   * @var \Drupal\Core\File\FileUrlGeneratorInterface
   */
  protected FileUrlGeneratorInterface $fileUrlGenerator;

  /**
   * The config factory service.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * The application root.
   *
   * @var string
   */
  protected string $appRoot;

  /**
   * {@inheritdoc}
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, ConfigFactoryInterface $configFactory, RequestStack $request_stack, LanguageManagerInterface $language_manager, FileUrlGeneratorInterface $file_url_generator, string $app_root) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);

    $this->configFactory = $configFactory;
    $this->requestStack = $request_stack;
    $this->languageManager = $language_manager;
    $this->fileUrlGenerator = $file_url_generator;
    $this->appRoot = $app_root;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): FilterPathologic {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('config.factory'),
      $container->get('request_stack'),
      $container->get('language_manager'),
      $container->get('file_url_generator'),
      $container->getParameter('app.root')
    );
  }

  /**
   * Generates a filter's settings form.
   *
   * @param array $form
   *   A minimally prepopulated form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The state of the (entire) configuration form.
   *
   * @return array
   *   The $form array with additional form elements for the settings of this
   *   filter. The submitted form values should match $this->settings.
   */
  public function settingsForm(array $form, FormStateInterface $form_state) {
    $form['reminder'] = [
      '#type' => 'markup',
      '#markup' => $this->t('In most cases, Pathologic should be the <em>last</em> filter in the &ldquo;Filter processing order&rdquo; list.'),
      '#weight' => 0,
    ];
    $form['settings_source'] = [
      '#type' => 'radios',
      '#title' => $this->t('Settings source'),
      '#description' => $this->t('Select whether Pathologic should use the <a href=":config">global Pathologic settings</a> or custom &ldquo;local&rdquo; settings when filtering text in this text format.', [':config' => Url::fromRoute('pathologic.config_form')->toString()]),
      '#weight' => 10,
      '#default_value' => $this->settings['settings_source'],
      '#options' => [
        'global' => $this->t('Use global Pathologic settings'),
        'local' => $this->t('Use custom settings for this text format'),
      ],
    ];
    // Fields in fieldsets are… awkward to implement.
    // @see https://www.drupal.org/node/2378437
    $form['local_settings'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Custom settings for this text format'),
      '#weight' => 20,
      '#collapsible' => FALSE,
      '#collapsed' => FALSE,
      '#description' => $this->t('These settings are ignored if &ldquo;Use global Pathologic settings&rdquo; is selected above.'),
      // @todo Fix the #states magic (or see if it's a core D8 bug)
      '#states' => [
        'visible' => [
          ':input[name="filters[filter_pathologic][settings][settings_source]"]' => ['value' => 'local'],
        ],
      ],
    ];

    $form['local_settings'] += $this->commonPathologicSettingsForm($this->settings['local_settings']);

    return $form;
  }

  /**
   * Performs the filter processing.
   *
   * @param string $text
   *   The text string to be filtered.
   * @param string $langcode
   *   The language code of the text to be filtered.
   *
   * @return \Drupal\filter\FilterProcessResult
   *   The filtered text, wrapped in a FilterProcessResult object, and possibly
   *   with associated assets, cacheability metadata and placeholders.
   *
   * @see \Drupal\filter\FilterProcessResult
   */
  public function process($text, $langcode) {
    $settings = $this->settings;
    if ($settings['settings_source'] === 'global') {
      $config = $this->configFactory->get('pathologic.settings');
      $settings['protocol_style'] = $config->get('protocol_style');
      $settings['local_paths'] = $config->get('local_paths');
      $settings['keep_language_prefix'] = $config->get('keep_language_prefix');
    }
    else {
      $settings = $settings['local_settings'];
    }
    // @todo Move code from .module file to inside here.
    return new FilterProcessResult($this->pathologicFilter($text, $settings, Crypt::hashBase64(serialize($settings))));
  }

  /**
   * Convert a full URL with a protocol to a protocol-relative URL.
   *
   * As the Drupal core url() function doesn't support protocol-relative URLs,
   * work around it by just creating a full URL and then running it through this
   * to strip off the protocol.
   *
   * Though this is just a one-liner, it's placed in its own function so that it
   * can be called independently from our test code.
   *
   * @param string $url
   *   The URL, provided as input.
   *
   * @return string
   *   The relative URL with protocol.
   */
  public static function urlToProtocolRelative($url) {
    return preg_replace('~^https?://~', '//', $url);
  }

  /**
   * Pathologic filter callback.
   *
   * @todo Can we do the parsing of the local path settings somehow when the
   * settings form is submitted instead of doing it here?
   */
  protected function pathologicFilter(string $text, array $settings, string $hash) {
    // Get the base URL and explode it into component parts. We add these parts
    // to the exploded local paths settings later.
    global $base_url;
    $base_url_parts = parse_url($base_url . '/');
    // Since we have to do some gnarly processing even before we do the *really*
    // gnarly processing, let's static save the settings - it'll speed things up
    // if, for example, we're importing many nodes, and not slow things down too
    // much if it's just a one-off. But since different input formats will have
    // different settings, we build an array of settings, keyed by format ID.
    if (!isset(self::$cachedSettings[$hash])) {
      $settings['local_paths_exploded'] = [];
      if (($settings['local_paths'] ?? '') !== '') {
        // Build an array of the exploded local paths for the format's settings.
        // array_filter() below is filtering out items from the array that equal
        // FALSE - so empty strings, which were causing problems.
        // @see http://drupal.org/node/1727492
        $local_paths = array_filter(array_map('trim', explode("\n", $settings['local_paths'])));
        foreach ($local_paths as $local) {
          $parts = parse_url($local);
          // Okay, what the hellish "if" statement is doing below is checking to
          // make sure we aren't about to add a path to our array of exploded
          // local paths which matches the current "local" path. We consider it
          // not a match, if… .
          // @todo This is pretty horrible. Can this be simplified?
          if (
            (
              // If this URI has a host, and….
              isset($parts['host']) &&
              (
                // Either the host is different from the current host….
                $parts['host'] !== $base_url_parts['host']
                // Or, if the hosts are the same, but the paths are different.
                // @see http://drupal.org/node/1875406
                || (
                  // "xor" = true if one or the other are true, but not both.
                  (isset($parts['path']) xor isset($base_url_parts['path']))
                  || (isset($parts['path']) && isset($base_url_parts['path']) && $parts['path'] !== $base_url_parts['path'])
                )
              )
            ) ||
            // Or.
            (
              // The URI doesn't have a host.
              !isset($parts['host'])
            ) &&
            // And the path parts don't match (if either doesn't have a path
            // part, they can't match).
            (
              !isset($parts['path']) ||
              !isset($base_url_parts['path']) ||
              $parts['path'] !== $base_url_parts['path']
            )
          ) {
            // Add it to the list.
            $settings['local_paths_exploded'][] = $parts;
          }
        }
      }
      // Now add local paths based on "this" server URL.
      $settings['local_paths_exploded'][] = ['path' => $base_url_parts['path']];
      $settings['local_paths_exploded'][] = [
        'path' => $base_url_parts['path'],
        'host' => $base_url_parts['host'],
      ];
      // We'll also just store the host part separately for easy access.
      $settings['base_url_host'] = $base_url_parts['host'];

      self::$cachedSettings[$hash] = $settings;
    }
    // Take note of which settings in the settings array should apply.
    self::$cachedSettings['current_settings'] = self::$cachedSettings[$hash];

    // Now that we have all of our settings prepared, attempt to process all
    // paths in href, src, srcset, action or longdesc HTML attributes. The
    // pattern below is not perfect, but the callback will do more checking to
    // make sure the paths it receives make sense to operate upon, and just
    // return the original paths if not.
    return preg_replace_callback('~ (href|src|srcset|action|longdesc)="([^"]+)~i', [
      $this, 'replaceUrl',
    ], $text);
  }

  /**
   * Process and replace paths. preg_replace_callback() callback.
   */
  protected function replaceUrl(array $matches) {
    // We have special handling for the 'srcset' attribute. If that's not what
    // we're looking at, call the underlying function to do the real work.
    if ($matches[1] !== 'srcset') {
      return $this->replaceUrlIndividual($matches);
    }

    $fixed_srcset_parts = [];
    // Each srcset value is separated by a comma.
    foreach (explode(',', $matches[2]) as $src) {
      // The path and descriptor are separated by one or more spaces.
      $src_parts = preg_split('/\s+/', trim($src));
      $fixed_path = $this->replaceUrlIndividual(['', '', $src_parts[0]]);

      // $this->replaceUrlIndividual() keeps the =" prefix so we have to remove
      // it here.
      $fixed_srcset = trim(str_replace('="', '', $fixed_path));

      // Add the descriptor if there was one.
      if (isset($src_parts[1])) {
        $fixed_srcset .= ' ' . $src_parts[1];
      }
      $fixed_srcset_parts[] = $fixed_srcset;
    }
    return ' ' . $matches[1] . '="' . implode(', ', $fixed_srcset_parts);
  }

  /**
   * This function returns replaced pathologic for individual URLs.
   */
  protected function replaceUrlIndividual(array $matches) {
    // Get the base path.
    global $base_path;

    // If it appears the path is a scheme-less URL, prepend a scheme to it.
    // parse_url() cannot properly parse scheme-less URLs. Don't worry; if it
    // looks like Pathologic can't handle the URL, it returns the scheme-less
    // original.
    // @see https://drupal.org/node/1617944
    // @see https://drupal.org/node/2030789
    if (strpos($matches[2], '//') === 0) {
      if ($this->requestStack->getCurrentRequest()?->isSecure()) {
        $matches[2] = 'https:' . $matches[2];
      }
      else {
        $matches[2] = 'http:' . $matches[2];
      }
    }
    // Now parse the URL after reverting HTML character encoding.
    // @see http://drupal.org/node/1672932
    $original_url = htmlspecialchars_decode($matches[2], ENT_COMPAT);
    // …and parse the URL
    $parts = parse_url($original_url);
    $scheme_allow_list = $this->configFactory->get('pathologic.settings')->get('scheme_allow_list') ??
      ['http', 'https', 'files', 'internal'];

    // Do some more early tests to see if we should just give up now.
    if (
      // If parse_url() failed, $parts = FALSE. If the href was just "#", $parts
      // is an empty array. Give up in both cases.
      empty($parts)
      || (
        // If there's a scheme part and it doesn't look useful, bail out.
        isset($parts['scheme'])
        // We allow for the storage of permitted schemes in a variable, though
        // we don't give the user any way to edit it at this point. This
        // allows developers to set this array if they have unusual needs where
        // they don't want Pathologic to trip over a URL with an unusual scheme.
        // @see http://drupal.org/node/1834308
        // Default value is ['http', 'https', 'files', 'internal']
        // "files" and "internal" are for Path Filter compatibility.
        && !in_array($parts['scheme'], $scheme_allow_list)
      )
      // Bail out if it looks like there's only a fragment part.
      || (isset($parts['fragment']) && count($parts) === 1)
    ) {
      // Give up by "replacing" the original with the same.
      return $matches[0];
    }

    if (isset($parts['path'])) {
      // Undo possible URL encoding in the path.
      // @see http://drupal.org/node/1672932
      $parts['path'] = rawurldecode($parts['path']);
    }
    else {
      $parts['path'] = '';
    }

    // Check to see if we're dealing with a file.
    // @todo Should we still try to do path correction on these files too?
    if (isset($parts['scheme']) && $parts['scheme'] === 'files') {
      // Path Filter "files:" support. What we're basically going to do here is
      // rebuild $parts from the full URL of the file.
      $uri = $this->configFactory->get('system.file')->get('default_scheme') . '://' . $parts['path'];
      $new_parts = parse_url($this->fileUrlGenerator->generateAbsoluteString($uri));
      // If there were query parts from the original parsing, copy them over.
      if (!empty($parts['query'])) {
        $new_parts['query'] = $parts['query'];
      }
      $new_parts['path'] = rawurldecode($new_parts['path']);
      $parts = $new_parts;
      // Don't do language handling for file paths.
      self::$cachedSettings['is_file'] = TRUE;
    }
    else {
      self::$cachedSettings['is_file'] = FALSE;
    }

    // Let's also bail out of this doesn't look like a local path.
    $found = FALSE;
    // Cycle through local paths. Find one with a host and a path that matches,
    // or just a host if that's all we have; or just a starting path if that's
    // what we have.
    foreach (self::$cachedSettings['current_settings']['local_paths_exploded'] as $exploded) {
      // If a path is available in both.
      if (
        isset($exploded['path']) && !empty($parts['path'])
        // And the paths match.
        && strpos($parts['path'], $exploded['path']) === 0
        // And either they have the same host, or both have no host.
        && (
          (isset($exploded['host']) && isset($parts['host']) && $exploded['host'] === $parts['host'])
          || (!isset($exploded['host']) && !isset($parts['host']))
        )
      ) {
        // Remove the shared path from the path because the "Also local"
        // path was something like http://foo/bar and this URL is something like
        // http://foo/bar/baz; or the "Also local" was something like /bar and
        // this URL is something like /bar/baz. And we only care about the /baz
        // part.
        $parts['path'] = mb_substr($parts['path'], mb_strlen($exploded['path']));
        $found = TRUE;
        // Break out of the foreach loop.
        break;
      }
      // Okay, we didn't match on path alone, or host and path together. Can we
      // match on just host? Note: for this one we are looking for paths which
      // are just hosts; not hosts with paths.
      elseif ((isset($parts['host']) && !isset($exploded['path']) && isset($exploded['host']) && $exploded['host'] === $parts['host'])) {
        // No further editing; just continue.
        $found = TRUE;
        // Break out of foreach loop.
        break;
      }
      // Is this is a root-relative url (no host) that didn't match above?
      // Allow a match if local path has no path,
      // but don't "break" because we'd prefer to keep checking for a local url
      // that might more fully match the beginning of our url's path
      // e.g.: if our url is /foo/bar we'll mark this as a match for
      // http://example.com but want to keep searching and would prefer a match
      // to http://example.com/foo if that's configured as a local path.
      elseif (!isset($parts['host']) && (!isset($exploded['path']) || $exploded['path'] === $base_path)) {
        $found = TRUE;
      }
    }

    // If the path is not within the drupal root return original url, unchanged.
    if (!$found) {
      return $matches[0];
    }

    // Okay, format the URL.
    // If there's still a slash lingering at the start of the path, chop it off.
    $parts['path'] = ltrim($parts['path'], '/');

    // Examine the query part of the URL. Break it up and look through it; if it
    // has a value for "q", we use that as our trimmed path and remove it
    // from the array. If any of its values are empty strings (that will be the
    // case for "bar" if a string like "foo=3&bar&baz=4" is passed through
    // parse_str()), replace them with NULL so that url() (or, more
    // specifically, drupal_http_build_query()) can still handle it.
    if (isset($parts['query'])) {
      parse_str($parts['query'], $parts['qparts']);
      foreach ($parts['qparts'] as $key => $value) {
        if ($value === '') {
          $parts['qparts'][$key] = NULL;
        }
        elseif ($key === 'q') {
          $parts['path'] = $value;
          unset($parts['qparts']['q']);
        }
      }
    }
    else {
      $parts['qparts'] = NULL;
    }

    // If this looks like a D8-style unclean URL, crop off the "index.php/" from
    // the beginning.
    if (strpos($parts['path'], 'index.php/') === 0) {
      $parts['path'] = substr($parts['path'], 10);
    }

    // If we didn't previously identify this as a file, check to see if the file
    // exists now that we have the correct path relative to DRUPAL_ROOT.
    if (!self::$cachedSettings['is_file']) {
      self::$cachedSettings['is_file'] = !empty($parts['path']) && is_file($this->appRoot . '/' . $parts['path']);
    }

    // Okay, deal with language stuff.
    // Let's see if we can split off a language prefix from the path.
    $keep_language_prefix = self::$cachedSettings['current_settings']['keep_language_prefix'] ?? FALSE;
    if ($keep_language_prefix === FALSE && $this->getModuleHandler()->moduleExists('language')) {
      // This logic is based on LanguageNegotiationUrl::getLangcode().
      $languages = $this->languageManager->getLanguages();
      $url_config = $this->configFactory->get('language.negotiation')->get('url');

      $request_path = urldecode(trim($parts['path'], '/'));
      $path_args = explode('/', $request_path);
      $prefix = array_shift($path_args);

      // Search for prefix within added languages.
      foreach ($languages as $language) {
        if (isset($url_config['prefixes'][$language->getId()]) && $url_config['prefixes'][$language->getId()] == $prefix) {
          $parts['path'] = implode('/', $path_args);
          $parts['language_obj'] = $language;
          break;
        }
      }
    }

    // If we get to this point and $parts['path'] is now an empty string (which
    // will be the case if the path was originally just "/"), then we
    // want to link to <front>.
    if ($parts['path'] === '') {
      $parts['path'] = '<front>';
    }
    // Build the parameters we will send to url()
    $url_params = [
      'path' => $parts['path'],
      'options' => [
        // Force the query to an array if it's unspecified.
        'query' => $parts['qparts'] ?: [],
        'fragment' => $parts['fragment'] ?? NULL,
        // Create an absolute URL if protocol_style is 'full' or 'proto-rel' but
        // not if it's 'path'.
        'absolute' => self::$cachedSettings['current_settings']['protocol_style'] !== 'path',
        // If we seem to have found a language for the path, pass it along to
        // url(). Otherwise, ignore the 'language' parameter.
        'language' => $parts['language_obj'] ?? NULL,
        // A special parameter not actually used by url(). We use it to see if
        // an alter hook implementation wants us to just pass through the
        // original URL.
        'use_original' => FALSE,
      ],
    ];

    // Add the original URL to the parts array.
    $parts['original'] = $original_url;

    // Now alter!
    // @see http://drupal.org/node/1762022
    $this->getModuleHandler()->alter('pathologic', $url_params, $parts, self::$cachedSettings);

    // If any of the alter hooks asked us to just pass along the original URL,
    // then do so.
    if ($url_params['options']['use_original']) {
      return $matches[0];
    }

    // Now to build the URL. Drumroll, please.
    if ($parts['path'] == '<front>') {
      $url = Url::fromRoute('<front>', [], $url_params['options'])->toString();
    }
    else {
      $path = (empty($url_params['options']['external']) ? 'base://' : '') . $url_params['path'];
      try {
        $url = Url::fromUri($path, $url_params['options'])->toString();
      }
      catch (\Exception) {
        // In case of error, e.g. completely invalid URL, return it unchanged.
        return $matches[0];
      }
    }

    // If we need to create a protocol-relative URL, then convert the absolute
    // URL we have now.
    if (self::$cachedSettings['current_settings']['protocol_style'] === 'proto-rel') {
      // Now, what might have happened here is that url() returned a URL which
      // isn't on "this" server due to hook_url_outbound_alter() implementation.
      // We don't want to convert the URL in that case. So what we're going to
      // do is cycle through the local paths again and see if the host part of
      // $url matches with the host of one of those. Only alter in that case.
      $url_parts = parse_url($url);
      if (!empty($url_parts['host']) && $url_parts['host'] === self::$cachedSettings['current_settings']['base_url_host']) {
        $url = self::urlToProtocolRelative($url);
      }
    }

    // Apply HTML character encoding, as is required for HTML attributes.
    // @see http://drupal.org/node/1672932
    $url = Html::escape($url);
    // $matches[1] will be the tag attribute; src, href, etc.
    return " {$matches[1]}=\"{$url}";
  }

}
