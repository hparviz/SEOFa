<?php
/**
 * Settings (option seofa_settings): which parts are on, the writing rules, the phrases to leave alone.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and cleans the settings.
 */
final class Settings {

	const OPTION = 'seofa_settings';

	/** Longest list of phrases to leave alone, and the longest phrase. */
	const MAX_PHRASES = 1000;
	const MAX_LENGTH  = 200;

	/** Parts of the plugin that can be turned off. */
	const FEATURES = array( 'analysis', 'writing', 'slugs', 'search', 'keyboard', 'report', 'autofix', 'images', 'links' );

	/** Most lines of synonyms, words on a line, and letters on a line. */
	const MAX_SYNONYMS = 200;
	const MAX_WORDS    = 10;
	const MAX_LINE     = 300;

	/** Rules of the writing checker (seofa-writing.js). */
	const RULES = array( 'mi', 'plural', 'suffix', 'letters', 'punct', 'quotes' );

	/**
	 * Settings of a new installation.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'analysis'   => 1,
			'writing'    => 1,
			'slugs'      => 1,
			'search'     => 1,
			'keyboard'   => 1,
			'report'     => 1,
			'autofix'    => 0,
			'images'     => 1,
			'links'      => 1,
			'synonyms'   => array(),
			'rules'      => array_fill_keys( self::RULES, 1 ),
			'types'      => array( 'post', 'page', 'product' ),
			'taxonomies' => array( 'category', 'post_tag', 'product_cat', 'product_tag', 'product_brand' ),
			'ignore'     => array(),
			'uninstall'  => 0,
		);
	}

	/**
	 * All settings, with defaults for what is not stored.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Whether a part of the plugin is on.
	 *
	 * @param string $feature One of FEATURES.
	 * @return bool
	 */
	public static function is_on( $feature ) {
		$all = self::all();
		return ! empty( $all[ $feature ] );
	}

	/**
	 * Post types the site check can cover: public ones with a title or an editor.
	 *
	 * @return array Name => label.
	 */
	public static function available_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
			if ( 'attachment' !== $name && post_type_supports( $name, 'title' ) ) {
				$types[ $name ] = $type->labels->name;
			}
		}
		return $types;
	}

	/**
	 * Taxonomies the site check can cover: public ones that are edited in the dashboard.
	 *
	 * @return array Name => label.
	 */
	public static function available_taxonomies() {
		$taxonomies = array();
		foreach ( get_taxonomies(
			array(
				'public'  => true,
				'show_ui' => true,
			),
			'objects'
		) as $name => $taxonomy ) {
			$taxonomies[ $name ] = $taxonomy->labels->name;
		}
		return $taxonomies;
	}

	/**
	 * Clean the settings before they are saved.
	 *
	 * @param mixed $in Submitted settings.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = array( 'uninstall' => empty( $in['uninstall'] ) ? 0 : 1 );
		foreach ( self::FEATURES as $feature ) {
			$out[ $feature ] = empty( $in[ $feature ] ) ? 0 : 1;
		}
		foreach ( self::RULES as $rule ) {
			$out['rules'][ $rule ] = empty( $in['rules'][ $rule ] ) ? 0 : 1;
		}
		foreach ( array( 'types', 'taxonomies' ) as $list ) {
			$out[ $list ] = array_values( array_filter( array_map( 'sanitize_key', array_filter( (array) ( $in[ $list ] ?? array() ), 'is_string' ) ) ) );
		}
		$out['ignore']   = self::phrases( $in['ignore'] ?? array() );
		$out['synonyms'] = self::synonyms( $in['synonyms'] ?? array() );
		return $out;
	}

	/**
	 * Clean a list of phrases: an array, or text with one phrase on each line.
	 *
	 * @param mixed $in Phrases.
	 * @return string[]
	 */
	public static function phrases( $in ) {
		$lines = is_array( $in ) ? $in : preg_split( '/\R/u', (string) $in );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			// Not sanitize_text_field(): a phrase may hold a ZWNJ or a quotation mark, and is only used as text.
			$line = is_string( $line ) ? trim( wp_strip_all_tags( wp_check_invalid_utf8( $line ), true ) ) : '';
			if ( '' !== $line && strlen( $line ) <= self::MAX_LENGTH ) {
				$out[] = $line;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, self::MAX_PHRASES );
	}

	/**
	 * Clean the synonyms: on each line, words that mean the same, with a comma between them.
	 *
	 * @param mixed $in Lines: an array, or text.
	 * @return string[] Lines with at least two words.
	 */
	public static function synonyms( $in ) {
		$lines = is_array( $in ) ? $in : preg_split( '/\R/u', wp_check_invalid_utf8( (string) $in ) );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line  = is_string( $line ) ? mb_substr( wp_strip_all_tags( wp_check_invalid_utf8( $line ), true ), 0, self::MAX_LINE, 'UTF-8' ) : '';
			$words = array();
			foreach ( (array) preg_split( '/[,،;؛=|]/u', $line ) as $word ) {
				$word = trim( $word );
				$key  = Search::key( $word );
				if ( mb_strlen( $key, 'UTF-8' ) >= 2 && ! isset( $words[ $key ] ) ) {
					$words[ $key ] = $word;
				}
			}
			if ( count( $words ) > 1 ) {
				$out[] = implode( '، ', array_slice( $words, 0, self::MAX_WORDS ) );
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, self::MAX_SYNONYMS );
	}

	/**
	 * The synonyms for the search.
	 *
	 * @return array[] Groups of words that mean the same, each search key => word.
	 */
	public static function synonym_keys() {
		$groups = array();
		foreach ( (array) self::all()['synonyms'] as $line ) {
			$group = array();
			foreach ( explode( '، ', $line ) as $word ) {
				$group[ Search::key( $word ) ] = $word;
			}
			$groups[] = $group;
		}
		return $groups;
	}

	/**
	 * Add or remove a phrase to leave alone.
	 *
	 * @param string $phrase Phrase.
	 * @param bool   $add    Add, or remove.
	 * @return string[] The new list.
	 */
	public static function set_ignored( $phrase, $add ) {
		$all  = self::all();
		$list = array_values( array_diff( $all['ignore'], self::phrases( array( $phrase ) ) ) );
		if ( $add ) {
			$list = self::phrases( array_merge( array( $phrase ), $list ) );
		}
		$all['ignore'] = $list;
		update_option( self::OPTION, $all );
		return $list;
	}

	/**
	 * What the writing checker in the browser needs (window.seofaWritingConfig).
	 *
	 * @return array
	 */
	public static function writing_config() {
		$all = self::all();
		return array(
			'rules'  => array_map( 'boolval', $all['rules'] ),
			'ignore' => $all['ignore'],
			'auto'   => ! empty( $all['autofix'] ),
		);
	}
}
