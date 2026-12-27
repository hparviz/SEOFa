<?php
/**
 * Text typed with the wrong keyboard layout: «jvhc,» is «ترازو» typed while the keyboard was set to English,
 * and «هحاخدث» is "iphone" typed while it was set to Persian.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Converts between the Persian standard keyboard (ISIRI 9147) and the US English one.
 */
final class Keyboard {

	/** Shorter searches are not converted: too many short words exist in both languages. */
	const MIN_LETTERS = 3;

	/**
	 * Key of the English keyboard => Persian letter.
	 *
	 * @var array<string,string>
	 */
	const KEYS = array(
		'q'  => 'ض',
		'w'  => 'ص',
		'e'  => 'ث',
		'r'  => 'ق',
		't'  => 'ف',
		'y'  => 'غ',
		'u'  => 'ع',
		'i'  => 'ه',
		'o'  => 'خ',
		'p'  => 'ح',
		'['  => 'ج',
		']'  => 'چ',
		'a'  => 'ش',
		's'  => 'س',
		'd'  => 'ی',
		'f'  => 'ب',
		'g'  => 'ل',
		'h'  => 'ا',
		'j'  => 'ت',
		'k'  => 'ن',
		'l'  => 'م',
		';'  => 'ک',
		"'"  => 'گ',
		'z'  => 'ظ',
		'x'  => 'ط',
		'c'  => 'ز',
		'v'  => 'ر',
		'b'  => 'ذ',
		'n'  => 'د',
		'm'  => 'پ', // The older Windows layout has «ئ» here and «پ» on the backslash.
		','  => 'و',
		'\\' => 'پ',
		'H'  => 'آ',
		'C'  => 'ژ',
	);

	/**
	 * Whether Latin text has signs where English has none, but Persian words typed on that keyboard do:
	 * «;jhf» (کتاب), «',ad» (گوشی), «n,vfdk» (دوربین).
	 *
	 * @param string $text Search text.
	 * @return bool
	 */
	public static function is_suspicious( $text ) {
		return 1 === preg_match( '/[;\[\]\\\\]|(?:^|\s)[,\']|,\S/', (string) $text );
	}

	/**
	 * The text as it would be on the other keyboard.
	 *
	 * @param string $text Search text.
	 * @return string Empty when it cannot be text typed with the wrong keyboard.
	 */
	public static function convert( $text ) {
		$text = trim( Normalizer::normalize( $text ) );
		if ( Normalizer::has_arabic_script( $text ) ) {
			if ( preg_match( '/[a-z]/i', $text ) ) {
				return ''; // Both alphabets: typed on purpose.
			}
			$map = array_flip( self::KEYS );
			$map = array_merge(
				$map,
				array(
					'پ' => 'm',
					'ئ' => 'm',
					'آ' => 'h',
					'ژ' => 'c',
				)
			);
			$out = strtr( str_replace( Normalizer::ZWNJ, '', $text ), $map );
			$ok  = preg_match_all( '/[a-z]/', $out ) >= self::MIN_LETTERS && ! Normalizer::has_arabic_script( $out );
			return $ok ? $out : '';
		}
		// Capitals other than the two that are Persian letters come from Caps Lock.
		$out = strtr( strtr( $text, self::KEYS ), array_change_key_case( array_diff_key( self::KEYS, array_flip( array( 'H', 'C' ) ) ), CASE_UPPER ) );
		$ok  = preg_match_all( '/\p{Arabic}/u', $out ) >= self::MIN_LETTERS && ! preg_match( '/[a-z]/i', $out );
		return $ok ? $out : '';
	}
}
