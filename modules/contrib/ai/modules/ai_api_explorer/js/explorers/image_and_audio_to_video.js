/**
 * @file
 * The image and audio to video explorer: the shape and length of the video
 * before running, and the facts of each video.
 */

((Drupal, once) => {
  'use strict';

  /**
   * Formats a length in seconds, such as "0:08" or "1:04".
   *
   * The same as the card of the shared input picker, so the picked audio and
   * Output show the same length. Rounded first, so 119.6 is "2:00", not
   * "1:60".
   *
   * @param {number} seconds
   *   The length.
   *
   * @return {string}
   *   The formatted length, or an empty string when unknown.
   */
  const formatLength = (seconds) => {
    if (!Number.isFinite(seconds) || seconds <= 0) {
      return '';
    }
    const total = Math.round(seconds);
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const rest = String(total % 60).padStart(2, '0');
    return hours ? `${hours}:${String(minutes).padStart(2, '0')}:${rest}` : `${minutes}:${rest}`;
  };

  /**
   * Describes the shape of an image or video, such as "2:3 portrait".
   *
   * @param {number} width
   *   The width in pixels.
   * @param {number} height
   *   The height in pixels.
   *
   * @return {string}
   *   The shape and the size.
   */
  const formatShape = (width, height) => {
    const ratio = width / height;
    const size = `${width} × ${height}`;
    if (Math.abs(ratio - 1) < 0.02) {
      return Drupal.t('1:1 square · @size', { '@size': size });
    }
    const common = [[2, 3], [3, 4], [4, 5], [9, 16], [1, 2], [3, 2], [4, 3], [5, 4], [16, 9], [2, 1]];
    const match = common.find(([w, h]) => Math.abs(w / h - ratio) < 0.02);
    const args = {
      '@ratio': match ? `${match[0]}:${match[1]}` : `${ratio.toFixed(2)}:1`,
      '@size': size,
    };
    return ratio < 1 ? Drupal.t('@ratio portrait · @size', args) : Drupal.t('@ratio landscape · @size', args);
  };

  /**
   * Pauses every other audio and video of the explorer.
   *
   * @param {HTMLElement} root
   *   The explorer.
   * @param {HTMLMediaElement} playing
   *   The one that keeps playing.
   */
  const pauseOthers = (root, playing) => {
    (root || document).querySelectorAll('audio, video').forEach((media) => {
      if (media !== playing && !media.paused) {
        media.pause();
      }
    });
  };

  Drupal.behaviors.aieIavVideo = {
    attach(context) {
      once('aie-iav-video', '[data-aie-iav-video]', context).forEach((video) => {
        const facts = video.parentElement.querySelector('[data-aie-iav-facts]');
        const show = () => {
          if (!video.videoWidth) {
            return;
          }
          // The box takes the shape of the video, which may differ a little
          // from the shape of the image.
          video.style.setProperty('--aie-iav-ratio', (video.videoWidth / video.videoHeight).toFixed(4));
          if (!facts) {
            return;
          }
          facts.textContent = [formatShape(video.videoWidth, video.videoHeight), formatLength(video.duration)].filter(Boolean).join(' · ');
          facts.hidden = false;
        };
        video.addEventListener('loadedmetadata', show);
        video.addEventListener('play', () => pauseOthers(video.closest('.aie'), video));
        if (video.readyState > 0) {
          show();
        }
      });
    },
  };

  Drupal.behaviors.aieIavPicker = {
    attach(context) {
      once('aie-iav-picker', '[data-aie-iav-out]', context).forEach((out) => {
        const form = out.closest('form');
        // Output reads the preview of the shared input picker, which shows
        // the picked file from an upload, a recent run or the media library,
        // so the two always agree. Its image is the original file.
        const lines = [
          {
            fieldset: form.querySelector('[data-aie-iav-input="image"]'),
            value: out.querySelector('[data-aie-iav-shape]'),
            read: (preview) => {
              const image = preview.querySelector('img');
              return image && !image.hidden && image.getAttribute('src') && image.complete && image.naturalWidth ? formatShape(image.naturalWidth, image.naturalHeight) : '';
            },
          },
          {
            fieldset: form.querySelector('[data-aie-iav-input="audio"]'),
            value: out.querySelector('[data-aie-iav-length]'),
            read: (preview) => {
              const audio = preview.querySelector('audio');
              return audio && !audio.hidden && audio.getAttribute('src') && audio.readyState > 0 ? formatLength(audio.duration) : '';
            },
          },
        ];
        lines.forEach(({ fieldset, value, read }) => {
          if (!fieldset || !value) {
            return;
          }
          const fallback = value.textContent;
          const update = () => {
            const preview = fieldset.querySelector('.aie-file__preview');
            value.textContent = (preview && !preview.hidden && read(preview)) || fallback;
          };
          // Media and image events do not bubble, so they are caught on the
          // way down. The picker shows, swaps and hides its preview by
          // attributes, also for a media library pick, which has no change
          // event.
          ['load', 'error', 'loadedmetadata', 'emptied'].forEach((type) => fieldset.addEventListener(type, update, true));
          new MutationObserver(update).observe(fieldset, { subtree: true, attributes: true, attributeFilter: ['hidden', 'src'] });
          update();
        });
      });
    },
  };
})(Drupal, once);
