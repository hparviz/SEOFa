<?php
/**
 * F2: Persian-aware site search. WordPress (and WooCommerce product search, which uses the
 * same query) compares the search term letter by letter, so «كتاب» with an Arabic kaf, «لپتاپ»
 * without the ZWNJ or the plural «ترازوهای» find nothing. SEOfa rewrites the search part of the
 * query so both sides are compared in one normalized form.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the WHERE clause of WP_Query searches that contain Persian/Arabic words.
 */
final class Search {

	/**
	 * Columns WP_Query can search.
	 *
	 * @var string[]
	 */
	const COLUMNS = array( 'post_title', 'post_excerpt', 'post_content' );

	/**
	 * Whether the search of the visitor was repeated with the other keyboard layout.
	 *
	 * @var bool
	 */
	private static $converted = false;

	/**
	 * Hooks.
	 */
	public function register() {
		/**
		 * Whether SEOfa makes the site search understand Persian. Default true.
		 *
		 * @param bool $enabled Enabled.
		 */
		if ( ! apply_filters( 'seofa_search_enabled', Settings::is_on( 'search' ) ) ) {
			return;
		}
		add_filter( 'posts_search', array( $this, 'filter_search' ), 10, 2 );
		if ( Settings::is_on( 'keyboard' ) ) {
			add_filter( 'the_posts', array( $this, 'retry_keyboard' ), 5, 2 );
		}
	}

	/**
	 * Whether the visitor's search found something only after changing the keyboard layout.
	 *
	 * @return bool
	 */
	public static function was_converted() {
		return self::$converted;
	}

