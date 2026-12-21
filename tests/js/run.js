/* Run: node tests/js/run.js — unit tests for seofa/SEOFa/assets/js/seofa-matcher.js. */
'use strict';

const path = require( 'path' );
const M = require( path.join( __dirname, '../../seofa/SEOFa/assets/js/seofa-matcher.js' ) );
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

console.log( `${ total - failed }/${ total } passed` );
process.exit( failed ? 1 : 0 );
