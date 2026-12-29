<?php
/**
 * Texts of categories, tags and product categories for the site check: the same as Site_Content, for terms.
 *
 * In requests a term is «t» and its ID («t12»), a post is its ID alone.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the texts of terms.
 */
final class Term_Content {

	/** Where Yoast SEO keeps the SEO fields of all terms: [ taxonomy ][ term ID ][ field ]. */
	const YOAST = 'wpseo_taxonomy_meta';

	/**
	 * Term ID of an ID from a request.
	 *
	 * @param int|string $id ID.
	 * @return int 0 when it is the ID of a post.
	 */
	public static function term_id( $id ) {
		return is_string( $id ) && preg_match( '/^t(\d+)$/', $id, $m ) ? (int) $m[1] : 0;
	}

	/**
	 * Taxonomies that are checked: chosen in the settings and present on the site.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		$all = Settings::all();
		return array_values( array_intersect( $all['taxonomies'], array_keys( Settings::available_taxonomies() ) ) );
	}

	/**
	 * IDs of all terms that are checked, as they are used in requests.
	 *
	 * @return string[]
	 */
	public static function ids() {
		$taxonomies = self::taxonomies();
		if ( ! $taxonomies ) {
			return array();
		}
		$ids = get_terms(
			array(
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'fields'     => 'ids',
				'orderby'    => 'term_id',
			)
		);
		if ( is_wp_error( $ids ) ) {
			return array();
		}
		return array_map(
			static function ( $id ) {
				return 't' . (int) $id;
			},
			array_values( array_unique( $ids ) )
		);
	}

	/**
	 * A term that the current user may correct.
	 *
	 * @param int $term_id Term ID.
	 * @return \WP_Term|null
	 */
	private static function term( $term_id ) {
		$term = get_term( $term_id );
		return $term instanceof \WP_Term && in_array( $term->taxonomy, self::taxonomies(), true ) && current_user_can( 'edit_term', $term->term_id ) ? $term : null;
	}

	/**
	 * One term for the browser, in the same form as Site_Content::item().
	 *
	 * @param int $term_id Term ID.
	 * @return array|null Null when the current user may not edit it.
	 */
	public static function item( $term_id ) {
		$term = self::term( $term_id );
		if ( ! $term ) {
			return null;
		}
		$taxonomy = get_taxonomy( $term->taxonomy );
		return array(
			'id'     => 't' . $term->term_id,
			'title'  => self::title( $term ),
			'type'   => $taxonomy->labels->singular_name,
			'status' => 'publish',
			'edit'   => (string) get_edit_term_link( $term, $term->taxonomy ),
			'empty'  => '' === trim( wp_strip_all_tags( $term->description ) ),
			// A tag rarely needs its own keyphrase, and an empty category has no page worth finding.
			'seo'    => $taxonomy->hierarchical && ( $term->count || get_term_children( $term->term_id, $term->taxonomy ) ) ? self::seo( $term ) : null,
			'fields' => Site_Content::fields( self::stores( $term ) ),
		);
	}

	/**
	 * Name of a term, as text.
	 *
	 * @param \WP_Term $term Term.
	 * @return string
	 */
	public static function title( $term ) {
		return wp_specialchars_decode( wp_strip_all_tags( $term->name ), ENT_QUOTES );
	}

	/**
	 * The fields of Yoast SEO for a term.
	 *
	 * @param \WP_Term $term Term.
	 * @return array
	 */
	private static function yoast( $term ) {
		$all = defined( 'WPSEO_VERSION' ) ? get_option( self::YOAST ) : array();
		return isset( $all[ $term->taxonomy ][ $term->term_id ] ) ? (array) $all[ $term->taxonomy ][ $term->term_id ] : array();
	}

