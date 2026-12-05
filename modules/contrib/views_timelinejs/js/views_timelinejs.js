/**
 * @file
 * Invokes the TimelineJS library for each timeline listed in Drupal settings.
 */

/* global TL */
(function (Drupal, TL) {
  Drupal.behaviors.viewsTimelineJS = {
    attach(context, settings) {
      Object.values(settings.TimelineJS).forEach((timeline) => {
        if (timeline.processed !== true) {
          window.timeline = new TL.Timeline(
            timeline.embed_id,
            timeline.source,
            timeline.options,
          );
        }
        timeline.processed = true;
      });
    },
  };
})(Drupal, TL);
