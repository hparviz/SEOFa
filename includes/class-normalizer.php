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
}
