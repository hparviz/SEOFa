/**
 * SEOfa — Persian keyphrase matcher.
 *
 * normalize( text ): Arabic → Persian letters, no diacritics/tatweel. Mirrors SEOfa\Normalizer::normalize().
 * canonicalize( text, keyphrase ): rewrites every Persian variant of the keyphrase in a COPY of the
 * text to the keyphrase exactly as typed, so exact-match analysers (Rank Math, Yoast) count it.
 *
 * Variants: ي/ى ↔ ی, ك ↔ ک · ZWNJ / space / nothing inside a word · plural «ها» · ezafe and
 * possessive suffixes · diacritics and tatweel. Word boundaries are kept: «کتاب» ≠ «کتابخانه».
 *
 * Works in browsers and in Node (tests).
 */
( function ( root ) {
	'use strict';

	var ZWNJ = '\u200c';
	var MARKS = /[\u064B-\u0652\u0670\u0640]/g;
	var MARKS_BETWEEN = '[\u064B-\u0652\u0670\u0640]*';
	var YEH = '[یيى]';

	var LETTERS = { 'ي': 'ی', 'ى': 'ی', 'ك': 'ک' };
	var CHAR_CLASS = { 'ی': YEH, 'ي': YEH, 'ى': YEH, 'ک': '[کك]', 'ك': '[کك]' };

	// Optional inflection after each word: plural, then ezafe / possessive. Longest alternatives first.
	var SUFFIX =
		'(?:' + ZWNJ + '?ها)?' +
		'(?:' + ZWNJ + '?(?:' + YEH + YEH + '|ا' + YEH + '|ام|اش|ات|مان|تان|شان|' +
		YEH + 'م|' + YEH + 'ت|' + YEH + 'ش|' + YEH + '|م|ت|ش))?';

	var LETTER_BOUNDARY_BEFORE = '(?<![\\p{L}\\p{M}])';
	var LETTER_BOUNDARY_AFTER = '(?![\\p{L}\\p{M}])';

	var cache = {};

	function normalize( text ) {
		return String( text == null ? '' : text )
			.replace( /[يىك]/g, function ( c ) {
				return LETTERS[ c ];
			} )
			.replace( MARKS, '' );
	}

	function escapeRegExp( s ) {
		return s.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	function wordPattern( word ) {
		return Array.from( word ).map( function ( c ) {
			if ( c === ZWNJ ) {
				// A ZWNJ inside a keyphrase word may be typed as ZWNJ, a space, or nothing.
				return '[' + ZWNJ + '\\s]?';
			}
			return ( CHAR_CLASS[ c ] || escapeRegExp( c ) ) + MARKS_BETWEEN;
		} ).join( '' );
	}

	function buildRegex( keyphrase ) {
		var key = String( keyphrase || '' ).replace( MARKS, '' ).trim();
		if ( ! key ) {
			return null;
		}
		if ( ! cache[ key ] ) {
			var body = key.split( /\s+/ ).map( function ( w ) {
				return wordPattern( w ) + SUFFIX;
			} ).join( '[\\s' + ZWNJ + ']+' );
			cache[ key ] = LETTER_BOUNDARY_BEFORE + body + LETTER_BOUNDARY_AFTER;
		}
		return new RegExp( cache[ key ], 'gu' );
	}

	function canonicalize( text, keyphrase ) {
		if ( ! text || ! keyphrase || typeof text !== 'string' ) {
			return text;
		}
		var re = buildRegex( keyphrase );
		if ( ! re ) {
			return text;
		}
		var target = String( keyphrase ).trim();
		return text.replace( re, function () {
			return target;
		} );
	}

	function hasWhole( text, keyphrase ) {
		return new RegExp( LETTER_BOUNDARY_BEFORE + escapeRegExp( keyphrase ) + LETTER_BOUNDARY_AFTER, 'u' ).test( text );
	}

	/**
	 * Several keyphrases at once. They are often variants of each other («حسابداری شرکتی» and
	 * «حسابداری شرکت»), so a match is left alone when rewriting it to one keyphrase would
	 * remove another keyphrase that is already there exactly.
	 */
	function canonicalizeAll( text, keyphrases ) {
		if ( ! text || typeof text !== 'string' ) {
			return text;
		}
		var keys = ( keyphrases || [] ).map( function ( k ) {
			return String( k || '' ).trim();
		} ).filter( Boolean );
		keys.forEach( function ( target ) {
			var re = buildRegex( target );
			if ( ! re ) {
				return;
			}
			text = text.replace( re, function ( match ) {
				var breaksAnother = keys.some( function ( k ) {
					return k !== target && hasWhole( match, k ) && ! hasWhole( target, k );
				} );
				return breaksAnother ? match : target;
			} );
		} );
		return text;
	}

	var api = {
		normalize: normalize,
		buildRegex: buildRegex,
		canonicalize: canonicalize,
		canonicalizeAll: canonicalizeAll,
	};

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.SEOfaMatcher = api;
	}
} )( typeof window !== 'undefined' ? window : this );
