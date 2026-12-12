<?php

declare(strict_types=1);

namespace Drupal\gitlab_api;

/**
 * Keeps GitLab from running quick actions found in text sent to it.
 *
 * GitLab runs a quick action such as "/close" or "/assign @user" when a
 * line of a description or comment starts with "/" in its first column. It
 * removes any "\r" before matching, and does so for text written through the
 * API too; no API parameter turns this off.
 */
final class QuickActions {

  /**
   * Puts one space before every line that starts with "/".
   *
   * GitLab only treats "/" in the first column as a quick action, and
   * Markdown drops leading spaces of paragraph lines, so the text renders
   * unchanged. Lines inside code blocks get the space too: telling them apart
   * would need a full Markdown parser, and a naive one can be fooled. Carriage
   * returns before the "/" are kept and skipped, because GitLab removes them
   * before matching.
   *
   * Apply this last and never trim the result: a trim would remove the space
   * of the first line again.
   *
   * @param string $text
   *   The text to send to GitLab.
   *
   * @return string
   *   The text without lines that GitLab could run as quick actions.
   */
  public static function neutralize(string $text): string {
    // No "u" modifier: the pattern is ASCII only, and invalid UTF-8 must not
    // make the replacement fail. A failing replacement returns NULL, which the
    // return type rejects instead of sending the text unchanged.
    return preg_replace('/^\r*\K\//m', ' /', $text);
  }

}
