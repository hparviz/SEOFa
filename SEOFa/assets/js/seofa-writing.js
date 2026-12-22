/**
 * SEOfa — Persian writing checker (F4).
 *
 * suggest( html ): finds common Persian writing mistakes in the text of an HTML fragment (the
 * content of one block) and returns suggestions. Tags, attributes, shortcodes and
 * <code>/<pre>/<kbd>/<samp> are never touched. Nothing is changed until the user applies a suggestion.
 *
 * Rules:
 *   mi       «می شود» → «می‌شود»          ZWNJ after the verb prefix می/نمی
 *   plural   «کتاب ها» → «کتاب‌ها»        ZWNJ before ها/های/… and ترین
 *   letters  «كتاب» → «کتاب»               Arabic ي/ى/ك → Persian ی/ک
 *   punct    «سلام ،» → «سلام،»            no space before Persian punctuation; a space after it
 *   quotes   "سلام" → «سلام»               Persian quotation marks
 *
 * Each suggestion: { id, rule, edits: [ { start, end, text } ], before, after }. Offsets are
 * positions in the html string given to suggest(). apply( html, edits ) applies edits.
 *
 * Works in browsers and in Node (tests).
 */
( function ( root ) {
	'use strict';

	var ZWNJ = '\u200c';
	// Letters of a Persian/Arabic word, and the marks that may sit on them.
	var L = '\\u0621-\\u063A\\u0641-\\u064A\\u066E-\\u06D3\\u06D5\\u06FA-\\u06FC\\u06FF';
	var W = L + '\\u064B-\\u0652\\u0670\\u0640';
	var PLURAL = 'ها(?:یی|ی|یم|یت|یش|یمان|یتان|یشان|م|ت|ش|مان|تان|شان)?|ترین(?:ها|ی)?';

	var RULES = [
		{
			rule: 'mi',
			// The space after a standalone «می»/«نمی» that is followed by a word.
			re: new RegExp( '(?<![' + W + ZWNJ + '])ن?می( )(?=[' + L + ']{2})', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at + m[ 0 ].length - 1, end: at + m[ 0 ].length, text: ZWNJ } ];
			},
		},
		{
			rule: 'plural',
			// The word before is not itself «ها» (the interjection «ها ها»).
			re: new RegExp( '(?<=[' + W + ']{2})(?<![^' + W + ']ها|^ها) (?=(?:' + PLURAL + ')(?![' + W + ZWNJ + ']))', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + 1, text: ZWNJ } ];
			},
		},
		{
			rule: 'letters',
			re: new RegExp( '[' + W + ZWNJ + ']*[يىك][' + W + ZWNJ + ']*', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: m[ 0 ].replace( /[يى]/g, 'ی' ).replace( /ك/g, 'ک' ) } ];
			},
		},
		{
			rule: 'punct',
			// Spaces between a word and the punctuation mark that follows it.
			re: new RegExp( '(?<=[' + W + '»)])[ \\u00a0]+(?=[،؛؟!.:](?![.\\d]))', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: '' } ];
			},
		},
		{
			rule: 'punct',
			// A missing space after «،», «؛», «؟», «!» or «.» between two Persian words.
			re: new RegExp( '(?<=[' + W + '][،؛؟!.])(?=[' + L + '])', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at, text: ' ' } ];
			},
		},
	];

	var QUOTES = new RegExp( '"([^"]*)"|“([^“”]*)”', 'g' );
	var HAS_LETTER = new RegExp( '[' + L + ']' );
	var SKIP_TAGS = /^<(\/?)(code|pre|kbd|samp|script|style)\b/i;

	/**
	 * Text runs of an HTML fragment: [ { start, text } ], outside tags and outside code.
	 */
	function textRuns( html ) {
		var runs = [];
		// Tags and shortcodes ([gallery ids="1"], [/button]) are not text.
		var parts = String( html ).split( /(<[^>]*>|\[\/?[A-Za-z_][\w-]*(?:\s[^\]]*)?\])/ );
		var at = 0;
		var skip = 0;
		parts.forEach( function ( part ) {
			if ( /^\[\/?[A-Za-z_]/.test( part ) && part.charAt( part.length - 1 ) === ']' ) {
				// A shortcode: leave it alone.
			} else if ( part.charAt( 0 ) === '<' && part.charAt( part.length - 1 ) === '>' ) {
				var tag = SKIP_TAGS.exec( part );
				if ( tag && ! /\/>$/.test( part ) ) {
					skip = Math.max( 0, skip + ( tag[ 1 ] ? -1 : 1 ) );
				}
			} else if ( part && ! skip ) {
				runs.push( { start: at, text: part } );
			}
			at += part.length;
		} );
		return runs;
	}

	function apply( text, edits ) {
		var out = String( text );
		edits
			.slice()
			.sort( function ( a, b ) {
				// At the same position, replace before inserting, so the insertion lands in front.
				return b.start - a.start || b.end - a.end;
			} )
			.forEach( function ( e ) {
				out = out.slice( 0, e.start ) + e.text + out.slice( e.end );
			} );
		return out;
	}

	function runSuggestions( run ) {
		var found = [];
		var text = run.text;

		RULES.forEach( function ( r ) {
			r.re.lastIndex = 0;
			var m;
			while ( ( m = r.re.exec( text ) ) ) {
				found.push( { rule: r.rule, edits: r.edit( m, m.index ) } );
				if ( m[ 0 ] === '' ) {
					r.re.lastIndex++;
				}
			}
		} );

		QUOTES.lastIndex = 0;
		var q;
		while ( ( q = QUOTES.exec( text ) ) ) {
			var inner = q[ 1 ] !== undefined ? q[ 1 ] : q[ 2 ];
			if ( HAS_LETTER.test( inner ) && inner.indexOf( '\n' ) === -1 ) {
				var close = q.index + q[ 0 ].length - 1;
				found.push( {
					rule: 'quotes',
					edits: [
						{ start: q.index, end: q.index + 1, text: '«' },
						{ start: close, end: close + 1, text: '»' },
					],
				} );
			}
		}

		// Two rules can want the same space («می ها»): keep the first.
		var taken = {};
		found = found.filter( function ( s ) {
			var key = s.edits[ 0 ].start + ':' + s.edits[ 0 ].end;
			if ( taken[ key ] ) {
				return false;
			}
			taken[ key ] = true;
			return true;
		} );

		return found.map( function ( s ) {
			var first = s.edits[ 0 ].start;
			var last = s.edits[ s.edits.length - 1 ].end;
			var from = Math.max( 0, text.lastIndexOf( ' ', Math.max( 0, first - 12 ) ) + 1 );
			var to = text.indexOf( ' ', Math.min( text.length, last + 12 ) );
			to = to === -1 ? text.length : to;
			var local = s.edits.map( function ( e ) {
				return { start: e.start - from, end: e.end - from, text: e.text };
			} );
			var before = text.slice( from, to );
			return {
				id: s.rule + ':' + ( run.start + first ),
				rule: s.rule,
				edits: s.edits.map( function ( e ) {
					return { start: run.start + e.start, end: run.start + e.end, text: e.text };
				} ),
				before: before,
				after: apply( before, local ),
			};
		} );
	}

	function suggest( html ) {
		if ( html == null || html === '' ) {
			return [];
		}
		var all = [];
		textRuns( html ).forEach( function ( run ) {
			all = all.concat( runSuggestions( run ) );
		} );
		return all.sort( function ( a, b ) {
			return a.edits[ 0 ].start - b.edits[ 0 ].start;
		} );
	}

	/**
	 * Applies every suggestion. Edits never overlap, so they can all be applied at once.
	 */
	function fixAll( html ) {
		var edits = [];
		suggest( html ).forEach( function ( s ) {
			edits = edits.concat( s.edits );
		} );
		return apply( html, edits );
	}

	var api = { suggest: suggest, apply: apply, fixAll: fixAll };

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.SEOfaWriting = api;
	}
} )( typeof window !== 'undefined' ? window : this );
