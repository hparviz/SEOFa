<?php
/**
 * Tags that differ only in spelling, such as «دستبند نقره», «دست بند نقره» and «دستبند‌نقره»: finds them,
 * merges the ones the user chooses, sends the old addresses to the tag that is kept, and undoes a merge.
 *
 * Only tags: categories have parents and children, and WooCommerce attributes belong to variations.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Finds and merges duplicate tags.
 */
final class Duplicates {

	/** Merged tags: [ taxonomy ][ old slug ] => [ old term ID, ID of the term that was kept ]. */
	const OPTION = 'seofa_merged_terms';

	/** Kind of the backup; see Backups. */
	const KIND = 'merge';

	/** Seconds after which a large tag is left for the next request. Every step can be continued. */
	const TIME = 8;

	/** Hooks. */
	public function register() {
		// Before redirect_canonical(), which guesses.
		add_action( 'template_redirect', array( $this, 'redirect' ), 5 );
	}

	/* ------------------------------------------------------------------ Find */

	/**
	 * Taxonomies that are searched: the tags among those chosen in the settings.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		return array_values(
			array_filter(
				Term_Content::taxonomies(),
				static function ( $name ) {
					return ! is_taxonomy_hierarchical( $name ) && 0 !== strpos( $name, 'pa_' );
				}
			)
		);
	}

	/**
	 * Tags that differ only in spelling.
	 *
	 * @return array With checked (number of tags) and groups: [ type, terms ], the most used tag first.
	 */
	public static function find() {
		$checked = 0;
		$groups  = array();
		foreach ( self::taxonomies() as $taxonomy ) {
			$names = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'id=>name',
					'orderby'    => 'term_id',
					'lang'       => '', // Polylang: all languages.
				)
			);
			if ( ! is_array( $names ) ) {
				continue;
			}
			$checked += count( $names );
			$alike    = array();
			foreach ( $names as $id => $name ) {
				$alike[ Normalizer::spelling_key( self::text( $name ) ) ][] = (int) $id;
			}
			unset( $alike[''] );
			foreach ( $alike as $ids ) {
				if ( count( $ids ) < 2 ) {
					continue;
				}
				// The same word in two languages of the site is not a duplicate.
				$languages = array();
				foreach ( $ids as $id ) {
					$term = get_term( $id, $taxonomy );
					if ( $term instanceof \WP_Term ) {
						$languages[ self::language( $term ) ][] = $term;
					}
				}
				foreach ( $languages as $terms ) {
					if ( count( $terms ) > 1 ) {
						$groups[] = self::group( $terms );
					}
				}
			}
		}
		return array(
			'checked' => $checked,
			'groups'  => $groups,
		);
	}

	/**
	 * A group for the browser.
	 *
	 * @param \WP_Term[] $terms Terms.
	 * @return array
	 */
	private static function group( $terms ) {
		usort(
			$terms,
			static function ( $a, $b ) {
				return array( $b->count, '' !== $b->description, $a->term_id ) <=> array( $a->count, '' !== $a->description, $b->term_id );
			}
		);
		return array(
			'type'  => get_taxonomy( $terms[0]->taxonomy )->labels->name,
			'terms' => array_map(
				static function ( $term ) {
					$url = get_term_link( $term );
					return array(
						'id'    => $term->term_id,
						'name'  => Term_Content::title( $term ),
						'slug'  => rawurldecode( $term->slug ),
						'count' => $term->count,
						'text'  => '' !== trim( $term->description ),
						'url'   => is_wp_error( $url ) ? '' : $url,
						'edit'  => (string) get_edit_term_link( $term, $term->taxonomy ),
					);
				},
				$terms
			),
		);
	}

	/**
	 * Name as text.
	 *
	 * @param string $name Name as it is stored.
	 * @return string
	 */
	private static function text( $name ) {
		return wp_specialchars_decode( wp_strip_all_tags( $name ), ENT_QUOTES );
	}

	/**
	 * Language of a term on a site with Polylang or WPML.
	 *
	 * @param \WP_Term $term Term.
	 * @return string
	 */
	private static function language( $term ) {
		if ( function_exists( 'pll_get_term_language' ) ) {
			return (string) pll_get_term_language( $term->term_id );
		}
		$args = array(
			'element_id'   => $term->term_taxonomy_id,
			'element_type' => $term->taxonomy,
		);
		return (string) apply_filters( 'wpml_element_language_code', '', $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the filter of WPML.
	}

	/* ------------------------------------------------------------------ Merge */

	/**
	 * Merge a tag into another one: its posts and menu items go to the other, its address leads there, and
	 * it is deleted. A backup with everything that is needed to undo this is stored first.
	 *
	 * @param int    $keep_id Term that is kept.
	 * @param int    $lose_id Term that is merged into it.
	 * @param string $run     Run, for the backup.
	 * @return string done | later | gone | denied | differs | failed. After «later» the same call goes on.
	 */
	public static function merge( $keep_id, $lose_id, $run ) {
		$keep = get_term( $keep_id );
		$lose = get_term( $lose_id );
		if ( ! $keep instanceof \WP_Term || ! $lose instanceof \WP_Term ) {
			return 'gone';
		}
		$taxonomy = $lose->taxonomy;
		if (
			! in_array( $taxonomy, self::taxonomies(), true )
			|| ! current_user_can( 'edit_term', $keep->term_id )
			|| ! current_user_can( 'delete_term', $lose->term_id ) // Also false for the default term of a taxonomy.
			|| ! current_user_can( get_taxonomy( $taxonomy )->cap->assign_terms )
		) {
			return 'denied';
		}
		$key = Normalizer::spelling_key( self::text( $lose->name ) );
		if (
			$keep->term_id === $lose->term_id
			|| $keep->taxonomy !== $taxonomy
			|| '' === $key
			|| Normalizer::spelling_key( self::text( $keep->name ) ) !== $key
			|| self::language( $keep ) !== self::language( $lose )
		) {
			return 'differs';
		}

		$objects = self::objects( $lose );
		$menus   = array_map( 'intval', wp_get_associated_nav_menu_items( $lose->term_id, 'taxonomy', $taxonomy ) );
		if ( ! Backups::find( $run, $lose->term_id, self::KIND ) ) {
			$all  = get_option( Term_Content::YOAST );
			$old  = array(
				'taxonomy'    => $taxonomy,
				'name'        => (string) $lose->name,
				'slug'        => (string) $lose->slug,
				'description' => (string) $lose->description,
				'into'        => $keep->term_id,
				'into_name'   => (string) $keep->name,
				'objects'     => $objects,
				'both'        => array_values( array_intersect( $objects, self::objects( $keep ) ) ),
				'menus'       => $menus,
				'language'    => self::language( $lose ),
				'meta'        => (array) get_term_meta( $lose->term_id ),
				'yoast'       => (array) ( $all[ $taxonomy ][ $lose->term_id ] ?? array() ),
			);
			if ( ! Backups::add( $run, $lose->term_id, $old, array(), 1, self::KIND ) ) {
				return 'failed'; // No backup, no change.
			}
		}

		$late = self::each(
			$objects,
			static function ( $id ) use ( $keep, $lose, $taxonomy ) {
				if ( ! is_wp_error( wp_add_object_terms( $id, $keep->term_id, $taxonomy ) ) ) {
					wp_remove_object_terms( $id, $lose->term_id, $taxonomy );
				}
			}
		);
		if ( $late ) {
			return 'later';
		}
		if ( self::objects( $lose ) ) {
			return 'failed'; // Another plugin did not let a post go: the tag stays.
		}
		foreach ( $menus as $item ) {
			update_post_meta( $item, '_menu_item_object_id', (string) $keep->term_id );
		}
		// Only used when the address is not found, so it can be there before the tag is gone.
		self::remember( $taxonomy, $lose->slug, array( $lose->term_id, $keep->term_id ) );
		return true === wp_delete_term( $lose->term_id, $taxonomy ) ? 'done' : 'failed';
	}

	/**
	 * IDs of the posts of a term, in every status.
	 *
	 * @param \WP_Term $term Term.
	 * @return int[]
	 */
	private static function objects( $term ) {
		$ids = get_objects_in_term( $term->term_id, $term->taxonomy );
		return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
	}

	/**
	 * Do something for each post, until the time is up. The numbers of posts are counted once at the end.
	 *
	 * @param int[]    $ids  Post IDs.
	 * @param callable $work Gets a post ID.
	 * @return bool Whether some are left.
	 */
	private static function each( $ids, $work ) {
		$end  = microtime( true ) + self::TIME;
		$late = false;
		wp_defer_term_counting( true );
		foreach ( $ids as $id ) {
			if ( microtime( true ) > $end ) {
				$late = true;
				break;
			}
			$work( $id );
		}
		wp_defer_term_counting( false );
		return $late;
	}

	/* ------------------------------------------------------------------ Undo */

	/**
	 * Undo a merge: the tag comes back with its ID, address, texts, posts and menu items.
	 *
	 * @param array $row Row of Backups::row().
	 * @return string done | later | gone | denied | failed
	 */
	public static function restore( $row ) {
		$old      = $row['old'];
		$taxonomy = get_taxonomy( $old['taxonomy'] );
		if ( ! $taxonomy ) {
			return 'gone';
		}
		if ( ! current_user_can( $taxonomy->cap->edit_terms ) || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
			return 'denied';
		}
		$term = get_term( $row['post_id'], $taxonomy->name );
		if ( ! $term instanceof \WP_Term || Normalizer::spelling_key( self::text( $term->name ) ) !== Normalizer::spelling_key( self::text( $old['name'] ) ) ) {
			$term = self::create( $row['post_id'], $old );
			if ( ! $term ) {
				return 'failed';
			}
		}

		$late = self::each(
			$old['objects'],
			static function ( $id ) use ( $old, $term ) {
				if ( ! get_post( $id ) ) {
					return;
				}
				$has  = array_map( 'intval', (array) wp_get_object_terms( $id, $term->taxonomy, array( 'fields' => 'ids' ) ) );
				$both = in_array( $id, $old['both'], true );
				if ( ! in_array( $term->term_id, $has, true ) ) {
					wp_add_object_terms( $id, $term->term_id, $term->taxonomy );
				}
				if ( ! $both && in_array( $old['into'], $has, true ) ) {
					wp_remove_object_terms( $id, $old['into'], $term->taxonomy );
				}
			}
		);
		if ( $late ) {
			return 'later';
		}
		foreach ( $old['menus'] as $item ) {
			if ( (int) get_post_meta( $item, '_menu_item_object_id', true ) === $old['into'] ) {
				update_post_meta( $item, '_menu_item_object_id', (string) $term->term_id );
			}
		}
		self::remember( $term->taxonomy, $old['slug'], null );
		return 'done';
	}

	/**
	 * Create a deleted term again, with the same ID when it is free: older backups, menus and merges into
	 * this term refer to it.
	 *
	 * @param int   $id  Old term ID.
	 * @param array $old Data of the backup.
	 * @return \WP_Term|null
	 */
	private static function create( $id, $old ) {
		$taxonomy = $old['taxonomy'];
		$exact    = static function ( $data ) use ( $id, $old, $taxonomy ) {
			$data['name'] = $old['name'];
			if ( ! get_term_by( 'slug', $old['slug'], $taxonomy ) ) {
				$data['slug'] = $old['slug'];
			}
			if ( ! get_term( $id ) ) {
				$data['term_id'] = $id;
			}
			return $data;
		};
		add_filter( 'wp_insert_term_data', $exact, PHP_INT_MAX );
		$result = wp_insert_term(
			wp_slash( $old['name'] ),
			$taxonomy,
			array(
				'slug'        => $old['slug'],
				'description' => wp_slash( $old['description'] ),
			)
		);
		remove_filter( 'wp_insert_term_data', $exact, PHP_INT_MAX );
		if ( is_wp_error( $result ) ) {
			// The user has made this tag again.
			$term = 'term_exists' === $result->get_error_code() ? get_term( (int) $result->get_error_data(), $taxonomy ) : null;
			return $term instanceof \WP_Term && $term->slug === $old['slug'] ? $term : null;
		}
		$term = get_term( (int) $result['term_id'], $taxonomy );
		if ( ! $term instanceof \WP_Term ) {
			return null;
		}
		if ( $term->description !== $old['description'] ) {
			Term_Content::write( $term, array( 'description' => $old['description'] ) );
		}
		foreach ( $old['meta'] as $key => $values ) {
			delete_term_meta( $term->term_id, $key ); // What another plugin has just added to a new term.
			foreach ( $values as $value ) {
				add_term_meta( $term->term_id, $key, wp_slash( maybe_unserialize( $value ) ) );
			}
		}
		if ( '' !== $old['language'] && function_exists( 'pll_set_term_language' ) ) {
			pll_set_term_language( $term->term_id, $old['language'] );
		}
		if ( $old['yoast'] && defined( 'WPSEO_VERSION' ) ) {
			$all = get_option( Term_Content::YOAST );
			$all = is_array( $all ) ? $all : array();

			$all[ $taxonomy ][ $term->term_id ] = $old['yoast'];
			update_option( Term_Content::YOAST, $all );
		}
		return $term;
	}

	/* ------------------------------------------------------------------ Old addresses */

	/**
	 * Remember where an old address leads, or forget it.
	 *
	 * @param string     $taxonomy Taxonomy.
	 * @param string     $slug     Old slug.
	 * @param int[]|null $entry    Old term ID and ID of the kept term; null to forget.
	 */
	private static function remember( $taxonomy, $slug, $entry ) {
		$all = self::merged();
		if ( $entry ) {
			$all[ $taxonomy ][ $slug ] = $entry;
		} else {
			unset( $all[ $taxonomy ][ $slug ] );
		}
		update_option( self::OPTION, array_filter( $all ), false );
	}

	/**
	 * All merged tags.
	 *
	 * @return array See OPTION.
	 */
	private static function merged() {
		$all = get_option( self::OPTION );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * The tag that took the place of an old slug.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug from the address.
	 * @return \WP_Term|null
	 */
	public static function successor( $taxonomy, $slug ) {
		$merged = self::merged()[ $taxonomy ] ?? array();
		$entry  = null;
		// WordPress stores «نقره» as «%d9%86…»; the address may come in either form.
		foreach ( array( $slug, strtolower( rawurlencode( $slug ) ), sanitize_title( $slug ) ) as $form ) {
			$entry = $entry ?? $merged[ $form ] ?? null;
		}
		// The kept tag may have been merged into another one since.
		for ( $i = 0; $entry && $i < 20; $i++ ) {
			$term = get_term( $entry[1], $taxonomy );
			if ( $term instanceof \WP_Term ) {
				return $term;
			}
			$next = null;
			foreach ( $merged as $other ) {
				$next = $other[0] === $entry[1] ? $other : $next;
			}
			$entry = $next;
		}
		return null;
	}

	/** Lead the address of a merged tag to the one that was kept. */
	public function redirect() {
		if ( ! is_404() ) {
			return;
		}
		foreach ( array_keys( self::merged() ) as $name ) {
			$taxonomy = get_taxonomy( $name );
			$slug     = $taxonomy && $taxonomy->query_var ? get_query_var( $taxonomy->query_var ) : '';
			$term     = is_string( $slug ) && '' !== $slug ? self::successor( $name, $slug ) : null;
			$url      = $term ? get_term_link( $term ) : '';
			if ( is_string( $url ) && '' !== $url ) {
				wp_safe_redirect( $url, 301, 'SEOfa' );
				exit;
			}
		}
	}
}
