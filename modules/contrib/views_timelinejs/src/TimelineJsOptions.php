<?php

namespace Drupal\views_timelinejs;

/**
 * Provides arrays of TimelineJS options suitable for use in form elements.
 */
class TimelineJsOptions {

  /**
   * Returns an array of font set options that are supported by TimelineJS3.
   *
   * @return array
   *   An array of font set names, keyed by the name section of the set's CSS
   *   filename, i.e. 'font.set-name.css'.
   */
  public function fonts(): array {
    /* cSpell:disable */
    return [
      'abril-droidsans' => 'Abril Fatface & Droid Sans',
      'amatic-andika' => 'Amatic & Andika',
      'bevan-pontanosans' => 'Bevan & Pontano Sans',
      'bitter-raleway' => 'Bitter & Raleway',
      'clicker-garamond' => 'Clicker & Garamond',
      'dancing-ledger' => 'Dancing & Ledger',
      'default' => 'Default',
      'fjalla-average' => 'Fjalla & Average',
      'georgia-helvetica' => 'Georgia & Helvetica',
      'knightlab' => 'Knight Lab',
      'lustria-lato' => 'Lustria Lato',
      'medula-lato' => 'Medula One & Lato',
      'oldstandard' => 'Old Standard',
      'opensans-gentiumbook' => 'Open Sans & Gentium Book Basic',
      'playfair-faunaone' => 'Playfair & Fauna One',
      'playfair' => 'Playfair SC & Playfair',
      'pt' => 'PT Sans / PT Serif / PT Sans Narrow',
      'roboto-megrim' => 'Roboto Slab & Megrim',
      'rufina-sintony' => 'Rufina & Sintony',
      'ubuntu' => 'Ubuntu',
      'unicaone-vollkorn' => 'Unica One & Vollkorn',
    ];
    /* cSpell:enable */
  }

  /**
   * Returns an array of language options that are supported by TimelineJS3.
   *
   * @return array
   *   An array of language names, keyed by language code.
   */
  public function languages(): array {
    return [
      'af' => t('Afrikaans'),
      'ar' => t('Arabic'),
      'hy' => t('Armenian'),
      'eu' => t('Basque'),
      'be' => t('Belarusian'),
      'bg' => t('Bulgarian'),
      'ca' => t('Catalan'),
      'zh-cn' => t('Chinese'),
      /* cspell:disable-next-line */
      'hr' => t('Croatian / Hrvatski'),
      'cz' => t('Czech'),
      'da' => t('Danish'),
      'nl' => t('Dutch'),
      'en' => t('English'),
      'en-24hr' => t('English (24-hour time)'),
      'en-week' => t('English (display weeks)'),
      'eo' => t('Esperanto'),
      'et' => t('Estonian'),
      /* cspell:disable-next-line */
      'fo' => t('Faroese'),
      'fa' => t('Farsi'),
      'fi' => t('Finnish'),
      'fr' => t('French'),
      'fy' => t('Frisian'),
      'gl' => t('Galician'),
      'ka' => t('Georgian'),
      /* cspell:disable-next-line */
      'de' => t('German / Deutsch'),
      'el' => t('Greek'),
      'he' => t('Hebrew'),
      'hi' => t('Hindi'),
      'hu' => t('Hungarian'),
      'is' => t('Icelandic'),
      'id' => t('Indonesian'),
      'ga' => t('Irish'),
      'it' => t('Italian'),
      'ja' => t('Japanese'),
      'ko' => t('Korean'),
      'lv' => t('Latvian'),
      'lt' => t('Lithuanian'),
      /* cspell:disable-next-line */
      'lb' => t('Luxembourgish'),
      'ms' => t('Malay'),
      'ne' => t('Nepali'),
      'no' => t('Norwegian'),
      'pl' => t('Polish'),
      'pt' => t('Portuguese'),
      'pt-br' => t('Portuguese (Brazilian)'),
      'ro' => t('Romanian'),
      'rm' => t('Romansh'),
      'ru' => t('Russian'),
      'sr-cy' => t('Serbian - Cyrillic'),
      'sr' => t('Serbian - Latin'),
      'si' => t('Sinhalese'),
      'sk' => t('Slovak'),
      'sl' => t('Slovenian'),
      'es' => t('Spanish'),
      'sv' => t('Swedish'),
      'tl' => t('Tagalog'),
      'ta' => t('Tamil'),
      'zh-tw' => t('Taiwanese'),
      'te' => t('Telugu'),
      'th' => t('Thai'),
      'tr' => t('Turkish'),
      'uk' => t('Ukrainian'),
      'ur' => t('Urdu'),
    ];
  }

}