	/**
	 * When a visitor's search finds nothing, try it as typed with the other keyboard layout: «jvhc,» is «ترازو».
	 * Also when it cannot be English: WordPress splits «',ad» («گوشی») at the comma and finds every text with "ad".
	 * The page then shows the results, and the search text, of the converted words.
	 *
	 * @param \WP_Post[] $posts Posts that were found.
	 * @param \WP_Query  $query Query.
	 * @return \WP_Post[]
	 */
	public function retry_keyboard( $posts, $query ) {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() || ! $query->is_search() || is_admin() ) {
			return $posts;
		}
		$typed = $query->get( 's' );
		$text  = is_string( $typed ) && ( ! $posts || Keyboard::is_suspicious( $typed ) ) ? Keyboard::convert( $typed ) : '';
		if ( '' === $text ) {
			return $posts;
		}
		$vars = $query->query_vars;
		unset( $vars['search_terms'], $vars['search_terms_count'], $vars['search_orderby_title'] );
		$vars['s'] = wp_slash( $text ); // WP_Query removes slashes from it.
		$retry     = new \WP_Query( $vars );
		if ( ! $retry->posts || ! self::has_words( $retry->posts, $text ) ) {
			return $posts;
		}
		$query->set( 's', $text );
		$query->found_posts   = $retry->found_posts;
		$query->max_num_pages = $retry->max_num_pages;
		self::$converted      = true;
		return $retry->posts;
	}

	/**
	 * Whether each word starts a word in at least one of the posts. The search also matches inside words, so a
	 * few random letters would nearly always find something.
	 *
	 * @param \WP_Post[] $posts Posts.
	 * @param string     $text  Words.
	 * @return bool
	 */
	private static function has_words( $posts, $text ) {
		$all = '';
		foreach ( $posts as $post ) {
			$all .= ' ' . $post->post_title . ' ' . $post->post_excerpt . ' ' . wp_strip_all_tags( $post->post_content );
		}
		$all = str_replace( Normalizer::ZWNJ, '', Normalizer::normalize( $all ) );
		foreach ( (array) preg_split( '/[\s,]+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$stem = Normalizer::search_stem( Normalizer::search_key( $word ) );
			if ( ! preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( $stem, '/' ) . '/iu', $all ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Rebuilds the search SQL like WP_Query::parse_search(), with normalized comparisons for
	 * Persian terms, and the synonyms from the settings. Searches without Persian/Arabic letters
	 * and without synonyms are left untouched.
	 *
	 * @param string    $search Search SQL WordPress built.
	 * @param \WP_Query $query  Query, by reference.
	 * @return string
	 */
	public function filter_search( $search, $query ) {
		global $wpdb;

		if ( '' === trim( (string) $search ) || ! $query instanceof \WP_Query ) {
			return $search;
		}
		$terms = array_values( (array) $query->get( 'search_terms' ) );
		$units = $this->units( $terms );
		if ( ! $terms || ( ! Normalizer::has_arabic_script( implode( ' ', $terms ) ) && ! array_filter( array_column( $units, 'synonyms' ) ) ) ) {
			return $search;
		}

		/**
		 * Whether to rewrite this particular search. Default true.
		 *
		 * @param bool      $rewrite Rewrite.
		 * @param \WP_Query $query   Query.
		 */
		if ( ! apply_filters( 'seofa_search_query', true, $query ) ) {
			return $search;
		}

		$n           = $query->get( 'exact' ) ? '' : '%';
		$columns     = $this->columns( $query );
		$by_filename = false !== strpos( $search, 'sq1.meta_value' );
		$orderby     = array();
		$parts       = array();

		foreach ( $units as $unit ) {
			$where = array();
			$title = array();
			foreach ( $unit['terms'] as $term ) {
				$exclude = self::is_excluded( $term );
				$term    = $exclude ? substr( $term, strlen( self::exclusion_prefix() ) ) : $term;
				$persian = Normalizer::has_arabic_script( $term );
				$needle  = $persian ? Normalizer::search_stem( Normalizer::search_key( $term ) ) : $term;
				if ( '' === $needle ) {
					continue;
				}
				$where[] = $this->match_columns( $columns, $needle, $persian, $n, $exclude, $by_filename ? $term : '' );
				if ( $n && ! $exclude ) {
					$title[] = $this->like( 'post_title', $needle, $persian, $n );
				}
			}
			if ( ! $where ) {
				continue;
			}
			$where = implode( ' AND ', $where );
			$title = implode( ' AND ', $title );
			foreach ( $unit['synonyms'] as $key => $word ) {
				// A Latin word is looked for as it is: without the spaces, "hp" is in "with photo".
				$persian = Normalizer::has_arabic_script( $word );
				$needle  = $persian ? (string) $key : $word;
				$where  .= ' OR ' . $this->match_columns( $columns, $needle, $persian, $n );
				$title  .= $title ? ' OR ' . $this->like( 'post_title', $needle, $persian, $n ) : '';
			}
			$parts[] = $unit['synonyms'] ? '(' . $where . ')' : $where;
			if ( $title ) {
				$orderby[] = $unit['synonyms'] ? '(' . $title . ')' : $title;
			}
		}

		if ( ! $parts ) {
			return $search;
		}

		// WP_Query reads this later to order results by relevance (title matches first).
		$query->query_vars['search_orderby_title'] = $orderby;

		$sql = ' AND (' . implode( ' AND ', $parts ) . ') ';
		if ( ! is_user_logged_in() ) {
			$sql .= " AND ({$wpdb->posts}.post_password = '') ";
		}
		return $sql;
	}

	/**
	 * Splits the search terms into units: one term, or the terms of a phrase that has synonyms.
	 *
	 * @param string[] $terms Search terms.
	 * @return array[] Each with terms (string[]) and synonyms (search key => word).
	 */
	private function units( $terms ) {
		$terms  = array_map( 'sanitize_text_field', array_map( 'strval', $terms ) );
		$groups = Settings::synonym_keys();
		$units  = array();
		$count  = count( $terms );
		for ( $i = 0; $i < $count; $i++ ) {
			$synonyms = array();
			$length   = 1;
			for ( $size = $groups ? min( 5, $count - $i ) : 0; $size > 0; $size-- ) {
				$part = array_slice( $terms, $i, $size );
				if ( array_filter( $part, array( __CLASS__, 'is_excluded' ) ) ) {
					continue;
				}
				$key = self::key( implode( '', $part ) );
				foreach ( $groups as $group ) {
					if ( isset( $group[ $key ] ) ) {
						$synonyms += $group;
					}
				}
				if ( $synonyms ) {
					unset( $synonyms[ $key ] );
					$length = $size;
					break;
				}
			}
			$units[] = array(
				'terms'    => array_slice( $terms, $i, $length ),
				'synonyms' => $synonyms,
			);
			$i      += $length - 1;
		}
		return $units;
	}

	/**
	 * Form in which two phrases are compared: search key, without the plural, in small letters.
	 *
	 * @param string $phrase Phrase.
	 * @return string
	 */
	public static function key( $phrase ) {
		return Normalizer::search_stem( Normalizer::search_key( mb_strtolower( $phrase, 'UTF-8' ) ) );
	}

	/**
	 * Whether the visitor excludes a term («-گیمینگ»).
	 *
	 * @param string $term Term.
	 * @return bool
	 */
	private static function is_excluded( $term ) {
		$prefix = self::exclusion_prefix();
		return '' !== $prefix && 0 === strpos( $term, $prefix );
	}

	/**
	 * Sign before a term that must not be in the results.
	 *
	 * @return string
	 */
	private static function exclusion_prefix() {
		return (string) apply_filters( 'wp_query_search_exclusion_prefix', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
	}

	/**
	 * SQL that compares one column with a word.
	 *
	 * @param string $column     One of self::COLUMNS.
	 * @param string $needle     Word, as a search key when normalized.
	 * @param bool   $normalized Compare with the normalized column.
	 * @param string $n          % or nothing (exact search).
	 * @param string $op         LIKE or NOT LIKE.
	 * @return string
	 */
	private function like( $column, $needle, $normalized, $n, $op = 'LIKE' ) {
		global $wpdb;
		$column = "{$wpdb->posts}.{$column}";
		return ( $normalized ? $this->sql_normalized( $column ) : $column ) . ' ' . $op . ' ' . $wpdb->prepare( '%s', $n . $wpdb->esc_like( $needle ) . $n );
	}

	/**
	 * SQL that looks for a word in all columns.
	 *
	 * @param string[] $columns    Columns.
	 * @param string   $needle     Word, as a search key when normalized.
	 * @param bool     $normalized Compare with the normalized columns.
	 * @param string   $n          % or nothing (exact search).
	 * @param bool     $exclude    The word must not be there.
	 * @param string   $filename   Also look for this in the file name of attachments.
	 * @return string
	 */
	private function match_columns( $columns, $needle, $normalized, $n, $exclude = false, $filename = '' ) {
		global $wpdb;
		$op    = $exclude ? 'NOT LIKE' : 'LIKE';
		$parts = array();
		foreach ( $columns as $column ) {
			$parts[] = '(' . $this->like( $column, $needle, $normalized, $n, $op ) . ')';
		}
		if ( '' !== $filename ) {
			$parts[] = '(sq1.meta_value ' . $op . ' ' . $wpdb->prepare( '%s', $n . $wpdb->esc_like( $filename ) . $n ) . ')';
		}
		return '(' . implode( $exclude ? ' AND ' : ' OR ', $parts ) . ')';
	}

	/**
	 * SQL expression that normalizes a column the way Normalizer::search_key() normalizes the
	 * term: nested REPLACE() calls, which MySQL, MariaDB and SQLite all support. The column is one
	 * of self::COLUMNS (see columns()) and the replaced characters are fixed letters from
	 * Normalizer::search_map(), so no user input reaches this expression; the search term itself
	 * is always passed through $wpdb->prepare().
	 *
	 * @param string $column Column, with table prefix.
	 * @return string
	 */
	public function sql_normalized( $column ) {
		$expr = $column;
		foreach ( Normalizer::search_map() as $from => $to ) {
			$expr = "REPLACE({$expr}, '{$from}', '{$to}')";
		}
		return $expr;
	}

	/**
	 * The columns WordPress searches for this query (WordPress 6.2+ lets plugins narrow them).
	 *
	 * @param \WP_Query $query Query.
	 * @return string[]
	 */
	private function columns( $query ) {
		$columns = $query->get( 'search_columns' );
		$columns = $columns ? (array) $columns : self::COLUMNS;
		$columns = (array) apply_filters( 'post_search_columns', $columns, (string) $query->get( 's' ), $query ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$columns = array_values( array_intersect( $columns, self::COLUMNS ) );
		return $columns ? $columns : self::COLUMNS;
	}
}
