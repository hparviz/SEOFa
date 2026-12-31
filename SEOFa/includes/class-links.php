<?php
/**
 * Internal links: the pages that a text can link to, and adding the links the user chose.
 *
 * The browser finds the places (seofa-links.js) and sends only their positions and the ID of the page to
 * link to. The address comes from WordPress, never from the browser, and the old text is stored first.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Targets, texts and new links; and the suggestions in the editors.
 */
final class Links {

	/** Posts in one page of targets. */
	const PER_PAGE = 200;

	/** Most categories. */
	const MAX_TERMS = 2000;

	/** Hooks. */
	public function register() {
		if ( ! Settings::is_on( 'links' ) ) {
			return;
		}
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_classic_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_classic' ) );
	}

	/* ------------------------------------------------------------------ Editors */

	/** The panel of the block editor. */
	public function enqueue_block_editor() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'post' === $screen->base && self::is_source( get_post() ) ) {
			$this->enqueue( array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-block-editor', 'wp-rich-text' ) );
		}
	}

	/** The box of the classic editor. */
	public function enqueue_classic() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'post' === $screen->base && Writing::is_classic( get_post() ) && self::is_source( get_post() ) ) {
			$this->enqueue( array() );
		}
	}

	/**
	 * The box of the classic editor. The script fills it.
	 *
	 * @param string   $post_type Post type.
	 * @param \WP_Post $post      Post.
	 */
	public function add_classic_box( $post_type, $post = null ) {
		if ( Writing::is_classic( $post ) && self::is_source( $post ) ) {
			add_meta_box(
				'seofa-links',
				__( 'Internal links (SEOfa)', 'seofa' ),
				static function () {
					echo '<div id="seofa-links-box"></div>';
				},
				null,
				'side',
				'low'
			);
		}
	}

	/**
	 * Script of the editors.
	 *
	 * @param string[] $dependencies More dependencies.
	 */
	private function enqueue( $dependencies ) {
		self::enqueue_engine();
		wp_enqueue_script( 'seofa-links-editor', SEOFA_URL . 'assets/js/seofa-links-editor.js', array_merge( array( 'seofa-links', 'wp-i18n' ), $dependencies ), Editor_Analysis::asset_version( 'assets/js/seofa-links-editor.js' ), true );
		wp_set_script_translations( 'seofa-links-editor', 'seofa', SEOFA_DIR . 'languages' );
		wp_add_inline_script(
			'seofa-links-editor',
			'window.seofaLinksConfig = ' . wp_json_encode(
				array(
					'rest'  => rest_url( Rest::SPACE . '/' ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'home'  => home_url( '/' ),
					'post'  => get_the_ID(),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	/** The part that finds places for links, shared by the editors and the page of SEOfa. */
	public static function enqueue_engine() {
		wp_enqueue_script( 'seofa-matcher', SEOFA_URL . 'assets/js/seofa-matcher.js', array(), Editor_Analysis::asset_version( 'assets/js/seofa-matcher.js' ), true );
		wp_enqueue_script( 'seofa-links', SEOFA_URL . 'assets/js/seofa-links.js', array( 'seofa-matcher' ), Editor_Analysis::asset_version( 'assets/js/seofa-links.js' ), true );
	}

	/* ------------------------------------------------------------------ Targets */

	/**
	 * Whether links are suggested in the text of a post.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	private static function is_source( $post ) {
		return $post instanceof \WP_Post && in_array( $post->post_type, Site_Content::types(), true );
	}

	/**
	 * Pages that nobody needs a link to from a text: home, cart, checkout, account, privacy policy.
	 *
	 * @return int[]
	 */
	private static function system_pages() {
		$ids = array( get_option( 'page_on_front' ), get_option( 'page_for_posts' ), get_option( 'wp_page_for_privacy_policy' ) );
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $page ) {
				$ids[] = wc_get_page_id( $page );
			}
		}
		return array_filter( array_map( 'intval', $ids ) );
	}

	/**
	 * Whether posts of a type are parts of other pages, such as the HTML blocks of a theme: their text can hold
	 * links, but nobody should be sent to them. Posts, pages and products always are pages: some sites only
	 * keep them out of the search.
	 *
	 * @param \WP_Post_Type|null $type Post type.
	 * @return bool
	 */
	private static function is_template( $type ) {
		return ! $type || ( ( $type->exclude_from_search || ! $type->publicly_queryable ) && ! in_array( $type->name, Settings::defaults()['types'], true ) );
	}

	/**
	 * Whether a page is only a tool of a plugin: «[login-form]», «[payment]». Its title («ورود») is in many
	 * texts that are about something else. A page with a keyphrase is meant to be found, and does not count.
	 *
	 * @param string $content Content of the page. Empty for some page builders: then nothing is known.
	 * @return bool
	 */
	public static function is_tool( $content ) {
		if ( ! preg_match_all( '/\[([a-z][\w-]*)/i', $content, $names ) ) {
			return false;
		}
		$text   = preg_replace( '/<!--.*?-->|<[^>]*>|\[[^\]]*\]|&nbsp;|\s+/s', ' ', $content );
		$length = mb_strlen( trim( preg_replace( '/\s+/', ' ', (string) $text ) ) );
		$form   = '/(?:^|[_-])(?:log-?in|register|registration|reset|password|account|dashboard|profile|cart|checkout|pay|payment)(?:$|[_-])/i';
		return $length < 60 || ( $length < 400 && preg_grep( $form, $names[1] ) );
	}

	/**
	 * Published pages and categories, a part at a time. All pages are in the list, also those that get no
	 * new links («skip»), for the browser needs their addresses.
	 *
	 * @param int $page Part, from 1.
	 * @return array items, more; and in the first part linked: the addresses in the menus.
	 */
	public static function targets( $page ) {
		$types  = Site_Content::types();
		$posts  = $types ? get_posts(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => self::PER_PAGE,
				'paged'                  => $page,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'update_post_meta_cache' => false, // The pages of Elementor are large; only the SEO fields are read.
			)
		) : array();
		$seo    = Site_Content::seo_of( wp_list_pluck( $posts, 'ID' ) );
		$system = self::system_pages();
		$out    = array(
			'items' => array(),
			'more'  => count( $posts ) === self::PER_PAGE,
		);
		foreach ( $posts as $post ) {
			$type           = get_post_type_object( $post->post_type );
			$out['items'][] = array(
				'id'      => $post->ID,
				'title'   => Site_Content::title( $post ),
				'type'    => $type ? $type->labels->singular_name : $post->post_type,
				'edit'    => current_user_can( 'edit_post', $post->ID ) ? (string) get_edit_post_link( $post->ID, 'raw' ) : '',
				'url'     => (string) get_permalink( $post ),
				'phrases' => $seo[ $post->ID ]['phrases'],
				'product' => 'product' === $post->post_type,
				'skip'    => $seo[ $post->ID ]['noindex'] || in_array( $post->ID, $system, true ) || self::is_template( $type ) || ( ! $seo[ $post->ID ]['phrases'] && self::is_tool( $post->post_content ) ),
			);
		}
		if ( 1 === $page ) {
			$out['items']  = array_merge( self::terms(), $out['items'] );
			$out['linked'] = self::menus();
		}
		return $out;
	}

	/**
	 * Categories that have posts, as targets.
	 *
	 * @return array
	 */
	private static function terms() {
		$out      = array();
		$defaults = array( (int) get_option( 'default_category' ), (int) get_option( 'default_product_cat' ) );
		$all      = array_filter(
			Term_Content::taxonomies(),
			static function ( $name ) {
				// Tags are often one general word, and their pages have little to offer.
				return is_taxonomy_hierarchical( $name ) && is_taxonomy_viewable( $name );
			}
		);
		$terms    = $all ? get_terms(
			array(
				'taxonomy'   => array_values( $all ),
				'hide_empty' => true,
				'exclude'    => $defaults,
				'number'     => self::MAX_TERMS,
			)
		) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$url = get_term_link( $term );
			$seo = Term_Content::phrases( $term );
			if ( ! is_wp_error( $url ) ) {
				$out[] = array(
					'id'      => 't' . $term->term_id,
					'title'   => Term_Content::title( $term ),
					'type'    => get_taxonomy( $term->taxonomy )->labels->singular_name,
					'edit'    => (string) get_edit_term_link( $term, $term->taxonomy ),
					'url'     => $url,
					'phrases' => (array) $seo,
					'skip'    => null === $seo,
				);
			}
		}
		return $out;
	}

	/**
	 * Addresses in the menus of the site: these pages can be found without a link in a text.
	 *
	 * @return string[]
	 */
	private static function menus() {
		$urls = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$urls = array_merge( $urls, wp_list_pluck( (array) wp_get_nav_menu_items( $menu ), 'url' ) );
		}
		// The menus of block themes.
		foreach ( get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
			)
		) as $menu ) {
			foreach ( self::flatten( parse_blocks( $menu->post_content ) ) as $block ) {
				$urls[] = $block['attrs']['url'] ?? '';
			}
		}
		return array_values( array_unique( array_filter( $urls, 'is_string' ) ) );
	}

	/**
	 * Blocks with the blocks inside them, in one list.
	 *
	 * @param array $blocks Blocks.
	 * @return array
	 */
	private static function flatten( $blocks ) {
		$out = array();
		foreach ( $blocks as $block ) {
			$out[] = $block;
			$out   = array_merge( $out, self::flatten( $block['innerBlocks'] ) );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Texts and new links */

	/**
	 * A published post whose text the current user may add links to.
	 *
	 * @param int $id Post ID.
	 * @return \WP_Post|null
	 */
	private static function source( $id ) {
		$post = get_post( $id );
		return self::is_source( $post ) && 'publish' === $post->post_status && current_user_can( 'edit_post', $post->ID ) ? $post : null;
	}

	/**
	 * The texts of a post that can hold a link: its content, or the text editors of an Elementor page.
	 *
	 * @param \WP_Post $post Post.
	 * @return array Key => text.
	 */
	private static function texts( $post ) {
		$out = array();
		foreach ( Site_Content::texts( $post, array( 'wysiwyg' ) ) as $key => $text ) {
			if ( 0 === strpos( $key, 'el:' ) || ( 'post_content' === $key && ! Site_Content::is_elementor( $post->ID ) ) ) {
				$out[ $key ] = $text;
			}
		}
		return $out;
	}

	/**
	 * One post for the browser.
	 *
	 * @param int $id Post ID.
	 * @return array|null id, fields: the texts that can hold a link, hrefs: other addresses it links to.
	 */
	public static function item( $id ) {
		$post = self::source( $id );
		if ( ! $post ) {
			return null;
		}
		$hrefs = array();
		// The short description of a product, and the plain copy that Elementor keeps of a page.
		preg_match_all( '/\shref\s*=\s*["\']([^"\']+)/i', $post->post_excerpt . ' ' . $post->post_content, $found );
		foreach ( $found[1] as $url ) {
			$hrefs[] = wp_specialchars_decode( $url );
		}
		if ( Site_Content::is_elementor( $post->ID ) ) {
			$data = json_decode( (string) get_post_meta( $post->ID, Site_Content::ELEMENTOR, true ), true );
			if ( is_array( $data ) ) {
				// Buttons, images and icons keep their address as «url».
				array_walk_recursive(
					$data,
					static function ( $value, $key ) use ( &$hrefs ) {
						if ( 'url' === $key && is_string( $value ) && '' !== $value ) {
							$hrefs[] = $value;
						}
					}
				);
			}
		}
		return array(
			'id'     => $post->ID,
			'fields' => Site_Content::fields( self::texts( $post ) ),
			'hrefs'  => array_values( array_unique( preg_grep( '//u', $hrefs ) ) ),
		);
	}

	/**
	 * Address of a target.
	 *
	 * @param int|string $id Post ID, or «t» and a term ID.
	 * @return string Empty when it is not a published page.
	 */
	private static function url( $id ) {
		$term_id = Term_Content::term_id( $id );
		if ( $term_id ) {
			$term = get_term( $term_id );
			$url  = $term instanceof \WP_Term && in_array( $term->taxonomy, Term_Content::taxonomies(), true ) ? get_term_link( $term ) : '';
			return is_string( $url ) ? $url : '';
		}
		$post = get_post( (int) $id );
		return self::is_source( $post ) && 'publish' === $post->post_status ? (string) get_permalink( $post ) : '';
	}

	/**
	 * Add links to a post.
	 *
	 * @param int    $id     Post ID.
	 * @param array  $fields List of [ key, md5, links: [ [ start, end, target ], … ] ], positions in bytes, in order.
	 * @param string $run    Name of the run, for the backup.
	 * @return string done | same | denied | locked | changed | unsafe | failed
	 */
	public static function add( $id, $fields, $run ) {
		$post = self::source( $id );
		if ( ! $post ) {
			return 'denied';
		}
		if ( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $post->ID ) ) {
			return 'locked';
		}
		$texts = self::texts( $post );
		$now   = array();
		$count = 0;
		foreach ( $fields as $field ) {
			$key = $field['key'];
			if ( ! isset( $texts[ $key ] ) || md5( $texts[ $key ] ) !== $field['md5'] ) {
				return 'changed';
			}
			$edits = array();
			foreach ( $field['links'] as $link ) {
				$url = (int) $link['target'] === $post->ID ? '' : esc_url( self::url( $link['target'] ) );
				if ( '' === $url || ! self::is_place( $texts[ $key ], $link['start'], $link['end'] ) ) {
					return 'unsafe';
				}
				$edits[] = array( $link['start'], $link['start'], '<a href="' . $url . '">' );
				$edits[] = array( $link['end'], $link['end'], '</a>' );
				++$count;
			}
			$now[ $key ] = Site_Content::apply_edits( $texts[ $key ], $edits );
			if ( null === $now[ $key ] ) {
				return 'unsafe';
			}
		}
		return Site_Content::store( $post, $now, $run, $count );
	}

	/**
	 * Whether a part of a text is plain text that a link can go around.
	 *
	 * @param string $text  Text.
	 * @param int    $start First byte.
	 * @param int    $end   Byte after the last one.
	 * @return bool
	 */
	public static function is_place( $text, $start, $end ) {
		if ( $start < 0 || $end <= $start || $end > strlen( $text ) ) {
			return false;
		}
		$inside = substr( $text, $start, $end - $start );
		$before = substr( $text, 0, $start );
		if ( '' === trim( $inside ) || strlen( $inside ) > 1000 || preg_match( '/[<>\[\]]/', $inside ) || ! preg_match( '//u', $inside ) || ! preg_match( '//u', $before ) ) {
			return false;
		}
		$last = static function ( $pattern ) use ( $before ) {
			return preg_match_all( $pattern, $before, $m, PREG_OFFSET_CAPTURE ) ? end( $m[0] )[1] : -1;
		};
		// Not in a comment, a tag, a shortcode or another link.
		return $last( '/<!--/' ) <= $last( '/-->/' )
			&& $last( '/<[a-z\/!]/i' ) <= $last( '/>/' )
			&& $last( '/\[\/?[a-z_]/i' ) <= $last( '/\]/' )
			&& $last( '/<a[\s>]/i' ) <= $last( '/<\/a\s*>/i' );
	}
}
