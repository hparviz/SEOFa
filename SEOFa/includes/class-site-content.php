<?php
/**
 * Texts of the whole site for the site check: reading them, and writing corrections back safely.
 *
 * The browser finds the mistakes (seofa-writing.js) and sends only small edits. Before anything is
 * saved the server checks that the text has not changed since it was read, that the edits change nothing
 * but spaces, ZWNJ, Arabic letters and quotation marks, and that a backup is stored.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the texts of posts.
 */
final class Site_Content {

	/** Statuses that are checked. */
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** Elementor controls that hold text a visitor reads. */
	const TEXT_CONTROLS = array( 'text', 'textarea', 'wysiwyg' );

	/** Where Elementor keeps a page. */
	const ELEMENTOR = '_elementor_data';

	/** Where WordPress keeps the alternative text of an image. */
	const ALT = '_wp_attachment_image_alt';

	/**
	 * SEO fields of the active SEO plugins: [ focus keyphrase, SEO title, meta description, noindex ].
	 *
	 * @return array
	 */
	private static function seo_plugins() {
		$plugins = array();
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			$plugins[] = array( 'rank_math_focus_keyword', 'rank_math_title', 'rank_math_description', 'rank_math_robots' );
		}
		if ( defined( 'WPSEO_VERSION' ) ) {
			$plugins[] = array( '_yoast_wpseo_focuskw', '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_meta-robots-noindex' );
		}
		return $plugins;
	}

	/**
	 * Post types that are checked: chosen in the settings and present on the site.
	 *
	 * @return string[]
	 */
	public static function types() {
		$all = Settings::all();
		return array_values( array_intersect( $all['types'], array_keys( Settings::available_types() ) ) );
	}

	/**
	 * Whether a post is checked: its type is chosen, or it is an image and images are.
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	private static function is_checked( $post ) {
		if ( ! $post ) {
			return false;
		}
		return 'attachment' === $post->post_type ? Settings::is_on( 'images' ) && wp_attachment_is_image( $post ) : in_array( $post->post_type, self::types(), true );
	}

	/**
	 * IDs of the images in the media library that have an alternative text, a caption or a description.
	 *
	 * @return int[]
	 */
	private static function image_ids() {
		global $wpdb;
		if ( ! Settings::is_on( 'images' ) ) {
			return array();
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM %i p LEFT JOIN %i m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND ( p.post_excerpt <> '' OR p.post_content <> '' OR m.meta_value <> '' ) ORDER BY p.ID", $wpdb->posts, $wpdb->postmeta, self::ALT, 'image/%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the check reads the texts as they are now.
		return array_map( 'intval', $ids );
	}

	/**
	 * Images without an alternative text: those that belong to a page or product first.
	 *
	 * @param int $limit Most images in the list.
	 * @return array total and items.
	 */
	public static function images_without_alt( $limit ) {
		global $wpdb;
		$list = array(
			'total' => 0,
			'items' => array(),
		);
		if ( ! Settings::is_on( 'images' ) ) {
			return $list;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the check reads the images as they are now.
		$list['total'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND NOT EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> '' )", $wpdb->posts, 'image/%', $wpdb->postmeta, self::ALT ) );
		$ids           = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM %i p LEFT JOIN %i parent ON parent.ID = p.post_parent AND parent.post_status = 'publish' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND NOT EXISTS ( SELECT 1 FROM %i m WHERE m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> '' ) ORDER BY CASE WHEN parent.ID IS NULL THEN 1 ELSE 0 END, p.ID DESC LIMIT %d", $wpdb->posts, $wpdb->posts, 'image/%', $wpdb->postmeta, self::ALT, $limit ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		foreach ( $ids as $id ) {
			$post            = get_post( (int) $id );
			$parent          = $post->post_parent ? get_post( $post->post_parent ) : null;
			$list['items'][] = array(
				'id'    => $post->ID,
				'name'  => wp_basename( (string) get_attached_file( $post->ID ) ),
				'thumb' => (string) wp_get_attachment_image_url( $post->ID, 'thumbnail' ),
				'page'  => $parent ? self::title( $parent ) : '',
				'edit'  => (string) get_edit_post_link( $post->ID, 'raw' ),
			);
		}
		return $list;
	}

	/**
	 * Write the alternative text of an image that has none.
	 *
	 * @param int    $id  Attachment ID.
	 * @param string $alt Alternative text.
	 * @return string done | denied | changed | failed
	 */
	public static function add_alt( $id, $alt ) {
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type || ! self::is_checked( $post ) || ! current_user_can( 'edit_post', $id ) ) {
			return 'denied';
		}
		if ( '' !== (string) get_post_meta( $id, self::ALT, true ) ) {
			return 'changed'; // Someone wrote one in the meantime.
		}
		$alt = sanitize_text_field( $alt );
		return '' !== $alt && update_post_meta( $id, self::ALT, wp_slash( $alt ) ) ? 'done' : 'failed';
	}

	/**
	 * Title of a post, as text.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function title( $post ) {
		return '' !== $post->post_title ? wp_specialchars_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES ) : '#' . $post->ID;
	}

	/**
	 * IDs of all posts that are checked, in order.
	 *
	 * @return int[]
	 */
	public static function ids() {
		$types = self::types();
		if ( ! $types ) {
			return self::image_ids();
		}
		$ids = array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => $types,
					'post_status'    => self::STATUSES,
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			)
		);
		return array_merge( $ids, self::image_ids() );
	}

	/**
	 * One post for the browser: its texts with a fingerprint each, and its SEO fields.
	 *
	 * @param int $id Post ID.
	 * @return array|null Null when the current user may not edit it.
	 */
	public static function item( $id ) {
		$post = get_post( $id );
		if ( ! self::is_checked( $post ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return null;
		}
		$elementor = self::is_elementor( $post->ID );
		$type      = get_post_type_object( $post->post_type );
		$edit      = (string) get_edit_post_link( $post->ID, 'raw' );
		return array(
			'id'     => $post->ID,
			'title'  => self::title( $post ),
			'type'   => 'attachment' === $post->post_type ? __( 'Image', 'seofa' ) : ( $type ? $type->labels->singular_name : $post->post_type ),
			'status' => $post->post_status,
			'edit'   => $elementor ? add_query_arg( 'action', 'elementor', $edit ) : $edit,
			'empty'  => ! $elementor && '' === trim( wp_strip_all_tags( $post->post_content ) ) && false === strpos( $post->post_content, '<img' ),
			'seo'    => self::seo( $post->ID ),
			// Elementor keeps a plain copy of the page in post_content: correct it too, but count it once.
			'fields' => self::fields( self::texts( $post ), $elementor ? 'post_content' : '' ),
		);
	}

	/**
	 * Texts for the browser, with a fingerprint each.
	 *
	 * @param array  $texts Key => text.
	 * @param string $copy  Key of a text that is only a copy of the others.
	 * @return array
	 */
	public static function fields( $texts, $copy = '' ) {
		$fields = array();
		foreach ( $texts as $key => $text ) {
			if ( '' === trim( $text ) || ! preg_match( '//u', $text ) ) {
				continue; // Empty, or broken UTF-8 that would not survive the trip to the browser.
			}
			$fields[] = array(
				'key'  => $key,
				'text' => $text,
				'md5'  => md5( $text ),
				'copy' => $copy === $key,
			);
		}
		return $fields;
	}

	/**
	 * Focus keyphrase and meta description of a post.
	 *
	 * @param int $id Post ID.
	 * @return array|null Null without an SEO plugin, or when the post is kept out of Google (noindex).
	 */
	private static function seo( $id ) {
		$plugins = self::seo_plugins();
		if ( ! $plugins ) {
			return null;
		}
		$out = array(
			'keyphrase'   => '',
			'description' => false,
		);
		foreach ( $plugins as $keys ) {
			$robots = get_post_meta( $id, $keys[3], true );
			if ( '1' === $robots || ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) ) {
				return null;
			}
			$keyphrase = explode( ',', (string) get_post_meta( $id, $keys[0], true ) );
			if ( '' === $out['keyphrase'] ) {
				$out['keyphrase'] = trim( $keyphrase[0] );
			}
			$out['description'] = $out['description'] || '' !== trim( (string) get_post_meta( $id, $keys[2], true ) );
		}
		return $out;
	}

	/**
	 * All focus keyphrases of some posts, and whether they are kept out of Google (noindex).
	 *
	 * @param int[] $ids Post IDs, in order.
	 * @return array ID => phrases, noindex.
	 */
	public static function seo_of( $ids ) {
		global $wpdb;
		$out = array_fill_keys(
			$ids,
			array(
				'phrases' => array(),
				'noindex' => false,
			)
		);
		foreach ( $ids ? self::seo_plugins() : array() as $keys ) {
			// Only these two fields: other fields of a post can be very large.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, meta_key, meta_value FROM %i WHERE post_id BETWEEN %d AND %d AND meta_key IN ( %s, %s )', $wpdb->postmeta, min( $ids ), max( $ids ), $keys[0], $keys[3] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the check reads the fields as they are now.
			foreach ( $rows as $row ) {
				if ( ! isset( $out[ $row->post_id ] ) ) {
					continue;
				}
				if ( $keys[0] === $row->meta_key ) {
					$out[ $row->post_id ]['phrases'] = array_merge( $out[ $row->post_id ]['phrases'], self::phrases( $row->meta_value ) );
				} else {
					$robots = maybe_unserialize( $row->meta_value );
					if ( '1' === $robots || ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) ) {
						$out[ $row->post_id ]['noindex'] = true;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * The keyphrases in a field of an SEO plugin.
	 *
	 * @param string $value Keyphrases with commas between them.
	 * @return string[]
	 */
	public static function phrases( $value ) {
		return array_values( array_filter( array_map( 'trim', explode( ',', wp_check_invalid_utf8( (string) $value ) ) ) ) );
	}

	/**
	 * Whether the page is built with Elementor.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	public static function is_elementor( $id ) {
		return 'builder' === get_post_meta( $id, '_elementor_edit_mode', true );
	}

	/**
	 * What is stored for a post, exactly as it is in the database: the unit of a backup.
	 *
	 * @param \WP_Post $post Post.
	 * @return array Store key => text. A key is a column (post_title) or «meta:» and a meta key.
	 */
	public static function stores( $post ) {
		if ( 'attachment' === $post->post_type ) {
			// The title of an image is mostly its file name, and visitors do not see it.
			$alt = get_post_meta( $post->ID, self::ALT, true );
			return array(
				'post_content'      => (string) $post->post_content,
				'post_excerpt'      => (string) $post->post_excerpt,
				'meta:' . self::ALT => is_string( $alt ) ? $alt : '',
			);
		}
		$out = array(
			'post_title'   => (string) $post->post_title,
			'post_content' => (string) $post->post_content,
			'post_excerpt' => (string) $post->post_excerpt,
		);
		foreach ( self::seo_plugins() as $keys ) {
			foreach ( array( $keys[1], $keys[2] ) as $key ) {
				$value = get_post_meta( $post->ID, $key, true );
				if ( is_string( $value ) && '' !== $value ) {
					$out[ 'meta:' . $key ] = $value;
				}
			}
		}
		if ( self::is_elementor( $post->ID ) ) {
			$value = get_post_meta( $post->ID, self::ELEMENTOR, true );
			if ( is_string( $value ) && '' !== $value ) {
				$out[ 'meta:' . self::ELEMENTOR ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The texts to check. The same keys as stores(), but an Elementor page is split into its text
	 * controls: «el:0.elements.1.settings.editor».
	 *
	 * @param \WP_Post $post  Post.
	 * @param string[] $kinds Elementor controls to read.
	 * @return array Key => text.
	 */
	public static function texts( $post, $kinds = self::TEXT_CONTROLS ) {
		$out  = self::stores( $post );
		$data = isset( $out[ 'meta:' . self::ELEMENTOR ] ) ? json_decode( $out[ 'meta:' . self::ELEMENTOR ], true ) : null;
		unset( $out[ 'meta:' . self::ELEMENTOR ] );
		if ( is_array( $data ) ) {
			self::walk_elements( $data, '', $kinds, $out );
		}
		return $out;
	}

	/**
	 * Collect the texts of Elementor elements.
	 *
	 * @param array  $elements Elements.
	 * @param string $path     Path of $elements in the page data, with a dot at its end.
	 * @param array  $kinds    Elementor controls to read.
	 * @param array  $out      Found texts, by reference.
	 */
	private static function walk_elements( $elements, $path, $kinds, &$out ) {
		foreach ( $elements as $i => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$here = $path . $i . '.';
			if ( ! empty( $element['settings'] ) && is_array( $element['settings'] ) && ! empty( $element['widgetType'] ) ) {
				self::walk_settings( $element['settings'], self::controls( (string) $element['widgetType'] ), 'el:' . $here . 'settings.', $kinds, $out );
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				self::walk_elements( $element['elements'], $here . 'elements.', $kinds, $out );
			}
		}
	}

	/**
	 * Collect the text settings of one widget, also inside its repeaters.
	 *
	 * @param array  $settings Settings.
	 * @param array  $controls Controls of the widget.
	 * @param string $prefix   Key prefix.
	 * @param array  $kinds    Elementor controls to read.
	 * @param array  $out      Found texts, by reference.
	 */
	private static function walk_settings( $settings, $controls, $prefix, $kinds, &$out ) {
		foreach ( $settings as $key => $value ) {
			$type = $controls[ $key ]['type'] ?? '';
			// Settings that start with «_» are for the editor and the design, not text.
			if ( '_' === substr( (string) $key, 0, 1 ) || false !== strpos( (string) $key, '.' ) ) {
				continue;
			}
			if ( is_string( $value ) && in_array( $type, $kinds, true ) ) {
				$out[ $prefix . $key ] = $value;
			} elseif ( is_array( $value ) && 'repeater' === $type && ! empty( $controls[ $key ]['fields'] ) ) {
				foreach ( $value as $i => $row ) {
					if ( is_array( $row ) ) {
						self::walk_settings( $row, (array) $controls[ $key ]['fields'], $prefix . $key . '.' . $i . '.', $kinds, $out );
					}
				}
			}
		}
	}

	/**
	 * Controls of an Elementor widget. Without Elementor there are none, and its pages are left alone.
	 *
	 * @param string $widget Widget name.
	 * @return array
	 */
	private static function controls( $widget ) {
		static $cache = array();
		if ( ! isset( $cache[ $widget ] ) ) {
			$cache[ $widget ] = array();
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
				$type = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget );
				if ( $type ) {
					$cache[ $widget ] = (array) $type->get_controls();
				}
			}
		}
		return $cache[ $widget ];
	}

	/**
	 * Apply the edits of the browser to one post.
	 *
	 * @param int    $id     Post ID.
	 * @param array  $fields List of [ key, md5, edits: [ [ start byte, end byte, text ], … ] ].
	 * @param string $run    Name of the run, for the backup.
	 * @param int    $count  Number of corrections, for the list of backups.
	 * @return string done | same | denied | locked | changed | unsafe | failed
	 */
	public static function fix( $id, $fields, $run, $count ) {
		$post = get_post( $id );
		if ( ! self::is_checked( $post ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return 'denied';
		}
		if ( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $post->ID ) ) {
			return 'locked';
		}
		$now = self::edited( self::texts( $post ), $fields );
		return is_array( $now ) ? self::store( $post, $now, $run, $count ) : $now;
	}

	/**
	 * Store new versions of some texts of a post, with a backup.
	 *
	 * @param \WP_Post $post  Post.
	 * @param array    $now   Key of texts() => new text.
	 * @param string   $run   Name of the run, for the backup.
	 * @param int      $count Number of changes, for the list of backups.
	 * @return string done | same | failed
	 */
	public static function store( $post, $now, $run, $count ) {
		$stores = self::stores( $post );
		$data   = null;
		$write  = array();
		foreach ( $now as $key => $text ) {
			if ( 0 !== strpos( $key, 'el:' ) ) {
				$write[ $key ] = $text;
				continue;
			}
			if ( null === $data ) {
				$data = json_decode( $stores[ 'meta:' . self::ELEMENTOR ], true );
			}
			$at = &$data;
			foreach ( explode( '.', substr( $key, 3 ) ) as $step ) {
				$at = &$at[ $step ];
			}
			$at = $text;
			unset( $at );
		}
		if ( null !== $data ) {
			$json = wp_json_encode( $data );
			if ( ! $json ) {
				return 'failed';
			}
			$write[ 'meta:' . self::ELEMENTOR ] = $json;
		}
		foreach ( $write as $key => $text ) {
			if ( $stores[ $key ] === $text ) {
				unset( $write[ $key ] );
			}
		}
		if ( ! $write ) {
			return 'same';
		}
		return self::save( $post, $write, $run, $count ) ? 'done' : 'failed';
	}

	/**
	 * The texts after the edits of the browser, when all of them are allowed.
	 *
	 * @param array $texts  Key => text, as it is stored now.
	 * @param array $fields See fix().
	 * @return array|string Key => new text; or changed, unsafe.
	 */
	public static function edited( $texts, $fields ) {
		$now = array();
		foreach ( $fields as $field ) {
			$key = is_array( $field ) && isset( $field['key'] ) && is_string( $field['key'] ) ? $field['key'] : '';
			if ( ! isset( $texts[ $key ], $field['md5'], $field['edits'] ) || md5( $texts[ $key ] ) !== $field['md5'] ) {
				return 'changed';
			}
			$text = self::apply_edits( $texts[ $key ], $field['edits'] );
			if ( null === $text || ! self::is_safe( $texts[ $key ], $text ) ) {
				return 'unsafe';
			}
			$now[ $key ] = $text;
		}
		return $now;
	}

	/**
	 * Back up the texts that are about to change, then write the new ones.
	 *
	 * @param \WP_Post $post  Post.
	 * @param array    $write Store key => new text.
	 * @param string   $run   Name of the run.
	 * @param int      $count Number of corrections.
	 * @return bool
	 */
	public static function save( $post, $write, $run, $count ) {
		$old    = array_intersect_key( self::stores( $post ), $write );
		$backup = Backups::add( $run, $post->ID, $old, $write, $count );
		if ( ! $backup ) {
			return false; // No backup, no change.
		}
		$ok  = self::write( $post, $write );
		$now = get_post( $post->ID );
		// A plugin may have cleaned a value while saving: remember what is really there now.
		Backups::set_result( $backup, $old, array_intersect_key( self::stores( $now ), $write ) );
		return $ok;
	}

	/**
	 * Write texts exactly as given, and tell WordPress and the cache plugins that the post changed.
	 *
	 * @param \WP_Post $post  Post.
	 * @param array    $write Store key => text.
	 * @return bool
	 */
	public static function write( $post, $write ) {
		$columns = array();
		foreach ( $write as $key => $text ) {
			if ( 0 === strpos( $key, 'meta:' ) ) {
				update_post_meta( $post->ID, substr( $key, 5 ), wp_slash( $text ) );
				if ( 'meta:' . self::ELEMENTOR === $key ) {
					delete_post_meta( $post->ID, '_elementor_element_cache' ); // Rendered HTML of the old text.
				}
			} else {
				$columns[ $key ] = $text;
			}
		}

		/*
		 * The text comes from the database and passed is_safe(), or is a backup of it. Filters on saving
		 * (kses, balanceTags, …) could change other parts of it, so the exact text goes in after them. The
		 * date of the last change stays: a corrected space is not a new version of the page.
		 */
		$exact = static function ( $data, $postarr ) use ( $post, $columns ) {
			if ( (int) ( $postarr['ID'] ?? 0 ) === $post->ID && 'revision' !== $data['post_type'] ) {
				$data                      = array_merge( $data, wp_slash( $columns ) );
				$data['post_modified']     = $post->post_modified;
				$data['post_modified_gmt'] = $post->post_modified_gmt;
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $exact, PHP_INT_MAX, 2 );
		add_filter( 'wp_insert_attachment_data', $exact, PHP_INT_MAX, 2 );
		$result = wp_update_post(
			wp_slash(
				array_merge(
					$columns,
					array(
						'ID'            => $post->ID,
						'page_template' => '', // Leave the template as it is.
					)
				)
			),
			true
		);
		remove_filter( 'wp_insert_post_data', $exact, PHP_INT_MAX );
		remove_filter( 'wp_insert_attachment_data', $exact, PHP_INT_MAX );
		return ! is_wp_error( $result ) && $result;
	}

	/**
	 * Apply edits given as byte positions.
	 *
	 * @param string $text  Text.
	 * @param mixed  $edits [ [ start, end, text ], … ] in order, not overlapping.
	 * @return string|null Null when the edits are not valid.
	 */
	public static function apply_edits( $text, $edits ) {
		if ( ! is_array( $edits ) ) {
			return null;
		}
		$out = '';
		$at  = 0;
		$len = strlen( $text );
		foreach ( $edits as $edit ) {
			if ( ! is_array( $edit ) || 3 !== count( $edit ) || ! isset( $edit[0], $edit[1], $edit[2] ) || ! is_int( $edit[0] ) || ! is_int( $edit[1] ) || ! is_string( $edit[2] ) || $edit[0] < $at || $edit[1] < $edit[0] || $edit[1] > $len ) {
				return null;
			}
			$out .= substr( $text, $at, $edit[0] - $at ) . $edit[2];
			$at   = $edit[1];
		}
		return $out . substr( $text, $at );
	}

	/**
	 * Whether two versions of a text differ only in spaces, ZWNJ, Arabic letters and quotation marks,
	 * with the same HTML tags. Block comments may differ in the same way: the FAQ block of Rank Math keeps
	 * its text there too.
	 *
	 * @param string $old Before.
	 * @param string $now After.
	 * @return bool
	 */
	public static function is_safe( $old, $now ) {
		if ( ! preg_match( '//u', $now ) || self::skeleton( $old ) !== self::skeleton( $now ) ) {
			return false;
		}
		preg_match_all( '/<(?!!--)[^>]*>/', $old, $a );
		preg_match_all( '/<(?!!--)[^>]*>/', $now, $b );
		return $a[0] === $b[0];
	}

	/**
	 * A text without the things a correction may change.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function skeleton( $text ) {
		$text = strtr(
			Normalizer::plain_letters( $text ),
			array(
				'\u0022' => '"', // A quotation mark in a block comment.
				'«'      => '"',
				'»'      => '"',
				'“'      => '"',
				'”'      => '"',
				'ي'      => 'ی',
				'ى'      => 'ی',
				'ك'      => 'ک',
			)
		);
		return (string) preg_replace( '/[ \x{00A0}\x{200C}]+/u', '', $text );
	}
}
