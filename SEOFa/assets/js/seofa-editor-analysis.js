/**
 * SEOfa — hooks the Persian matcher into Rank Math and Yoast SEO analysis in the block editor,
 * the classic editor and Elementor.
 *
 * Fail-safe: if a plugin's API is missing or throws, SEOfa does nothing for that plugin.
 */
( function () {
	'use strict';

	var M = window.SEOfaMatcher;
	if ( ! M || ! window.wp || ! wp.data ) {
		return;
	}

	function safe( fn, fallback ) {
		return function ( value ) {
			try {
				return fn( value );
			} catch ( e ) {
				if ( window.console ) {
					console.warn( 'SEOfa:', e ); // eslint-disable-line no-console
				}
				return fallback === undefined ? value : fallback;
			}
		};
	}

	/* ------------------------------------------------------------------ Rank Math */

	function rankMathKeywords() {
		var store = wp.data.select( 'rank-math' );
		var raw = store && store.getKeywords ? store.getKeywords() : '';
		return String( raw || '' ).split( ',' ).map( function ( k ) {
			return k.trim();
		} ).filter( Boolean );
	}

	var rankMathCanonicalize = safe( function ( text ) {
		return M.canonicalizeAll( text, rankMathKeywords() );
	} );

	function applyRankMathMap( text ) {
		var map = ( window.rankMath && window.rankMath.assessor && window.rankMath.assessor.diacritics ) || {};
		Object.keys( map ).forEach( function ( to ) {
			text = text.replace( new RegExp( map[ to ], 'g' ), to );
		} );
		return text;
	}

	/*
	 * URL: the slug's words are separated by hyphens. Match the keyphrase on the slug with hyphens
	 * read as spaces, so «لپ-تاپ-استوک» (SEOfa slugs), «لپتاپ-استوک» (WordPress default) and
	 * «ترازوهای-دیجیتال» all count for «لپ‌تاپ استوک» / «ترازو دیجیتال».
	 */
	var rankMathCanonicalizeUrl = safe( function ( url ) {
		if ( typeof url !== 'string' || ! url ) {
			return url;
		}
		var decoded = url;
		try {
			decoded = decodeURIComponent( url );
		} catch ( e ) {
			return url;
		}
		var spaced = decoded.replace( /-/g, ' ' );
		// Rank Math applies the letter map (Editor_Analysis::rank_math_map) to the keyword but not to the
		// URL, so «برای» in the slug would not match its shortened form in the keyword. Apply it here too.
		var out = applyRankMathMap( M.normalize( rankMathCanonicalize( spaced ) ) ).replace( / /g, '-' );
		return out === decoded ? url : out;
	} );

	// Content: Rank Math's public JS filter.
	if ( wp.hooks ) {
		wp.hooks.addFilter( 'rank_math_content', 'seofa/persian', rankMathCanonicalize, 20 );
	}

	// SEO title and meta description have no filter: wrap the analyser's Paper setters.
	var rankMathPatched = false;
	function patchRankMathPaper() {
		var Paper = window.rankMathAnalyzer && window.rankMathAnalyzer.Paper;
		if ( rankMathPatched || ! Paper || ! Paper.prototype ) {
			return;
		}
		var wrap = function ( method, transform ) {
			var original = Paper.prototype[ method ];
			if ( typeof original !== 'function' ) {
				return;
			}
			Paper.prototype[ method ] = function ( value ) {
				return original.call( this, transform( value ) );
			};
		};
		wrap( 'setTitle', rankMathCanonicalize );
		wrap( 'setDescription', rankMathCanonicalize );
		wrap( 'setUrl', rankMathCanonicalizeUrl );
		rankMathPatched = true;

		// Re-run the analysis that may already have happened before the patch.
		var dispatch = wp.data.dispatch( 'rank-math' );
		if ( dispatch && typeof dispatch.refreshResults === 'function' ) {
			dispatch.refreshResults();
		}
	}

	/* ------------------------------------------------------------------ Yoast SEO */

	function yoastKeyphrase() {
		var store = wp.data.select( 'yoast-seo/editor' );
		return store && store.getFocusKeyphrase ? store.getFocusKeyphrase() : '';
	}

	var yoastCanonicalize = safe( function ( text ) {
		return M.unifyDigits( M.canonicalize( text, yoastKeyphrase() ), yoastKeyphrase() );
	} );

	var yoastRegistered = false;
	function registerYoast() {
		var app = window.YoastSEO && window.YoastSEO.app;
		if ( yoastRegistered || ! app || typeof app.registerPlugin !== 'function' || typeof app.registerModification !== 'function' ) {
			return;
		}
		yoastRegistered = true;
		app.registerPlugin( 'seofa', { status: 'ready' } );
		[ 'content', 'title', 'data_page_title', 'data_meta_desc' ].forEach( function ( field ) {
			app.registerModification( field, yoastCanonicalize, 'seofa', 10 );
		} );
		if ( typeof app.refresh === 'function' ) {
			app.refresh();
		}
	}

	/* ------------------------------------------------------------------ Boot */

	function tryAll() {
		patchRankMathPaper();
		registerYoast();
		return ( rankMathPatched || ! window.rankMath ) && ( yoastRegistered || ! window.wpseoScriptData );
	}

	if ( wp.hooks ) {
		wp.hooks.addAction( 'rank_math_loaded', 'seofa/persian', patchRankMathPaper );
	}
	if ( window.jQuery ) {
		window.jQuery( window ).on( 'YoastSEO:ready', registerYoast );
	}

	if ( ! tryAll() ) {
		var tries = 0;
		var timer = setInterval( function () {
			if ( tryAll() || ++tries > 60 ) {
				clearInterval( timer );
			}
		}, 250 );
	}
} )();
