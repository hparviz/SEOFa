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
	 * The shapes of the letters, which Unicode has for old files: a text copied out of a PDF is often made
	 * of them. First code point => the letters from there, each in this number of shapes.
	 */
	const SHAPES = array(
		array( 0xFB56, 4, 'پ' ),
		array( 0xFB7A, 4, 'چ' ),
		array( 0xFB8A, 2, 'ژ' ),
		array( 0xFB8E, 4, 'ک گ' ),
		array( 0xFBFC, 4, 'ی' ),
		array( 0xFE80, 1, 'ء' ),
		array( 0xFE81, 2, 'آ أ ؤ إ' ),
		array( 0xFE89, 4, 'ئ' ),
		array( 0xFE8D, 2, 'ا' ),
		array( 0xFE8F, 4, 'ب' ),
		array( 0xFE93, 2, 'ة' ),
		array( 0xFE95, 4, 'ت ث ج ح خ' ),
		array( 0xFEA9, 2, 'د ذ ر ز' ),
		array( 0xFEB1, 4, 'س ش ص ض ط ظ ع غ ف ق ک ل م ن ه' ),
		array( 0xFEED, 2, 'و ی' ),
		array( 0xFEF1, 4, 'ی' ),
		array( 0xFEF5, 2, 'لآ لأ لإ لا' ),
	);

	/**
	 * Letters in place of their shapes: «ﮐﺘﺎﺏ» → «کتاب».
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain_letters( $text ) {
		static $map = array();
		if ( ! $map ) {
			foreach ( self::SHAPES as list( $code, $count, $letters ) ) {
				foreach ( explode( ' ', $letters ) as $letter ) {
					for ( $i = 0; $i < $count; $i++, $code++ ) {
						// All of them are three bytes in UTF-8.
						$map[ chr( 0xE0 | $code >> 12 ) . chr( 0x80 | $code >> 6 & 0x3F ) . chr( 0x80 | $code & 0x3F ) ] = $letter;
					}
				}
			}
		}
		return strtr( $text, $map );
	}

	/**
	 * Arabic → Persian letters, remove diacritics and tatweel. Everything else is kept.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = strtr( self::plain_letters( (string) $text ), self::LETTERS );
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
	 * Letters a search also finds in another form. Only in this direction: «آشپزخانه» is often typed
	 * without the madda, but a search for «آب» must not find «کتاب».
	 *
	 * @var array<string,string>
	 */
	const SEARCH_CLASSES = array(
		'ی' => '[یيىئ]',
		'ک' => '[کك]',
		'ا' => '[اآأإ]',
		'و' => '[وؤ]',
		'ه' => '[هةۀ]',
	);

	/** The digits 0 to 9 in Persian and Arabic. */
	const DIGITS = array( array( '۰', '٠' ), array( '۱', '١' ), array( '۲', '٢' ), array( '۳', '٣' ), array( '۴', '٤' ), array( '۵', '٥' ), array( '۶', '٦' ), array( '۷', '٧' ), array( '۸', '٨' ), array( '۹', '٩' ) );

	/**
	 * Regular expression that finds a search key in a text that is not normalized: the letters of the key,
	 * each in all its forms, with ZWNJ, spaces, diacritics or tatweel between them. Understood by MySQL 8,
	 * MariaDB and PHP.
	 *
	 * @param string $key Term already passed through search_key().
	 * @return string
	 */
	public static function search_pattern( $key ) {
		$classes = self::SEARCH_CLASSES;
		foreach ( self::DIGITS as $digit => $forms ) {
			$class = '[' . $digit . implode( '', $forms ) . ']';
			foreach ( array_merge( array( (string) $digit ), $forms ) as $form ) {
				$classes[ $form ] = $class;
			}
		}
		$letters = array();
		foreach ( (array) preg_split( '//u', $key, -1, PREG_SPLIT_NO_EMPTY ) as $letter ) {
			$letters[] = $classes[ $letter ] ?? preg_replace( '/[\\\\.+*?\[\]^$(){}|\/#-]/', '\\\\$0', $letter );
		}
		return implode( "[\u{00A0}\u{200C} \u{064B}-\u{0652}\u{0670}\u{0640}]*", $letters );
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
	 * The same for every spelling of a name: Persian letters and Latin digits, no diacritics, lower case, and
	 * no spaces or ZWNJ except between two digits, so «سایز 6» is «سایز6» but «6 5» is not «65».
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function spelling_key( $name ) {
		$key = mb_strtolower( self::normalize( $name ), 'UTF-8' );
		foreach ( self::DIGITS as $digit => $forms ) {
			$key = str_replace( $forms, (string) $digit, $key );
		}
		$key = (string) preg_replace( '/[\s\x{00A0}\x{200B}-\x{200F}\x{FEFF}]+/u', ' ', $key );
		return (string) preg_replace( '/(?<![0-9]) | (?![0-9])/', '', $key );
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
