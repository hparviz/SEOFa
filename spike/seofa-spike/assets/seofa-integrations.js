/**
 * SEOfa spike — hooks the matcher into Rank Math and Yoast content analysis.
 * Only the copy of the text that each plugin analyses is changed; post content is never touched.
 */
( function () {
	'use strict';

	var M = window.SEOfaMatcher;

	/* ---------- Rank Math ---------- */
	function rankMathKeywords() {
		var store = window.wp && wp.data && wp.data.select( 'rank-math' );
		var raw = store && store.getKeywords ? store.getKeywords() : '';
		return ( raw || '' ).split( ',' ).map( function ( k ) {
			return k.trim();
		} ).filter( Boolean );
	}

	if ( window.wp && wp.hooks ) {
		wp.hooks.addFilter( 'rank_math_content', 'seofa/persian', function ( content ) {
			return M.canonicalizeAll( content, rankMathKeywords() );
		} );
	}

	/* ---------- Yoast ---------- */
	function yoastKeyphrase() {
		var store = window.wp && wp.data && wp.data.select( 'yoast-seo/editor' );
		return store && store.getFocusKeyphrase ? store.getFocusKeyphrase() : '';
	}

	var yoastDone = false;
	function registerYoast() {
		if ( yoastDone || ! window.YoastSEO || ! YoastSEO.app || ! YoastSEO.app.registerPlugin ) {
			return;
		}
		yoastDone = true;
		YoastSEO.app.registerPlugin( 'seofa', { status: 'ready' } );
		[ 'content', 'title', 'data_page_title' ].forEach( function ( field ) {
			YoastSEO.app.registerModification( field, function ( text ) {
				return M.canonicalize( text, yoastKeyphrase() );
			}, 'seofa', 10 );
		} );
		YoastSEO.app.refresh();
	}

	if ( window.jQuery ) {
		jQuery( window ).on( 'YoastSEO:ready', registerYoast );
	}
	var tries = 0;
	var timer = setInterval( function () {
		registerYoast();
		if ( yoastDone || ++tries > 60 ) {
			clearInterval( timer );
		}
	}, 500 );
} )();
