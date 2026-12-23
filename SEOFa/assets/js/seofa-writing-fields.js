/**
 * SEOfa — the SEO title and meta description of Rank Math or Yoast SEO, for the writing checker.
 *
 * SEOfaSeoFields.sources(): [ { key, html, write( next ) } ], read from the plugin's own data store
 * and written back through it, so the value is saved with the post as if it had been typed there.
 * SEOfaSeoFields.signature(): a string that changes when one of these texts changes.
 *
 * Fail-safe: if the plugin or its functions are missing, there is nothing to check.
 */
( function () {
	'use strict';

	function stores( name, needed ) {
		var data = window.wp && window.wp.data;
		var select = data && data.select && data.select( name );
		var dispatch = data && data.dispatch && data.dispatch( name );
		var ok = select && dispatch && needed.select.every( function ( fn ) {
			return typeof select[ fn ] === 'function';
		} ) && needed.dispatch.every( function ( fn ) {
			return typeof dispatch[ fn ] === 'function';
		} );
		return ok ? { select: select, dispatch: dispatch } : null;
	}

	function rankMath() {
		var s = window.rankMath && stores( 'rank-math', {
			select: [ 'getTitle', 'getDescription' ],
			dispatch: [ 'updateTitle', 'updateSerpTitle', 'updateDescription', 'updateSerpDescription' ],
		} );
		return s && [
			{
				key: 'seo-title',
				html: s.select.getTitle(),
				write: function ( next ) {
					s.dispatch.updateSerpTitle( next );
					s.dispatch.updateTitle( next );
				},
			},
			{
				key: 'seo-description',
				html: s.select.getDescription(),
				write: function ( next ) {
					s.dispatch.updateSerpDescription( next );
					s.dispatch.updateDescription( next );
				},
			},
		];
	}

	function yoast() {
		var s = stores( 'yoast-seo/editor', {
			select: [ 'getSnippetEditorTitle', 'getSnippetEditorDescription' ],
			dispatch: [ 'updateData' ],
		} );
		return s && [
			{
				key: 'seo-title',
				html: s.select.getSnippetEditorTitle(),
				write: function ( next ) {
					s.dispatch.updateData( { title: next } );
				},
			},
			{
				key: 'seo-description',
				html: s.select.getSnippetEditorDescription(),
				write: function ( next ) {
					s.dispatch.updateData( { description: next } );
				},
			},
		];
	}

	function sources() {
		var list;
		try {
			list = rankMath() || yoast() || [];
		} catch ( e ) {
			list = [];
		}
		return list.filter( function ( src ) {
			return typeof src.html === 'string' && src.html;
		} );
	}

	window.SEOfaSeoFields = {
		sources: sources,
		signature: function () {
			return JSON.stringify( sources().map( function ( src ) {
				return [ src.key, src.html ];
			} ) );
		},
	};
} )();