	/**
	 * Focus keyphrase and meta description of a term.
	 *
	 * @param \WP_Term $term Term.
	 * @return array|null Null without an SEO plugin, or when the term is kept out of Google (noindex).
	 */
	private static function seo( $term ) {
		$keyphrase   = '';
		$description = '';
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$robots = get_term_meta( $term->term_id, 'rank_math_robots', true );
			if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
				return null;
			}
			$keyphrase   = (string) get_term_meta( $term->term_id, 'rank_math_focus_keyword', true );
			$description = (string) get_term_meta( $term->term_id, 'rank_math_description', true );
		} elseif ( ! defined( 'WPSEO_VERSION' ) ) {
			return null;
		}
		$yoast = self::yoast( $term );
		if ( 'noindex' === ( $yoast['wpseo_noindex'] ?? '' ) ) {
			return null;
		}
		$keyphrase = explode( ',', '' !== $keyphrase ? $keyphrase : (string) ( $yoast['wpseo_focuskw'] ?? '' ) );
		return array(
			'keyphrase'   => trim( $keyphrase[0] ),
			'description' => '' !== trim( $description . ( $yoast['wpseo_desc'] ?? '' ) ),
		);
	}

	/**
	 * All focus keyphrases of a term.
	 *
	 * @param \WP_Term $term Term.
	 * @return string[]|null Null when the term is kept out of Google (noindex).
	 */
	public static function phrases( $term ) {
		$phrases = array();
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$robots = get_term_meta( $term->term_id, 'rank_math_robots', true );
			if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
				return null;
			}
			$phrases = Site_Content::phrases( get_term_meta( $term->term_id, 'rank_math_focus_keyword', true ) );
		}
		$yoast = self::yoast( $term );
		if ( 'noindex' === ( $yoast['wpseo_noindex'] ?? '' ) ) {
			return null;
		}
		return array_merge( $phrases, Site_Content::phrases( $yoast['wpseo_focuskw'] ?? '' ) );
	}

	/**
	 * What is stored for a term, exactly as it is in the database: the unit of a backup.
	 *
	 * @param \WP_Term $term Term.
	 * @return array Store key => text. A key is name, description, «meta:» and a meta key, or «yoast:» and a field.
	 */
	public static function stores( $term ) {
		$out = array(
			'name'        => (string) $term->name,
			'description' => (string) $term->description,
		);
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			foreach ( array( 'rank_math_title', 'rank_math_description' ) as $key ) {
				$value = get_term_meta( $term->term_id, $key, true );
				if ( is_string( $value ) && '' !== $value ) {
					$out[ 'meta:' . $key ] = $value;
				}
			}
		}
		$yoast = self::yoast( $term );
		foreach ( array( 'wpseo_title', 'wpseo_desc' ) as $key ) {
			if ( isset( $yoast[ $key ] ) && is_string( $yoast[ $key ] ) && '' !== $yoast[ $key ] ) {
				$out[ 'yoast:' . $key ] = $yoast[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Apply the edits of the browser to one term.
	 *
	 * @param int    $term_id Term ID.
	 * @param array  $fields  See Site_Content::fix().
	 * @param string $run     Name of the run, for the backup.
	 * @param int    $count   Number of corrections, for the list of backups.
	 * @return string done | same | denied | changed | unsafe | twin | failed
	 */
	public static function fix( $term_id, $fields, $run, $count ) {
		$term = self::term( $term_id );
		if ( ! $term ) {
			return 'denied';
		}
		$old = self::stores( $term );
		$now = Site_Content::edited( $old, $fields );
		if ( ! is_array( $now ) ) {
			return $now;
		}
		$write = array_diff_assoc( $now, $old );
		if ( ! $write ) {
			return 'same';
		}
		if ( isset( $write['name'] ) && self::has_twin( $term, $write['name'] ) ) {
			unset( $write['name'] ); // The other texts can still be corrected; the name stays in the list.
			if ( ! $write ) {
				return 'twin';
			}
		}
		$old    = array_intersect_key( $old, $write );
		$backup = Backups::add( $run, $term->term_id, $old, $write, $count, 'term' );
		if ( ! $backup ) {
			return 'failed'; // No backup, no change.
		}
		$ok  = self::write( $term, $write );
		$now = get_term( $term->term_id );
		if ( $now instanceof \WP_Term ) {
			Backups::set_result( $backup, $old, array_intersect_key( self::stores( $now ), $write ) );
		}
		return $ok ? 'done' : 'failed';
	}

	/**
	 * Whether another term next to this one already has a name. «کتاب ها» and «کتاب‌ها» can both exist;
	 * two tags with the same name could not be told apart, so the user has to merge them.
	 *
	 * @param \WP_Term $term Term.
	 * @param string   $name New name.
	 * @return bool
	 */
	private static function has_twin( $term, $name ) {
		$others = get_terms(
			array(
				'taxonomy'   => $term->taxonomy,
				'hide_empty' => false,
				'parent'     => $term->parent,
				'name'       => $name,
			)
		);
		foreach ( is_array( $others ) ? $others : array() as $other ) {
			// The database may see «کتاب ها» and «کتاب‌ها» as equal; here only the same letters count.
			if ( $other->term_id !== $term->term_id && $other->name === $name ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Write texts exactly as given, and tell WordPress and other plugins that the term changed.
	 *
	 * @param \WP_Term $term  Term.
	 * @param array    $write Store key => text.
	 * @return bool
	 */
	public static function write( $term, $write ) {
		$columns = array();
		$yoast   = array();
		foreach ( $write as $key => $text ) {
			if ( 0 === strpos( $key, 'meta:' ) ) {
				update_term_meta( $term->term_id, substr( $key, 5 ), wp_slash( $text ) );
			} elseif ( 0 === strpos( $key, 'yoast:' ) ) {
				$yoast[ substr( $key, 6 ) ] = $text;
			} else {
				$columns[ $key ] = $text;
			}
		}
		if ( $yoast && defined( 'WPSEO_VERSION' ) ) {
			$all = get_option( self::YOAST );
			if ( is_array( $all ) ) {
				$all[ $term->taxonomy ][ $term->term_id ] = array_merge( self::yoast( $term ), $yoast );
				update_option( self::YOAST, $all );
			}
		}

		/*
		 * As in Site_Content::write(): the text comes from the database and is known to be safe, so it goes
		 * in after the filters on saving, which could change other parts of it.
		 */
		$filters = array();
		foreach ( $columns as $column => $text ) {
			$exact = static function () use ( $text ) {
				return wp_slash( $text );
			};
			foreach ( array( 'pre_term_' . $column, 'pre_' . $term->taxonomy . '_' . $column ) as $hook ) {
				add_filter( $hook, $exact, PHP_INT_MAX );
				$filters[] = array( $hook, $exact );
			}
		}
		$remove = static function ( $data = null ) use ( &$filters ) {
			foreach ( $filters as $filter ) {
				remove_filter( $filter[0], $filter[1], PHP_INT_MAX );
			}
			$filters = array();
			return $data;
		};
		// WordPress has read the texts by now; a plugin that saves another term from here on gets its own.
		add_filter( 'wp_update_term_data', $remove, 0 );
		$result = wp_update_term( $term->term_id, $term->taxonomy, wp_slash( $columns ) );
		remove_filter( 'wp_update_term_data', $remove, 0 );
		$remove();
		return ! is_wp_error( $result );
	}
}
