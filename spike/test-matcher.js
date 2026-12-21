/* Run: node spike/test-matcher.js — unit tests for the spike matcher. */
global.window = global;
require( './seofa-spike/assets/seofa-matcher.js' );
const M = window.SEOfaMatcher;

// [keyphrase, text, should the keyphrase be found after canonicalize?]
const cases = [
	[ 'ترازو دیجیتال', 'ترازو دیجیتال خوب', true ],
	[ 'ترازو دیجیتال', 'ترازو ديجيتال خوب', true ], // Arabic yeh in text.
	[ 'ترازو دیجیتال', 'خرید ترازوهای دیجیتال', true ], // Plural + ezafe.
	[ 'ترازو دیجیتال', 'انتخاب ترازوی دیجیتال مناسب', true ], // Ezafe after و.
	[ 'ترازو دیجیتال', 'ترازوهایی دیجیتال', true ],
	[ 'ترازو دیجیتال', 'ترازو دیجیتالش', true ], // Possessive after consonant.
	[ 'لپ‌تاپ استوک', 'لپ تاپ استوک', true ], // ZWNJ vs space.
	[ 'لپ‌تاپ استوک', 'لپتاپ استوک', true ], // ZWNJ vs joined.
	[ 'ترازو ديجيتال', 'ترازو دیجیتال', true ], // Arabic yeh in keyphrase.
	[ 'کتاب', 'كِتاب', true ], // Arabic kaf + kasra.
	[ 'ترازو', 'ترازوها و ترازویش', true ],
	[ 'کتاب', 'کتابخانه', false ], // Compound word must not match.
	[ 'ترازو دیجیتال', 'ترازو و دیجیتال', false ], // Words separated by another word.
	[ 'دیجیتال', 'دیجیتالیزه', false ],
];

const wholeWord = ( k ) =>
	new RegExp( '(?<![\\p{L}\\p{M}])' + k.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '(?![\\p{L}\\p{M}])', 'u' );

let ok = 0;
for ( const [ k, t, expected ] of cases ) {
	const out = M.canonicalize( t, k );
	const found = wholeWord( k.trim() ).test( out );
	const pass = found === expected;
	ok += pass;
	console.log( pass ? 'PASS' : 'FAIL', JSON.stringify( k ), '|', t, '=>', out );
}
console.log( `${ ok }/${ cases.length }` );
process.exit( ok === cases.length ? 0 : 1 );
