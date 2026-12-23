/* Run: node tests/js/run.js — unit tests for SEOFa/assets/js/seofa-matcher.js. */
'use strict';

const path = require( 'path' );
const M = require( path.join( __dirname, '../../SEOFa/assets/js/seofa-matcher.js' ) );
const normalizeCases = require( '../fixtures/normalize.json' ).cases;
const matcherCases = require( '../fixtures/matcher.json' ).cases;

let failed = 0;
let total = 0;

function check( ok, label ) {
	total++;
	if ( ! ok ) {
		failed++;
		console.log( 'FAIL', label );
	}
}

for ( const c of normalizeCases ) {
	const got = M.normalize( c.input );
	check( got === c.normalize, `normalize(${ JSON.stringify( c.input ) }) = ${ JSON.stringify( got ) }, want ${ JSON.stringify( c.normalize ) }` );
}

const wholeWord = ( k ) =>
	new RegExp( '(?<![\\p{L}\\p{M}])' + k.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '(?![\\p{L}\\p{M}])', 'u' );

for ( const [ keyphrase, text, expected ] of matcherCases ) {
	const out = M.canonicalize( text, keyphrase );
	const found = text !== '' && wholeWord( keyphrase.trim() ).test( out );
	check( found === expected, `canonicalize(${ JSON.stringify( text ) }, ${ JSON.stringify( keyphrase ) }) = ${ JSON.stringify( out ) }, expected found=${ expected }` );
}

// The original text must never be changed when nothing matches.
check( M.canonicalize( 'متن بی‌ربط', 'ترازو' ) === 'متن بی‌ربط', 'no-match keeps text' );
check( M.canonicalize( null, 'ترازو' ) === null, 'null text passes through' );
check( M.canonicalize( 'ترازو', '' ) === 'ترازو', 'empty keyphrase passes through' );

// Several keyphrases that are variants of each other must not overwrite one another.
const keys = [ 'مهارت های حسابداری', 'مهارت های حسابدار', 'حسابداری شرکتی', 'نرم افزار حسابداری شرکت' ];
for ( const [ text, want ] of [
	[ 'مهارت های حسابداری', 'مهارت های حسابداری' ],
	[ 'مهارت\u200cهای حسابداری و مهارت\u200cهای حسابدار', 'مهارت های حسابداری و مهارت های حسابدار' ],
	[ 'نرم افزار حسابداری شرکتی', 'نرم افزار حسابداری شرکتی' ],
	[ 'نرم افزار حسابداری شرکت\u200cها', 'نرم افزار حسابداری شرکت' ],
] ) {
	const got = M.canonicalizeAll( text, keys );
	check( got === want, `canonicalizeAll(${ JSON.stringify( text ) }) = ${ JSON.stringify( got ) }, want ${ JSON.stringify( want ) }` );
}
check( M.canonicalizeAll( null, keys ) === null, 'canonicalizeAll passes null through' );

// Persian, Arabic and Latin digits are the same number.
for ( const [ text, key, want ] of [
	[ 'فریزر عرض ۱۴۳ کد', 'فریزر عرض 143', 'فریزر عرض 143 کد' ],
	[ 'فریزر عرض 143', 'فریزر عرض ۱۴۳', 'فریزر عرض ۱۴۳' ],
	[ 'فریزر عرض ۱۴۳', 'فریزر عرض 14', 'فریزر عرض ۱۴۳' ],
	[ 'سال ۱۴۰۴', '404', 'سال ۱۴۰۴' ],
] ) {
	check( M.canonicalize( text, key ) === want, `canonicalize digits: ${ text } / ${ key }` );
}
for ( const [ text, key, want ] of [
	[ 'فریزر مونودونتی با عرض ۱۴۳ سانتی', 'فریزر عرض 143', 'فریزر مونودونتی با عرض 143 سانتی' ],
	[ '<img src="a-62.jpg">مدل KR-62', 'مدل KR-۶۲', '<img src="a-62.jpg">مدل KR-۶۲' ],
	[ 'عرض ۱۴۳۰ و ۵۰', 'عرض 143', 'عرض ۱۴۳۰ و ۵۰' ],
	[ 'عرض ۱۴۳', 'فریزر', 'عرض ۱۴۳' ],
] ) {
	check( M.unifyDigits( text, key ) === want, `unifyDigits: ${ text } / ${ key }` );
}
check( M.unifyDigits( null, 'عرض 1' ) === null, 'unifyDigits passes null through' );

// F4 writing checker.
const Wr = require( path.join( __dirname, '../../SEOFa/assets/js/seofa-writing.js' ) );
for ( const [ input, expected ] of require( '../fixtures/writing.json' ).cases ) {
	const got = Wr.fixAll( input );
	check( got === expected, `fixAll(${ JSON.stringify( input ) }) = ${ JSON.stringify( got ) }, want ${ JSON.stringify( expected ) }` );
	if ( input === expected ) {
		const n = Wr.suggest( input ).length;
		check( n === 0, `suggest(${ JSON.stringify( input ) }) gave ${ n } suggestions, want none` );
	}
	// Applying one suggestion at a time, from a fresh check each time, must end in the same text.
	let text = input;
	for ( let i = 0, s; i < 50 && ( s = Wr.suggest( text ) ).length; i++ ) {
		text = Wr.apply( text, s[ 0 ].edits );
	}
	check( text === expected, `one-by-one(${ JSON.stringify( input ) }) = ${ JSON.stringify( text ) }` );
}
const sug = Wr.suggest( 'این کار انجام می شود و تمام' );
check( sug.length === 1 && sug[ 0 ].rule === 'mi' && sug[ 0 ].before.includes( 'می شود' ) && sug[ 0 ].after.includes( 'می\u200cشود' ), 'suggestion has rule, before and after' );

console.log( `${ total - failed }/${ total } passed` );
process.exit( failed ? 1 : 0 );
