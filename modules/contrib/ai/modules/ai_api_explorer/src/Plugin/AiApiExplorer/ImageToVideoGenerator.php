<?php

declare(strict_types=1);

namespace Drupal\ai_api_explorer\Plugin\AiApiExplorer;

use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\ByteSizeMarkup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\OperationType\GenericType\FileBaseInterface;
use Drupal\ai\OperationType\GenericType\ImageFile;
use Drupal\ai\OperationType\ImageToVideo\ImageToVideoInput;
use Drupal\ai_api_explorer\AiApiExplorerPluginBase;
use Drupal\ai_api_explorer\Attribute\AiApiExplorer;
use Drupal\ai_api_explorer\CodeExample\CodeExample;
use Drupal\ai_api_explorer\Element\ExplorerFile;
use Drupal\ai_api_explorer\Entity\ExplorerRunInterface;
use Drupal\ai_api_explorer\Entity\ExplorerRunStatus;
use Drupal\ai_api_explorer\ExplorerUi;
use Drupal\file\FileInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Animates a still image into a short video, with an optional prompt.
 */
#[AiApiExplorer(
  id: 'image_to_video_generator',
  title: new TranslatableMarkup('Image to Video Explorer'),
  description: new TranslatableMarkup('Animate a still image into a short video. Prompt-guided models follow a description of the motion.'),
  operation_types: ['image_to_video'],
)]
final class ImageToVideoGenerator extends AiApiExplorerPluginBase {

  /**
   * The ID of the results region.
   */
  private const RESULTS = 'image-to-video-results';

  /**
   * File extensions of the video formats providers return, by MIME type.
   */
  private const VIDEO_TYPES = [
    'video/mp4' => 'mp4',
    'video/webm' => 'webm',
    'video/quicktime' => 'mov',
    'video/ogg' => 'ogv',
    'video/x-matroska' => 'mkv',
  ];

  /**
   * The entity type manager.
   */
  protected ?EntityTypeManagerInterface $entityTypeManager = NULL;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    // Storages are loaded when used: routes are built without the file module.
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = $this->buildLayout($form, self::RESULTS);
    $defaults = $this->getEditedRunInput($form_state);
    $source = $this->getSourceFromRequest();
    // "Use as source" fills the image when it sent one.
    $source_fid = $source && !$defaults && str_starts_with((string) $source['file']->getMimeType(), 'image/') ? (int) $source['file']->id() : NULL;

    $form['setup']['image_title'] = ExplorerUi::sectionTitle($this->t('Image'));
    $form['setup']['image'] = [
      '#type' => 'ai_api_explorer_file',
      '#title' => $this->t('Image'),
      '#title_display' => 'invisible',
      '#media_type' => 'image',
      '#operation_type' => 'image_to_video',
      '#default_value' => $defaults['image_fid'] ?? $source_fid,
      '#description' => $this->t('The first frame of the video. The video takes its shape.'),
      '#required' => TRUE,
      '#attributes' => ['data-aie-i2v-input' => 'image'],
    ];
    $form['setup']['source_run'] = [
      '#type' => 'value',
      '#value' => $source_fid ? ['run' => $source['run']->id(), 'fid' => $source_fid] : NULL,
    ];

