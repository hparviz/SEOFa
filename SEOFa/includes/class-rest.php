<?php
/**
 * Requests of the site check and the backups: POST /wp-json/seofa/v1/….
 *
 * WordPress checks the nonce, the permission and every value against the schema below before a method runs.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes for administrators.
 */
class Rest {

	const SPACE = 'seofa/v1';

	/** Most posts in one request. */
	const BATCH = 10;

	/** Images without an alternative text that are shown at once. */
	const IMAGES = 30;

	/** Seconds after which a request leaves the rest of its posts for the next one. */
	const TIME = 12;

	/** Hooks. */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/** The routes and the values they accept. */
	public function routes() {
		$id    = array(
			'type'    => array( 'integer', 'string' ),
			'minimum' => 1,
			'pattern' => '^t[1-9][0-9]*$', // A term; see Term_Content.
		);
		$ids   = array(
			'type'     => 'array',
			'required' => true,
			'maxItems' => self::BATCH,
			'items'    => $id,
		);
		$rows  = array_merge(
			$ids,
			array(
				'items' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			)
		);
		$run   = array(
			'type'    => 'string',
			'pattern' => '^(\d{14}[a-z0-9]{5})?$',
			'default' => '',
		);
		$flag  = array(
			'type'    => 'boolean',
			'default' => false,
		);
		$field = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'key'   => array(
					'type'     => 'string',
					'pattern'  => '^[A-Za-z0-9_:.-]+$',
					'required' => true,
				),
				'md5'   => array(
					'type'     => 'string',
					'pattern'  => '^[a-f0-9]{32}$',
					'required' => true,
				),
				// [ start byte, end byte, text ]; Site_Content::is_safe() decides which texts are allowed.
				'edits' => array(
					'type'     => 'array',
					'required' => true,
					'items'    => array(
						'type'     => 'array',
						'minItems' => 3,
						'maxItems' => 3,
						'items'    => array( 'type' => array( 'integer', 'string' ) ),
					),
				),
			),
		);
		$posts  = array(
			'type'     => 'array',
			'required' => true,
			'maxItems' => self::BATCH,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'id'     => array_merge( $id, array( 'required' => true ) ),
					'count'  => array(
						'type'     => 'integer',
						'minimum'  => 0,
						'required' => true,
					),
					'fields' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => $field,
					),
				),
			),
		);
		$links  = array(
			'type'     => 'array',
			'required' => true,
			'maxItems' => self::BATCH,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'id'     => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'fields' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => array(
								'key'   => $field['properties']['key'],
								'md5'   => $field['properties']['md5'],
								'links' => array(
									'type'     => 'array',
									'required' => true,
									'minItems' => 1,
									'items'    => array(
										'type'       => 'object',
										'additionalProperties' => false,
										'properties' => array(
											'start'  => array(
												'type'     => 'integer',
												'minimum'  => 0,
												'required' => true,
											),
											'end'    => array(
												'type'     => 'integer',
												'minimum'  => 1,
												'required' => true,
											),
											'target' => array_merge( $id, array( 'required' => true ) ),
										),
									),
								),
							),
						),
					),
				),
			),
		);
		$pairs  = array(
			'type'     => 'array',
			'required' => true,
			'maxItems' => self::BATCH,
			'items'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'properties'           => array(
					'keep' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'lose' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			),
		);
		$phrase = array(
			'type'      => 'string',
			'required'  => true,
			'maxLength' => Settings::MAX_LENGTH,
		);
		$routes = array(
			'ids'        => array(),
			'items'      => array( 'ids' => $ids ),
			'fix'        => array(
				'run'   => $run,
				'posts' => $posts,
			),
			'images'     => array(),
			'alt'        => array(
				'id'   => array(
					'type'     => 'integer',
					'minimum'  => 1,
					'required' => true,
				),
				'text' => array(
					'type'      => 'string',
					'required'  => true,
					'minLength' => 1,
					'maxLength' => 500,
				),
			),
			'targets'    => array(
				'page' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'default' => 1,
				),
			),
			'link_items' => array( 'ids' => $ids ),
			'add_links'  => array(
				'run'   => $run,
				'posts' => $links,
			),
			'duplicates' => array(),
			'merge'      => array(
				'run'   => $run,
				'pairs' => $pairs,
			),
			'ignore'     => array(
				'phrase' => $phrase,
				'add'    => $flag,
			),
			'runs'       => array(),
			'rows'       => array( 'run' => $run ),
			'restore'    => array(
				'ids'   => $rows,
				'force' => $flag,
			),
			'delete_run' => array( 'run' => $run ),
		);
		foreach ( $routes as $name => $args ) {
			register_rest_route(
				self::SPACE,
				'/' . $name,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, $name ),
					'permission_callback' => array( $this, 'targets' === $name ? 'writes' : 'allowed' ),
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * Only administrators.
	 *
	 * @return bool
	 */
	public function allowed() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Everyone who writes: the list of published pages, for the suggestions in the editors.
	 *
	 * @return bool
	 */
	public function writes() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * IDs of the posts and terms to check.
	 *
	 * @return array
	 */
	public function ids() {
		return array_merge( Site_Content::ids(), Term_Content::ids() );
	}

	/**
	 * Texts of some posts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function items( $request ) {
		$items = array();
		foreach ( $request['ids'] as $id ) {
			$term    = Term_Content::term_id( $id );
			$items[] = $term ? Term_Content::item( $term ) : Site_Content::item( $id );
		}
		return array_values( array_filter( $items ) );
	}

	/**
	 * Correct some posts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function fix( $request ) {
		self::load_post_lock();
		$run     = '' !== $request['run'] ? $request['run'] : Backups::new_run();
		$results = array();
		foreach ( $request['posts'] as $post ) {
			$term = Term_Content::term_id( $post['id'] );
			if ( $this->is_late() ) {
				$results[ $post['id'] ] = 'later';
			} elseif ( $term ) {
				$results[ $post['id'] ] = Term_Content::fix( $term, $post['fields'], $run, $post['count'] );
			} else {
				$results[ $post['id'] ] = Site_Content::fix( $post['id'], $post['fields'], $run, $post['count'] );
			}
		}
		return array(
			'run'     => $run,
			'results' => (object) $results,
		);
	}

	/**
	 * Images without an alternative text.
	 *
	 * @return array
	 */
	public function images() {
		return Site_Content::images_without_alt( self::IMAGES );
	}

	/**
	 * Write the alternative text of an image that has none.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function alt( $request ) {
		return array( 'result' => Site_Content::add_alt( $request['id'], $request['text'] ) );
	}

	/**
	 * Pages that a text can link to.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function targets( $request ) {
		return Links::targets( $request['page'] );
	}

	/**
	 * Texts and links of some posts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function link_items( $request ) {
		return array_values( array_filter( array_map( array( Links::class, 'item' ), array_map( 'intval', $request['ids'] ) ) ) );
	}

	/**
	 * Add links to some posts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function add_links( $request ) {
		self::load_post_lock();
		$run     = '' !== $request['run'] ? $request['run'] : Backups::new_run();
		$results = array();
		foreach ( $request['posts'] as $post ) {
			$results[ $post['id'] ] = $this->is_late() ? 'later' : Links::add( $post['id'], $post['fields'], $run );
		}
		return array(
			'run'     => $run,
			'results' => (object) $results,
		);
	}

	/**
	 * Tags that differ only in spelling.
	 *
	 * @return array
	 */
	public function duplicates() {
		return Duplicates::find();
	}

	/**
	 * Merge some tags into others.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function merge( $request ) {
		$run     = '' !== $request['run'] ? $request['run'] : Backups::new_run();
		$results = array();
		foreach ( $request['pairs'] as $pair ) {
			$results[ $pair['lose'] ] = $this->is_late() ? 'later' : Duplicates::merge( $pair['keep'], $pair['lose'], $run );
		}
		return array(
			'run'     => $run,
			'results' => (object) $results,
		);
	}

	/**
	 * Leave a phrase alone, or stop doing so.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return string[]
	 */
	public function ignore( $request ) {
		return Settings::set_ignored( $request['phrase'], $request['add'] );
	}

	/**
	 * List of runs.
	 *
	 * @return array
	 */
	public function runs() {
		$runs = array();
		foreach ( Backups::runs() as $run ) {
			$user   = get_userdata( (int) $run['user_id'] );
			$runs[] = array(
				'run'      => $run['run'],
				'merge'    => Duplicates::KIND === $run['kind'],
				'date'     => get_date_from_gmt( $run['created'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				'user'     => $user ? $user->display_name : '',
				'items'    => (int) $run['items'],
				'changes'  => (int) $run['changes'],
				'restored' => (int) $run['restored'],
				'size'     => size_format( (int) $run['bytes'], 1 ),
			);
		}
		return $runs;
	}

	/**
	 * Posts of a run.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function rows( $request ) {
		$rows = array();
		foreach ( Backups::rows( $request['run'] ) as $row ) {
			$title = '';
			$edit  = '';
			if ( Duplicates::KIND === $row['kind'] ) {
				$old = Backups::row( (int) $row['id'] )['old'] ?? array();
				if ( $old ) {
					/* translators: 1: name of a tag, 2: name of the tag it was merged into */
					$title = wp_specialchars_decode( wp_strip_all_tags( sprintf( __( '«%1$s» merged into «%2$s»', 'seofa' ), $old['name'], $old['into_name'] ) ), ENT_QUOTES );
				}
			} elseif ( 'term' === $row['kind'] ) {
				$term = get_term( (int) $row['post_id'] );
				if ( $term instanceof \WP_Term ) {
					$title = Term_Content::title( $term );
					$edit  = (string) get_edit_term_link( $term, $term->taxonomy );
				}
			} else {
				$post = get_post( (int) $row['post_id'] );
				if ( $post ) {
					$title = wp_specialchars_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES );
					$edit  = (string) get_edit_post_link( $post->ID, 'raw' );
				}
			}
			$rows[] = array(
				'id'       => (int) $row['id'],
				'title'    => '' !== $title ? $title : '#' . (int) $row['post_id'],
				'edit'     => $edit,
				'changes'  => (int) $row['changes'],
				'restored' => (bool) $row['restored'],
			);
		}
		return $rows;
	}

	/**
	 * Put the texts of some backups back.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return object
	 */
	public function restore( $request ) {
		self::load_post_lock();
		$results = array();
		foreach ( $request['ids'] as $id ) {
			$results[ $id ] = $this->is_late() ? 'later' : Backups::restore( $id, $request['force'] );
		}
		return (object) $results;
	}

	/**
	 * Delete the backups of a run.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public function delete_run( $request ) {
		if ( '' !== $request['run'] ) {
			Backups::delete( $request['run'] );
		}
		return true;
	}

	/** WordPress loads wp_check_post_lock() only in the dashboard; it tells whether someone is editing a post. */
	private static function load_post_lock() {
		require_once ABSPATH . 'wp-admin/includes/post.php';
	}

	/**
	 * Whether this request has run long enough. Slow servers stop a request after 30 seconds, and a
	 * post must never be cut off in the middle. The first post of a request is always done.
	 *
	 * @return bool
	 */
	private function is_late() {
		static $start = 0;
		if ( ! $start ) {
			$start = microtime( true );
			return false;
		}
		return microtime( true ) - $start > self::TIME;
	}
}
