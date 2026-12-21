/**
 * SEOfa spike — Persian keyphrase matcher.
 *
 * canonicalize( text, keyphrase ) rewrites every Persian variant of the keyphrase
 * in a COPY of the text to the keyphrase exactly as the user typed it, so that
 * Rank Math / Yoast (which only do exact matching) count it.
 *
 * Variants handled:
 *  - Arabic yeh/kaf/alef maksura vs Persian (ي ى / ك)
 *  - ZWNJ inside a word vs space vs nothing (لپ‌تاپ / لپ تاپ / لپتاپ)
 *  - Plural «ها» and ezafe / possessive suffixes (ترازوهای، ترازوی، ترازویش ...)
 *  - Arabic diacritics (harakat) and tatweel
 */
( function ( global ) {
	'use strict';

	var ZWNJ = '\u200c';
	var HARAKAT = '[\u064B-\u0652\u0670\u0640]*'; // Diacritics + tatweel allowed between letters.

	var CHAR_CLASS = {
		'ی': '[یيى]',
		'ي': '[یيى]',
		'ى': '[یيى]',
		'ک': '[کك]',
		'ك': '[کك]',
	};

	// Optional inflection after each word. Order matters: longest first.
	var YEH = '[یيى]';
	var SUFFIX =
		'(?:' + ZWNJ + '?ها)?' +
		'(?:' + ZWNJ + '?(?:' + YEH + YEH + '|ا' + YEH + '|ام|اش|ات|مان|تان|شان|' + YEH + 'م|' + YEH + 'ت|' + YEH + 'ش|' + YEH + '|م|ت|ش))?';

	function escapeRegExp( s ) {
		return s.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
	}

	function stripMarks( s ) {
		return s.replace( /[\u064B-\u0652\u0670\u0640]/g, '' );
	}

	function wordPattern( word ) {
		var out = [];
		var chars = Array.from( word );
		for ( var i = 0; i < chars.length; i++ ) {
			var c = chars[ i ];
			if ( c === ZWNJ ) {
				// A ZWNJ inside the keyphrase word may be written as ZWNJ, a space, or nothing.
				out.push( '[' + ZWNJ + '\\s]?' );
				continue;
			}
			out.push( ( CHAR_CLASS[ c ] || escapeRegExp( c ) ) + HARAKAT );
		}
		return out.join( '' );
	}

	function buildRegex( keyphrase ) {
		var words = stripMarks( keyphrase ).trim().split( /\s+/ ).filter( Boolean );
		if ( ! words.length ) {
			return null;
		}
		var body = words.map( function ( w ) {
			return wordPattern( w ) + SUFFIX;
		} ).join( '[\\s' + ZWNJ + ']+' );

		// Not preceded / followed by another letter (ZWNJ counts as a boundary).
		return new RegExp( '(?<![\\p{L}\\p{M}])' + body + '(?![\\p{L}\\p{M}])', 'gu' );
	}

	function canonicalize( text, keyphrase ) {
		if ( ! text || ! keyphrase ) {
			return text;
		}
		var re = buildRegex( keyphrase );
		if ( ! re ) {
			return text;
		}
		var target = keyphrase.trim();
		return text.replace( re, function () {
			return target;
		} );
	}

	function canonicalizeAll( text, keyphrases ) {
		( keyphrases || [] ).forEach( function ( k ) {
			text = canonicalize( text, k );
		} );
		return text;
	}

	global.SEOfaMatcher = {
		buildRegex: buildRegex,
		canonicalize: canonicalize,
		canonicalizeAll: canonicalizeAll,
	};
} )( window );
