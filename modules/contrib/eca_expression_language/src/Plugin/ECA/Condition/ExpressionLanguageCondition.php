<?php

namespace Drupal\eca_expression_language\Plugin\ECA\Condition;

use Symfony\Component\ExpressionLanguage\SyntaxError;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\eca\Attribute\EcaCondition;
use Drupal\eca\Plugin\ECA\Condition\ConditionBase;
use Drupal\eca\Plugin\ECA\PluginFormTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

/**
 * ECA condition plugin for expression language.
 */
#[EcaCondition(
  id: 'eca_el',
  label: new TranslatableMarkup('Expression language condition'),
  description: new TranslatableMarkup('Evaluates an expression language expression.'),
  version_introduced: '1.0.0',
)]
class ExpressionLanguageCondition extends ConditionBase {
  use PluginFormTrait;

  /**
   * The logger factory.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  protected LoggerChannelFactoryInterface $loggerFactory;

  /**
   * This flag indicates whether Token replacement should be applied beforehand.
   *
   * @var bool
   */
  protected static bool $replaceTokens = TRUE;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = parent::create($container,
        $configuration,
        $plugin_id,
        $plugin_definition);
    $instance->loggerFactory = $container->get('logger.factory');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'el' => '',
      'error_fallback' => 'no',
    ] + parent::defaultConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form['el'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Expression'),
      '#default_value' => $this->getEl(),
      '#weight' => -90,
      '#description' => $this->t('The expression to be evaluated.'),
    ];
    $form['error_fallback'] = [
      '#type' => 'select',
      '#title' => $this->t('Fallback value'),
      '#options' => [
        'yes' => $this->t('True'),
        'no' => $this->t('False'),
      ],
      '#default_value' => $this->getFallbackValue(),
      '#weight' => -89,
      '#description' => $this->t('Condition value in case
        the expression processing fails, false otherwise.'),
      '#eca_token_select_option' => FALSE,
    ];
    return parent::buildConfigurationForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    $this->configuration['el'] = $form_state->getValue('el');
    $this->configuration['error_fallback'] = $form_state->getValue('error_fallback');
    parent::submitConfigurationForm($form, $form_state);
  }

  /**
   * {@inheritDoc}
   */
  public function evaluate(): bool {
    $processedExpression = $this->getEl();
    $variables = [];
    $expressionLanguage = new ExpressionLanguage();
    try {
      if (static::$replaceTokens) {
        $processedExpression = $this->replaceTokensWithVariables($processedExpression, $variables);
      }
      $result = $expressionLanguage->evaluate($processedExpression, $variables);
      if (!is_bool($result)) {
        $this->loggerFactory->get('default')->error(sprintf("The expression
          '%s' must return a boolean value. Returning fallback value.",
          $processedExpression));
        return $this->getFallbackValue() === 'yes';
      }
    }
    catch (SyntaxError $e) {
      $this->loggerFactory->get('default')->error(sprintf("Wrong syntax for
        expression '%s'. Returning fallback value.", $processedExpression));
      return $this->getFallbackValue() === 'yes';
    }
    return $result;
  }

  /**
   * Replaces tokens in the expression with ExpressionLanguage variable names.
   *
   * Tokens outside string literals (e.g. [val] > 3) are replaced by a
   * variable holding the number, boolean or null the token value represents.
   * Tokens inside string literals (e.g. "[val]" == "test") are replaced by a
   * variable holding the string value of the token, concatenated with the
   * remaining parts of the literal (e.g. "a [val] b" becomes
   * ("a " ~ token_0 ~ " b")).
   *
   * @param string $expression
   *   The expression containing tokens.
   * @param array $variables
   *   The variables array to fill, passed by reference.
   *
   * @return string
   *   The expression with tokens replaced by variable names.
   *
   * @throws \Symfony\Component\ExpressionLanguage\SyntaxError
   *   When a token outside string literals is not a number, boolean or null.
   */
  protected function replaceTokensWithVariables(string $expression, array &$variables): string {
    // Same string literal pattern as Symfony ExpressionLanguage Lexer.
    $stringPattern = '/"([^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+)"|\'([^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+)\'/s';
    preg_match_all($stringPattern, $expression, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    $result = '';
    $offset = 0;
    foreach ($matches as $match) {
      [$literal, $position] = $match[0];
      $result .= $this->replaceUnquotedTokens(substr($expression, $offset, $position - $offset), $expression, $variables);
      $result .= $this->replaceQuotedTokens($literal, $expression, $variables);
      $offset = $position + strlen($literal);
    }
    $result .= $this->replaceUnquotedTokens(substr($expression, $offset), $expression, $variables);
    return $result;
  }

  /**
   * Replaces tokens found outside string literals by variables.
   *
   * @param string $part
   *   A part of the expression which contains no string literal.
   * @param string $expression
   *   The whole expression, used to generate unique variable names.
   * @param array $variables
   *   The variables array to fill, passed by reference.
   *
   * @return string
   *   The part with tokens replaced by variable names.
   *
   * @throws \Symfony\Component\ExpressionLanguage\SyntaxError
   *   When a token value is not a number, boolean or null.
   */
  protected function replaceUnquotedTokens(string $part, string $expression, array &$variables): string {
    $map = [];
    foreach ($this->scanTokens($part) as $rawToken) {
      $value = $this->toLiteralValue($rawToken, (string) $this->tokenService->replace($rawToken));
      $map[$rawToken] = $this->addVariable($value, $expression, $variables);
    }
    return strtr($part, $map);
  }

  /**
   * Converts an unquoted token value to the literal it represents.
   *
   * @param string $rawToken
   *   The raw token, for the error message.
   * @param string $value
   *   The token value.
   *
   * @return int|float|bool|null
   *   The number, boolean or null the value represents.
   *
   * @throws \Symfony\Component\ExpressionLanguage\SyntaxError
   *   When the value is not a number, boolean or null.
   */
  protected function toLiteralValue(string $rawToken, string $value): int|float|bool|null {
    $trimmed = trim($value);
    if (is_numeric($trimmed)) {
      return $trimmed + 0;
    }
    return match ($trimmed) {
      'true', 'TRUE' => TRUE,
      'false', 'FALSE' => FALSE,
      'null', 'NULL' => NULL,
      default => throw new SyntaxError(sprintf('Token %s outside quotes must be a number, a boolean or null.', $rawToken)),
    };
  }

  /**
   * Replaces tokens found inside a string literal by a concatenation.
   *
   * @param string $literal
   *   The string literal, including its surrounding quotes.
   * @param string $expression
   *   The whole expression, used to generate unique variable names.
   * @param array $variables
   *   The variables array to fill, passed by reference.
   *
   * @return string
   *   The literal unchanged if it contains no token, otherwise a parenthesized
   *   concatenation of string literals and variable names.
   */
  protected function replaceQuotedTokens(string $literal, string $expression, array &$variables): string {
    $content = stripcslashes(substr($literal, 1, -1));
    $tokens = $this->scanTokens($content);
    if (!$tokens) {
      return $literal;
    }
    // Longest tokens first so that a token is never split by a shorter one.
    usort($tokens, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
    $pattern = '/(' . implode('|', array_map(static fn(string $token): string => preg_quote($token, '/'), $tokens)) . ')/';
    $parts = [];
    foreach (preg_split($pattern, $content, -1, PREG_SPLIT_DELIM_CAPTURE) as $index => $segment) {
      if ($index % 2) {
        $parts[] = $this->addVariable((string) $this->tokenService->replace($segment), $expression, $variables);
      }
      elseif ($segment !== '') {
        $parts[] = '"' . addcslashes($segment, "\0..\37\"\\") . '"';
      }
    }
    return '(' . implode(' ~ ', $parts) . ')';
  }

  /**
   * Returns the unique raw tokens found in a text.
   *
   * @param string $text
   *   The text to scan.
   *
   * @return string[]
   *   The raw tokens.
   */
  protected function scanTokens(string $text): array {
    $rawTokens = [];
    foreach ($this->tokenService->scan($text) as $tokens) {
      foreach ($tokens as $rawToken) {
        $rawTokens[$rawToken] = $rawToken;
      }
    }
    return array_values($rawTokens);
  }

  /**
   * Adds a variable and returns its unique name.
   *
   * @param mixed $value
   *   The variable value.
   * @param string $expression
   *   The whole expression, so the name does not collide with its content.
   * @param array $variables
   *   The variables array to fill, passed by reference.
   *
   * @return string
   *   The variable name.
   */
  protected function addVariable(mixed $value, string $expression, array &$variables): string {
    $placeholder = 'token_' . count($variables);
    while (str_contains($expression, $placeholder)) {
      $placeholder .= '_';
    }
    $variables[$placeholder] = $value;
    return $placeholder;
  }

  /**
   * Get the fallback value in case of error.
   *
   * @return string
   *   The fallback 'yes' for returning true, 'no' otherwise.
   */
  protected function getFallbackValue(): string {
    return $this->configuration['error_fallback'] ?? 'no';
  }

  /**
   * Returns the expression.
   *
   * @return string
   *   The expression.
   */
  protected function getEl(): string {
    return $this->configuration['el'] ?? '';
  }

}
