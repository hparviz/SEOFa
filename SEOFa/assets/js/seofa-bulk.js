/**
 * SEOfa — writing corrections for a stored text (post_content, title, …), used by the site check.
 *
 * The stored text of a block editor post has comments that hold the settings of a block as JSON. Some
 * blocks keep their text there as well as in the HTML (the FAQ and how-to blocks of Rank Math): when only
 * one of the two is corrected, the editor reports a broken block. So both are corrected together, and a
 * block where that cannot be done safely is left for the editor.
 *
 * check( text, suggest ) → { suggestions, edits, skipped }
 *   suggestions  what can be corrected here
 *   edits        [ { start, end, text } ] for these suggestions, in order, not overlapping
 *   skipped      number of suggestions left for the editor
 * toBytes( text, edits ) → [ [ start, end, text ] ] with positions in UTF-8 bytes, for PHP.
 *
 * Works in browsers and in Node (tests).
 */
( function ( root ) {
	'use strict';

	var W = typeof module === 'object' && module.exports ? require( './seofa-writing.js' ) : root.SEOfaWriting;

	var COMMENT = /<!--\s+(\/)?wp:([a-z][a-z0-9_-]*(?:\/[a-z][a-z0-9_-]*)?)\s+(?:(\{[\s\S]*?\})\s+)?(\/)?-->/g;
	var PERSIAN = /[\u0600-\u06FF]/;

	// Blocks whose texts are both in the comment and in the HTML: attribute → keys of one entry.
	var LISTS = {
		'rank-math/faq-block': { questions: [ 'title', 'content' ] },
		'rank-math/howto-block': { steps: [ 'title', 'content' ] },
	};

	/**
	 * Blocks that have settings: [ { name, json, jsonStart, start, end } ].
	 */
	function blocks( text ) {
		var found = [];
		var open = [];
		var m;
		COMMENT.lastIndex = 0;
		while ( ( m = COMMENT.exec( text ) ) ) {
			var end = m.index + m[ 0 ].length;
			if ( m[ 1 ] ) {
				while ( open.length ) {
					var block = open.pop();
					block.end = end;
					if ( block.name === m[ 2 ] ) {
						break;
					}
				}
				continue;
			}
			var b = { name: m[ 2 ], json: m[ 3 ] || '', jsonStart: m[ 3 ] ? m.index + m[ 0 ].indexOf( m[ 3 ] ) : 0, start: m.index, end: end };
			if ( b.json ) {
				found.push( b );
			}
			if ( ! m[ 4 ] ) {
				b.end = text.length;
				open.push( b );
			}
		}
		return found;
	}

	/** A string as WordPress writes it in a block comment, without its quotation marks. */
	function escaped( value ) {
		return JSON.stringify( value )
			.replace( /\\\\/g, '\\u005c' )
			.replace( /--/g, '\\u002d\\u002d' )
			.replace( /</g, '\\u003c' )
			.replace( />/g, '\\u003e' )
			.replace( /&/g, '\\u0026' )
			.replace( /\\"/g, '\\u0022' )
			.slice( 1, -1 );
	}

	function strings( value, key, out ) {
		if ( typeof value === 'string' ) {
			out.push( value );
		} else if ( value && typeof value === 'object' && key !== 'metadata' ) {
			Object.keys( value ).forEach( function ( k ) {
				strings( value[ k ], k, out );
			} );
		}
		return out;
	}

	function fixWith( text, suggest ) {
		var edits = [];
		suggest( text ).forEach( function ( s ) {
			edits = edits.concat( s.edits );
		} );
		return W.apply( text, edits );
	}

	/**
	 * The new JSON of a block with its texts corrected, or null when that cannot be done safely.
	 */
	function fixedJson( block, attrs, html, fixedHtml, suggest ) {
		var lists = LISTS[ block.name ];
		if ( ! lists ) {
			return null;
		}
		var json = block.json;
		var ok = true;
		var expected = JSON.parse( JSON.stringify( attrs ) );
		Object.keys( lists ).forEach( function ( attr ) {
			( Array.isArray( expected[ attr ] ) ? expected[ attr ] : [] ).forEach( function ( entry ) {
				lists[ attr ].forEach( function ( key ) {
					var old = entry && entry[ key ];
					if ( typeof old !== 'string' || ! PERSIAN.test( old ) ) {
						return;
					}
					var next = fixWith( old, suggest );
					// The HTML has the same text, and gets the same correction.
					if ( html.indexOf( old ) === -1 || fixedHtml.indexOf( next ) === -1 ) {
						ok = ok && next === old && html.indexOf( old ) === -1;
						return;
					}
					entry[ key ] = next;
					json = json.split( '"' + escaped( old ) + '"' ).join( '"' + escaped( next ) + '"' );
				} );
			} );
		} );
		try {
			return ok && JSON.stringify( JSON.parse( json ) ) === JSON.stringify( expected ) ? json : null;
		} catch ( e ) {
			return null;
		}
	}

	function check( text, suggest ) {
		suggest = suggest || W.suggest;
		var suggestions = suggest( text );
		var extra = [];
		var skipped = 0;

		if ( suggestions.length || PERSIAN.test( text ) ) {
			blocks( text ).forEach( function ( block ) {
				if ( ! PERSIAN.test( block.json ) && block.json.indexOf( '\\u06' ) === -1 ) {
					return;
				}
				var attrs;
				try {
					attrs = JSON.parse( block.json );
				} catch ( e ) {
					attrs = null;
				}
				var touched = ! attrs || strings( attrs, '', [] ).some( function ( s ) {
					return suggest( s ).length > 0;
				} );
				var inside = suggestions.filter( function ( s ) {
					return s.edits[ 0 ].start >= block.start && s.edits[ s.edits.length - 1 ].end <= block.end;
				} );
				if ( ! touched && ! ( LISTS[ block.name ] && inside.length ) ) {
					return;
				}
				var json = null;
				if ( attrs ) {
					var html = text.slice( block.start, block.end );
					var edits = [];
					inside.forEach( function ( s ) {
						s.edits.forEach( function ( e ) {
							edits.push( { start: e.start - block.start, end: e.end - block.start, text: e.text } );
						} );
					} );
					json = fixedJson( block, attrs, html, W.apply( html, edits ), suggest );
				}
				if ( json === null ) {
					skipped += inside.length;
					suggestions = suggestions.filter( function ( s ) {
						return inside.indexOf( s ) === -1;
					} );
				} else if ( json !== block.json ) {
					extra.push( { start: block.jsonStart, end: block.jsonStart + block.json.length, text: json } );
				}
			} );
		}

		var all = extra;
		suggestions.forEach( function ( s ) {
			all = all.concat( s.edits );
		} );
		all.sort( function ( a, b ) {
			// An insertion comes before a replacement at the same place.
			return a.start - b.start || a.end - b.end;
		} );
		return { suggestions: suggestions, edits: all, skipped: skipped };
	}

	function toBytes( text, edits ) {
		var encoder = new TextEncoder();
		var at = 0;
		var bytes = 0;
		var move = function ( to ) {
			bytes += encoder.encode( text.slice( at, to ) ).length;
			at = to;
			return bytes;
		};
		return edits.map( function ( e ) {
			return [ move( e.start ), move( e.end ), e.text ];
		} );
	}

	var api = { check: check, toBytes: toBytes };

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.SEOfaBulk = api;
	}
} )( typeof window !== 'undefined' ? window : this );
