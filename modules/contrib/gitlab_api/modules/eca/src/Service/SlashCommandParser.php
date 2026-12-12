<?php

declare(strict_types=1);

namespace Drupal\eca_gitlab_api\Service;

/**
 * Parses GitLab comment bodies for project-defined slash commands.
 *
 * Line-anchored at column 0, case-sensitive command name, word-boundary
 * required, double-quoted multi-word args, first match wins. Stateless and
 * dependency-free.
 *
 * Like GitLab's own quick actions, lines inside fenced code blocks (``` and
 * ~~~), multi-line block quotes (>>>) and HTML blocks are ignored. Openers
 * and closers follow the CommonMark rules as implemented by the Markdown
 * parser GitLab uses: a block that is detected by mistake would turn every
 * later block inside out.
 */
final class SlashCommandParser {

  /**
   * The opener of a multi-line block quote, capturing its fence.
   */
  private const QUOTE_OPENER = '/^ {0,3}(>{3,})[ \t]*$/';

  /**
   * The opener of a fenced code block, capturing its fence.
   *
   * A backtick fence must not be followed by another backtick.
   */
  private const FENCE_OPENER = '/^ {0,3}(`{3,}(?=[^`]*$)|~{3,})/';

  /**
   * A blank line, which also ends HTML blocks of the types 6 and 7.
   */
  private const BLANK_LINE = '/^[ \t]*$/';

  /**
   * HTML block starts of the types 1 to 6, mapped to the end of the block.
   */
  private const HTML_BLOCKS = [
    '/^ {0,3}<(?:script|pre|textarea|style)(?:\s|>|$)/i' => '/<\/(?:script|pre|textarea|style)>/i',
    '/^ {0,3}<!--/' => '/-->/',
    '/^ {0,3}<\?/' => '/\?>/',
    '/^ {0,3}<!\[CDATA\[/i' => '/\]\]>/',
    '/^ {0,3}<![a-z]/i' => '/>/',
    '/^ {0,3}<\/?(?:address|article|aside|base|basefont|blockquote|body|caption|center|col|colgroup|dd|details|dialog|dir|div|dl|dt|fieldset|figcaption|figure|footer|form|frame|frameset|h[1-6]|head|header|hr|html|iframe|legend|li|link|main|menu|menuitem|nav|noframes|ol|optgroup|option|p|param|search|section|summary|table|tbody|td|tfoot|th|thead|title|tr|track|ul)(?:\s|\/?>|$)/i' => self::BLANK_LINE,
  ];

  /**
   * An HTML block start of type 7: a line holding one open or closing tag.
   */
  private const HTML_TAG_LINE = '/^ {0,3}<(?:[a-z][a-z0-9-]*(?:\s+[a-z_:][a-z0-9:._-]*(?:\s*=\s*(?:[^\s"\'=<>`]+|\'[^\']*\'|"[^"]*"))?)*\s*\/?|\/[a-z][a-z0-9-]*\s*)>\s*$/i';

  /**
   * A line that starts a block quote, an ATX heading or a list item.
   */
  private const NON_PARAGRAPH = '/^ {0,3}(?:>|#{1,6}(?:[ \t]|$)|[-+*](?:[ \t]|$)|\d{1,9}[.)](?:[ \t]|$))/';

  /**
   * A line indented by four or more columns.
   */
  private const INDENTED = '/^ {0,3}(?: {4}|\t)/';

  /**
   * Parses a comment body for a slash command.
   *
   * @param string $body
   *   The comment body.
   * @param array<string, array{label: string, args: array<int, array{name: string, required?: bool}>}> $vocabulary
   *   The slash-command vocabulary.
   */
  public function parse(string $body, array $vocabulary): ?SlashCommandMatch {
    if ($body === '' || $vocabulary === []) {
      return NULL;
    }
    $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];

    // The pattern of the line that ends the skipped block, if any. Blocks
    // nested in a skipped block are not tracked: their lines are skipped
    // anyway, and the end of the outer block wins, as in GitLab.
    $blockEnd = NULL;
    // Whether the previous line belongs to a paragraph, which an HTML block
    // of type 7 cannot interrupt.
    $paragraph = FALSE;

