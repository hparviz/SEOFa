<?php
/**
 * F3 — Persian-friendly slugs for new posts.
 *
 * WordPress deletes ZWNJ when it builds a slug, so «لپ‌تاپ استوک» becomes «لپتاپ-استوک».
 * SEOfa makes it «لپ-تاپ-استوک», and turns Arabic ي/ك into Persian ی/ک.
 *
 * Safety rule: a slug that is already saved is never changed. Only a slug that WordPress
 * is creating now (first publish) or that the user is changing now is affected.
 *
 * @package SEOfa
 */

namespace SEOfa;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into post saving.
 */
final class Slugs {

	/**
	 * Register hooks.
	 */
	public function register() {
		if ( ! apply_filters( 'seofa_slugs_enabled', Settings::is_on( 'slugs' ) ) ) {
			return;
		}
		add_filter( 'wp_insert_post_data', array( $this, 'filter_post_data' ), 20, 4 );
		add_filter( 'wp_insert_term_data', array( $this, 'filter_term_data' ), 20, 3 );
	}

	/**
	 * Builds the slug of a new category or tag from its Persian name. Saved terms are never touched, and
	 * neither is a slug that the user typed.
	 *
	 * @param array  $data     Term data about to be saved.
	 * @param string $taxonomy Taxonomy.
	 * @param array  $args     Arguments of wp_insert_term().
	 * @return array
	 */
	public function filter_term_data( $data, $taxonomy, $args ) {
		$name = wp_specialchars_decode( (string) $data['name'], ENT_QUOTES );
		if ( ! empty( $args['slug'] ) || ! Normalizer::needs_slug_fix( $name ) ) {
			return $data;
		}
		$slug = sanitize_title( Normalizer::slug_source( $name ) );
		if ( '' !== $slug ) {
			$data['slug'] = wp_unique_term_slug( $slug, (object) array_merge( $args, array( 'taxonomy' => $taxonomy ) ) );
		}
		return $data;
	}

	/**
	 * Rebuilds a new or user-changed slug from its Persian source text.
	 *
	 * @param array $data                Sanitized post data about to be saved.
	 * @param array $postarr             Sanitized post array.
	 * @param array $unsanitized_postarr Post array before sanitization.
	 * @param bool  $update              Whether this is an update.
	 * @return array
	 */
	public function filter_post_data( $data, $postarr, $unsanitized_postarr = array(), $update = false ) {
		// WordPress leaves drafts without a slug; so do we.
		if ( empty( $data['post_name'] ) ) {
			return $data;
		}

		$post_id  = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		$existing = $update && $post_id ? (string) get_post_field( 'post_name', $post_id, 'raw' ) : '';

		// The slug WordPress is about to save is the one already stored: never touch it.
		if ( '' !== $existing && $existing === $data['post_name'] ) {
			return $data;
		}

		/*
		 * The slug the user typed, before WordPress stripped the ZWNJ from it. It is sanitized here
		 * as plain text, and the result goes through sanitize_title() below before it is saved.
		 */
		$typed  = isset( $unsanitized_postarr['post_name'] ) ? sanitize_text_field( rawurldecode( (string) $unsanitized_postarr['post_name'] ) ) : '';
		$source = '' !== $typed ? $typed : (string) $data['post_title'];

		if ( '' === $source || ! Normalizer::needs_slug_fix( $source ) ) {
			return $data;
		}

		$slug = sanitize_title( Normalizer::slug_source( $source ) );
		if ( '' === $slug || $slug === $data['post_name'] ) {
			return $data;
		}

		$data['post_name'] = wp_unique_post_slug(
			$slug,
			$post_id,
			$data['post_status'],
			$data['post_type'],
			isset( $data['post_parent'] ) ? (int) $data['post_parent'] : 0
		);

		return $data;
	}
}