    $form['setup']['prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Prompt'),
      '#placeholder' => $this->t('Describe the motion: what moves, and how the camera moves.'),
      '#default_value' => $defaults['prompt'] ?? '',
      '#description' => $this->t('Optional. Prompt-guided models follow it; image-only models ignore it.'),
      '#rows' => 3,
    ];

    $form['setup']['output_title'] = ExplorerUi::sectionTitle($this->t('Output'));
    $form['setup']['output'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['aie-image-to-video__out'],
        'data-aie-i2v-out' => '',
        'aria-live' => 'polite',
      ],
      'shape' => $this->outputLine($this->t('Shape'), $this->t('from the image'), 'shape'),
      'length' => $this->outputLine($this->t('Length'), $this->t('set by the model'), 'length'),
    ];
    $form['setup']['provider'] = $this->providerElement('image_to_video', $defaults['provider'] ?? NULL);

    $form['setup']['actions']['run'] = $this->runButton($this->t('Generate video'), self::RESULTS, $this->t('Rendering video'));
    $form['setup']['actions']['hint'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Video takes a while. Keep this page open until it shows up.'),
      '#attributes' => ['class' => ['aie-image-to-video__hint']],
    ];

    $form['results'] = $this->buildRunResults($form['results'], $form_state, $this->t('Pick an image, then generate. The video shows up here.'));
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);
    if (!$this->isRunRequest($form_state)) {
      return;
    }
    $image_fid = (int) ($form_state->getValue(['image', 'fid']) ?? 0);
    $image_file = $image_fid ? $this->fileStorage()->load($image_fid) : NULL;
    $prompt = trim((string) $form_state->getValue('prompt', ''));
    $provider_value = (array) $form_state->getValue('provider');
    $source = $form_state->getValue('source_run');
    // The card escapes the label, so it is stored as plain text.
    $label = $prompt !== '' ? $prompt : ($image_file instanceof FileInterface ? $image_file->getFilename() : '');

    $this->executeRun($form_state, [
      'label' => $label,
      'input' => [
        'image_fid' => $image_fid,
        'prompt' => $prompt,
        'provider' => $provider_value,
      ],
      'source' => is_array($source) && (int) $source['fid'] === $image_fid ? $source['run'] : NULL,
      'files' => $image_file instanceof FileInterface ? [$image_file] : [],
    ], function (ExplorerRunInterface $run) use ($image_file, $prompt, $provider_value): array {
      if (!$image_file instanceof FileInterface) {
        $message = (string) $this->t('The image is no longer available. Pick it again.');
        throw new \RuntimeException($message);
      }
      [$provider, $provider_id, $model_id] = $this->createProviderFromValue($provider_value, 'image_to_video');
      $run->set('provider', $provider_id);
      $run->set('model', $model_id);
      $image = ExplorerFile::toOperationFile($image_file);
      if (!$image instanceof ImageFile) {
        $message = (string) $this->t('The image is not an image file. Pick another one.');
        throw new \RuntimeException($message);
      }
      $size = @getimagesizefromstring($image->getBinary());

      $input = new ImageToVideoInput($image);
      if ($prompt !== '') {
        $input->setPrompt($prompt);
      }
      $output = $provider->imageToVideo($input, $model_id, ['ai_api_explorer']);
      // Providers return a list of video files; each one is saved on its own.
      $videos = [];
      $files = [];
      foreach (array_values($output->getNormalized()) as $index => $video) {
        if (!$video instanceof FileBaseInterface || $video->getBinary() === '') {
          continue;
        }
        $mime = $this->videoMimeType($video);
        $file = $this->runManager()->saveFile($video->getBinary(), $this->videoFilename($video, $mime, $image_file->getFilename(), $index), $mime);
        $files[] = $file;
        $videos[] = [
          'fid' => (int) $file->id(),
          'mime' => $mime,
          'bytes' => strlen($video->getBinary()),
        ];
      }
      if (!$videos) {
        $message = (string) $this->t('The provider returned no video.');
        throw new \RuntimeException($message);
      }
      return [
        'provider' => $provider_id,
        'model' => $model_id,
        'output' => [
          'image' => [
            'name' => $image_file->getFilename(),
            'width' => $size ? (int) $size[0] : 0,
            'height' => $size ? (int) $size[1] : 0,
          ],
          'prompt' => $prompt !== '' ? $prompt : NULL,
          'videos' => $videos,
        ],
        'files' => $files,
      ];
    });
  }

  /**
   * {@inheritdoc}
   */
  public function getResponse(array &$form, FormStateInterface $form_state): array {
    return $this->resultsResponse($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  protected function runBadge(ExplorerRunInterface $run): string|TranslatableMarkup|null {
    if ($run->getStatus() === ExplorerRunStatus::Error) {
      return NULL;
    }
    return $this->formatPlural(count($run->getOutput()['videos'] ?? []), 'Video', '@count videos');
  }

  /**
   * {@inheritdoc}
   */
  protected function runMeta(ExplorerRunInterface $run): array {
    $meta = parent::runMeta($run);
    $video = $run->getOutput()['videos'][0] ?? NULL;
    if (is_array($video) && !empty($video['mime'])) {
      $meta[] = (string) $this->t('@type · @size', [
        '@type' => $this->videoTypeLabel((string) $video['mime']),
        '@size' => ByteSizeMarkup::create((int) ($video['bytes'] ?? 0)),
      ]);
    }
    return $meta;
  }

  /**
   * {@inheritdoc}
   */
  protected function buildRunOutput(ExplorerRunInterface $run): array {
    $output = $run->getOutput();
    $image = $this->runFile($run, (int) ($run->getInput()['image_fid'] ?? 0));
    $image_name = $image ? $image->getFilename() : (string) ($output['image']['name'] ?? '');
    $width = (int) ($output['image']['width'] ?? 0);
    $height = (int) ($output['image']['height'] ?? 0);
    $prompt = $output['prompt'] ?? NULL;

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aie-image-to-video__run']],
      'videos' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aie-image-to-video__videos']],
      ],
      'inputs' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['aie-image-to-video__inputs']],
        'image' => $this->imageRow($image, $image_name, $width, $height),
        'prompt' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => is_string($prompt) ? Html::escape($prompt) : $this->t('No prompt'),
          '#attributes' => [
            'class' => array_filter([
              'aie-image-to-video__prompt',
              is_string($prompt) ? NULL : 'aie-image-to-video__prompt--none',
            ]),
          ],
        ],
      ],
    ];
    $label = Html::decodeEntities((string) (is_string($prompt)
      ? $this->t('Video made from @image: @prompt', ['@image' => $image_name, '@prompt' => $prompt])
      : $this->t('Video made from @image', ['@image' => $image_name])));
    foreach ($output['videos'] ?? [] as $delta => $video) {
      $file = $this->runFile($run, (int) ($video['fid'] ?? 0));
      $build['videos'][$delta] = $file
        ? $this->videoViewer($file, (string) ($video['mime'] ?? $file->getMimeType()), $label, $width, $height)
        : ExplorerUi::notice($this->t('The video is no longer available'), $this->t('Its file was removed. Run it again to get a new one.'), 'info');
    }
    return $build;
  }

  /**
   * {@inheritdoc}
   */
  protected function buildRunCode(ExplorerRunInterface $run): ?string {
    $output = $run->getOutput();
    $image = $this->runFile($run, (int) ($run->getInput()['image_fid'] ?? 0));
    $video = $this->runFile($run, (int) ($output['videos'][0]['fid'] ?? 0));
    $code = (new CodeExample())
      ->use(ImageToVideoInput::class)
      ->provider($run->getProvider(), $this->runProviderConfiguration($run))
      ->file(ImageFile::class, $image ? $image->getFilename() : (string) ($output['image']['name'] ?? 'image.png'), $image ? (string) $image->getMimeType() : 'image/png', 'image')
      ->line('$input = new ImageToVideoInput($image);');
    if (is_string($output['prompt'] ?? NULL)) {
      $code->line('$input->setPrompt(@0);', $output['prompt']);
    }
    return $code
      ->line('$output = $provider->imageToVideo($input, @0, @1);', $run->getModel(), ['my_module'])
      ->blank()
      ->comment('Each item is a \Drupal\ai\OperationType\GenericType\VideoFile.')
      ->line('$video = $output->getNormalized()[0];')
      ->line('$file = $video->getAsFileEntity(@0, @1);', 'public://ai-video/', $video ? $video->getFilename() : 'video.mp4')
      ->blank()
      ->comment('The response exactly as the provider sent it.')
      ->line('$raw = $output->getRawOutput();')
      ->render();
  }

  /**
   * Builds the video player of a run.
   *
   * There is no shared video component yet, so this is a plain video element
   * with the size of the image, so the space is kept while it loads.
   *
   * @param \Drupal\file\FileInterface $file
   *   The video file.
   * @param string $mime
   *   The MIME type.
   * @param string $label
   *   What the video shows, for screen readers.
   * @param int $width
   *   The width of the image the video was made from, or 0.
   * @param int $height
   *   The height of the image the video was made from, or 0.
   *
   * @return array
   *   The render array.
   */
  protected function videoViewer(FileInterface $file, string $mime, string $label, int $width, int $height): array {
    $url = $this->runManager()->fileUrl($file);
    $attributes = [
      'class' => ['aie-image-to-video__video'],
      'src' => $url,
      'controls' => TRUE,
      'playsinline' => TRUE,
      'preload' => 'metadata',
      'aria-label' => $label,
      'data-aie-i2v-video' => '',
    ];
    if ($width && $height) {
      $attributes['width'] = $width;
      $attributes['height'] = $height;
      $attributes['style'] = '--aie-i2v-ratio: ' . round($width / $height, 4);
    }
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['aie-image-to-video__player']],
      'video' => [
        '#type' => 'html_tag',
        '#tag' => 'video',
        '#value' => $this->t('This browser cannot play the video. Download it to watch it.'),
        '#attributes' => $attributes,
      ],
      // The script adds the size and length once the browser knows them.
      'facts' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => '',
        '#attributes' => [
          'class' => ['aie-image-to-video__facts'],
          'data-aie-i2v-facts' => '',
          'hidden' => 'hidden',
        ],
      ],
      'download' => ExplorerUi::linkButton(
        $this->t('Download @type', ['@type' => $this->videoTypeLabel($mime)]),
        $url,
        'download',
        ['aie-btn--sm'],
        ['download' => $file->getFilename()],
      ),
    ];
  }

  /**
   * Builds the row of the image a run was made from.
   *
   * @param \Drupal\file\FileInterface|null $file
   *   The file, or NULL when it is gone.
   * @param string $name
   *   The file name.
   * @param int $width
   *   The width of the image, or 0.
   * @param int $height
   *   The height of the image, or 0.
   *
   * @return array
   *   The render array.
   */
  protected function imageRow(?FileInterface $file, string $name, int $width, int $height): array {
    $row = [
      '#type' => 'container',
      '#attributes' => ['class' => ['aie-image-to-video__input']],
    ];
    $size = $width && $height ? $width . ' × ' . $height : '';
    if ($file) {
      $row['image'] = ExplorerUi::image($this->runManager()->fileUrl($file), $name, [
        'width' => $width ?: NULL,
        'height' => $height ?: NULL,
        'filename' => $file->getFilename(),
        'title' => $this->t('The image of the video'),
        'details' => $size !== '' ? [(string) $this->t('Size') => $size] : [],
        'uri' => $file->getFileUri(),
      ]);
      return $row;
    }
    $row['icon'] = [
      '#type' => 'html_tag',
      '#tag' => 'span',
      '#value' => ExplorerUi::icon('image', 18),
      '#attributes' => ['class' => ['aie-image-to-video__icon']],
    ];
    $row['text'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => Markup::create('<b>' . Html::escape($name) . '</b>'
        . ($size !== '' ? '<span>' . Html::escape($size) . '</span>' : '')
        . '<span>' . Html::escape((string) $this->t('No longer available')) . '</span>'),
      '#attributes' => ['class' => ['aie-image-to-video__input-text']],
    ];
    return $row;
  }

  /**
   * Builds one line of the output summary, which the script fills in.
   *
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The label, such as "Shape".
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $value
   *   The value until an image is picked.
   * @param string $key
   *   The key the script finds the value by.
   *
   * @return array
   *   The render array.
   */
  protected function outputLine(TranslatableMarkup $label, TranslatableMarkup $value, string $key): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => Markup::create('<span>' . Html::escape((string) $label) . '</span> <b data-aie-i2v-' . $key . '>' . Html::escape((string) $value) . '</b>'),
      '#attributes' => ['class' => ['aie-image-to-video__out-line']],
    ];
  }

  /**
   * Returns the MIME type of a video a provider returned.
   *
   * Some APIs send video as application/octet-stream, so the file name and
   * then the contents are checked too.
   *
   * @param \Drupal\ai\OperationType\GenericType\FileBaseInterface $video
   *   The video.
   *
   * @return string
   *   A video MIME type, video/mp4 when nothing tells.
   */
  protected function videoMimeType(FileBaseInterface $video): string {
    $mime = strtolower(trim((string) strtok($video->getMimeType(), ';')));
    if (str_starts_with($mime, 'video/')) {
      return $mime;
    }
    $extension = strtolower(pathinfo($video->getFilename(), PATHINFO_EXTENSION));
    if ($extension !== '' && ($by_name = array_search($extension, self::VIDEO_TYPES, TRUE))) {
      return $by_name;
    }
    if (class_exists(\finfo::class)) {
      $sniffed = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($video->getBinary());
      if (str_starts_with($sniffed, 'video/')) {
        return $sniffed;
      }
    }
    return 'video/mp4';
  }

  /**
   * Returns the file name to save a video under.
   *
   * @param \Drupal\ai\OperationType\GenericType\FileBaseInterface $video
   *   The video.
   * @param string $mime
   *   Its MIME type.
   * @param string $image_name
   *   The name of the image, for videos without a name.
   * @param int $index
   *   The position of the video in the response.
   *
   * @return string
   *   The name, with the extension of the MIME type.
   */
  protected function videoFilename(FileBaseInterface $video, string $mime, string $image_name, int $index): string {
    $name = pathinfo(basename($video->getFilename()), PATHINFO_FILENAME);
    if ($name === '') {
      $name = (pathinfo($image_name, PATHINFO_FILENAME) ?: 'video') . ($index ? '-' . ($index + 1) : '');
    }
    return $name . '.' . (self::VIDEO_TYPES[$mime] ?? 'mp4');
  }

  /**
   * Returns a short name of a video format, such as "MP4".
   */
  protected function videoTypeLabel(string $mime): string {
    return strtoupper(self::VIDEO_TYPES[$mime] ?? (substr(strrchr($mime, '/') ?: '/video', 1)));
  }

  /**
   * Returns one of the files of a run by its ID.
   */
  protected function runFile(ExplorerRunInterface $run, int $fid): ?FileInterface {
    if (!$fid) {
      return NULL;
    }
    foreach ($run->getFiles() as $file) {
      if ((int) $file->id() === $fid) {
        return $file;
      }
    }
    return NULL;
  }

  /**
   * Returns the file storage.
   *
   * @return \Drupal\Core\Entity\EntityStorageInterface
   *   The storage.
   */
  protected function fileStorage(): EntityStorageInterface {
    if (!$this->entityTypeManager) {
      throw new \LogicException('Create explorers with the plugin.manager.ai_api_explorer service.');
    }
    return $this->entityTypeManager->getStorage('file');
  }

  /**
   * {@inheritdoc}
   */
  protected function supportsArchiveExport(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  protected function archiveFileKeys(): array {
    return ['image_fid' => 'image'];
  }

  /**
   * {@inheritdoc}
   */
  protected function importInput(array $input): array {
    return self::importPlainValues($input, ['provider']);
  }

}
