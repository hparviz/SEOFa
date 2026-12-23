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
	}

	/**
	 * Rebuilds the search SQL like WP_Query::parse_search(), with normalized comparisons for
	 * Persian terms. Searches without Persian/Arabic letters are left untouched.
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
		$terms = (array) $query->get( 'search_terms' );
		if ( ! $terms || ! Normalizer::has_arabic_script( implode( ' ', $terms ) ) ) {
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

		$n            = $query->get( 'exact' ) ? '' : '%';
		$columns      = $this->columns( $query );
		$by_filename  = false !== strpos( $search, 'sq1.meta_value' );
		$exclusion    = apply_filters( 'wp_query_search_exclusion_prefix', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$orderby      = array();
		$parts        = array();
		$normalized_t = $this->sql_normalized( "{$wpdb->posts}.post_title" );

		foreach ( $terms as $term ) {
			$term    = sanitize_text_field( (string) $term );
			$exclude = $exclusion && 0 === strpos( $term, $exclusion );
			if ( $exclude ) {
				$term = substr( $term, strlen( $exclusion ) );
			}
			$like_op  = $exclude ? 'NOT LIKE' : 'LIKE';
			$andor_op = $exclude ? 'AND' : 'OR';
			$persian  = Normalizer::has_arabic_script( $term );
			$needle   = $persian ? Normalizer::search_stem( Normalizer::search_key( $term ) ) : $term;
			if ( '' === $needle ) {
				continue;
			}
			$like = $n . $wpdb->esc_like( $needle ) . $n;

			if ( $n && ! $exclude ) {
				$title_expr = $persian ? $normalized_t : "{$wpdb->posts}.post_title";
				$orderby[]  = $title_expr . ' LIKE ' . $wpdb->prepare( '%s', '%' . $wpdb->esc_like( $needle ) . '%' );
			}

			$column_parts = array();
			foreach ( $columns as $column ) {
				$expr           = $persian ? $this->sql_normalized( "{$wpdb->posts}.{$column}" ) : "{$wpdb->posts}.{$column}";
				$column_parts[] = '(' . $expr . ' ' . $like_op . ' ' . $wpdb->prepare( '%s', $like ) . ')';
			}
			if ( $by_filename ) {
				$column_parts[] = '(sq1.meta_value ' . $like_op . ' ' . $wpdb->prepare( '%s', $n . $wpdb->esc_like( $term ) . $n ) . ')';
			}
			$parts[] = '(' . implode( " {$andor_op} ", $column_parts ) . ')';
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
