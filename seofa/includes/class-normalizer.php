<?php
/**
 * Persian text normalization. Mirrors SEOfaMatcher.normalize() in assets/js/seofa-matcher.js;
 * both are tested against tests/fixtures/normalize.json.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless helpers for Persian text.
 */
final class Normalizer {

	const ZWNJ = "\u{200C}";

	/**
	 * Arabic letters that Persian writes differently.
	 *
	 * @var array<string,string>
	 */
	const LETTERS = array(
		"\u{064A}" => "\u{06CC}", // Arabic yeh ي → Persian yeh ی.
		"\u{0649}" => "\u{06CC}", // Alef maksura ى → Persian yeh ی.
		"\u{0643}" => "\u{06A9}", // Arabic kaf ك → Persian kaf ک.
	);

	/**
	 * Diacritics (harakat), superscript alef and tatweel.
	 */
	const MARKS_REGEX = '/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u';

	/**
	 * Arabic → Persian letters, remove diacritics and tatweel. Everything else is kept.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = strtr( (string) $text, self::LETTERS );
		return (string) preg_replace( self::MARKS_REGEX, '', $text );
	}

	/**
	 * Prepares text for WordPress slug generation: normalize, and turn ZWNJ into a word
	 * separator instead of letting WordPress delete it (which glues «لپ‌تاپ» into «لپتاپ»).
	 *
	 * @param string $text Title or slug typed by the user.
	 * @return string
	 */
	public static function slug_source( $text ) {
		return str_replace( self::ZWNJ, '-', self::normalize( $text ) );
	}

	/**
	 * Whether the text contains something slug_source() would change.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function needs_slug_fix( $text ) {
		return self::slug_source( $text ) !== (string) $text;
	}

	/**
	 * Characters the search comparison ignores, and what it turns them into. Applied to the
	 * database columns in SQL (see Search::sql_normalized()) and to the search term in PHP
	 * (search_key()), so both sides are compared in the same form.
	 *
	 * @return array<string,string>
	 */
	public static function search_map() {
		return self::LETTERS + array(
			self::ZWNJ => '',
			' '        => '',
			"\u{064B}" => '', // Diacritics (harakat and tanwin) U+064B–U+0652.
			"\u{064C}" => '',
			"\u{064D}" => '',
			"\u{064E}" => '',
			"\u{064F}" => '',
			"\u{0650}" => '',
			"\u{0651}" => '',
			"\u{0652}" => '',
			"\u{0670}" => '', // Superscript alef.
			"\u{0640}" => '', // Tatweel.
		);
	}

	/**
	 * Form of a search term that is compared with the normalized columns: Persian letters,
	 * no diacritics, and no ZWNJ or space, so «لپ‌تاپ», «لپ تاپ» and «لپتاپ» are one word.
	 *
	 * @param string $term Search term.
	 * @return string
	 */
	public static function search_key( $term ) {
		return strtr( (string) $term, self::search_map() );
	}

	/**
	 * Light stemmer for one search term: drops the plural «ها(ی|یی)» and the ezafe «ی» after a
	 * vowel, so «ترازوهای» and «ترازوی» also find «ترازو». The stem is matched as a substring,
	 * so it still finds the plural forms. Short words are kept as they are («تنها»).
	 *
	 * @param string $key Term already passed through search_key().
	 * @return string
	 */
	public static function search_stem( $key ) {
		$stem = (string) preg_replace( '/(?<=\p{Arabic}{3})ها(?:یی|ی)?$/u', '', $key );
		if ( $stem === $key ) {
			$stem = (string) preg_replace( '/(?<=\p{Arabic}{2}[وا])ی$/u', '', $key );
		}
		return mb_strlen( $stem, 'UTF-8' ) >= 2 ? $stem : $key;
	}

	/**
	 * Whether the text contains Arabic-script letters (Persian, Arabic, …).
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function has_arabic_script( $text ) {
		return 1 === preg_match( '/\p{Arabic}/u', (string) $text );
	}
}