    foreach ($lines as $line) {
      if ($blockEnd !== NULL) {
        if (preg_match($blockEnd, $line)) {
          $blockEnd = NULL;
        }
        continue;
      }
      if (preg_match(self::BLANK_LINE, $line)) {
        $paragraph = FALSE;
        continue;
      }
      $end = $this->blockEnd($line, $paragraph);
      if ($end !== NULL) {
        $blockEnd = $end === '' ? NULL : $end;
        $paragraph = FALSE;
        continue;
      }
      // An indented line continues a paragraph or is indented code.
      if (!preg_match(self::INDENTED, $line)) {
        $paragraph = !preg_match(self::NON_PARAGRAPH, $line);
      }
      if ($line[0] !== '/') {
        continue;
      }
      $match = $this->parseLine($line, $vocabulary);
      if ($match !== NULL) {
        return $match;
      }
    }
    return NULL;
  }

  /**
   * Detects the start of a block whose lines are skipped.
   *
   * @param string $line
   *   A non-blank line outside any skipped block.
   * @param bool $paragraph
   *   Whether the previous line belongs to a paragraph.
   *
   * @return string|null
   *   The pattern of the line that ends the block, an empty string for an
   *   HTML block that ends on this line, or NULL if the line does not start
   *   a skipped block.
   */
  private function blockEnd(string $line, bool $paragraph): ?string {
    if (preg_match(self::QUOTE_OPENER, $line, $m)) {
      return '/^ {0,3}>{' . strlen($m[1]) . ',}[ \t]*$/';
    }
    if (preg_match(self::FENCE_OPENER, $line, $m)) {
      return '/^ {0,3}' . $m[1][0] . '{' . strlen($m[1]) . ',}[ \t]*$/';
    }
    if (!preg_match('/^ {0,3}</', $line)) {
      return NULL;
    }
    foreach (self::HTML_BLOCKS as $start => $end) {
      if (preg_match($start, $line)) {
        // Blocks of the types 1 to 5 may end on their start line.
        return $end !== self::BLANK_LINE && preg_match($end, $line) ? '' : $end;
      }
    }
    if (!$paragraph && preg_match(self::HTML_TAG_LINE, $line)) {
      return self::BLANK_LINE;
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  private function parseLine(string $line, array $vocabulary): ?SlashCommandMatch {
    $line = rtrim($line);

    // Word chars plus ':' and '-' so namespaced commands like /ai:needsWork,
    // /priority::high, /needs-review match. '.' excluded so /triage. matches
    // /triage.
    if (!preg_match('/^\/(\w[\w:-]*)(.*)$/', $line, $m)) {
      return NULL;
    }
    $name = $m[1];
    $rest = $m[2];

    if (!isset($vocabulary[$name])) {
      return NULL;
    }
    $argsSpec = $vocabulary[$name]['args'] ?? [];

    $values = $this->tokenizeArgs($rest);

    $args = [];
    foreach ($argsSpec as $i => $spec) {
      $value = $values[$i] ?? '';
      if ($value === '') {
        if (!empty($spec['required'])) {
          return NULL;
        }
        continue;
      }
      $args[$spec['name']] = $value;
    }
    return new SlashCommandMatch($name, $args);
  }

  /**
   * Tokenizes a slash-command argument string.
   *
   * @return list<string>
   *   Parsed argument values, in positional order.
   */
  private function tokenizeArgs(string $rest): array {
    $rest = trim($rest);
    if ($rest === '') {
      return [];
    }
    $rest = preg_replace('/^[^\w"]+/', '', $rest) ?? '';
    if ($rest === '') {
      return [];
    }
    $out = [];
    if (preg_match_all('/"([^"]*)"|(\S+)/', $rest, $matches, PREG_SET_ORDER)) {
      foreach ($matches as $m) {
        $out[] = $m[1] !== '' ? $m[1] : ($m[2] ?? '');
      }
    }
    return $out;
  }

}
