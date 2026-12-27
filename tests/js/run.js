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

// Rank Math's URL gets the same letter map as its keyword. The map is read from the PHP that sends it.
{
	const vm = require( 'vm' );
	const fs = require( 'fs' );
	const read = ( f ) => fs.readFileSync( path.join( __dirname, '../../SEOFa', f ), 'utf8' );
	const letter = '[\\u0600-\\u06FF]';
	const php = read( 'includes/class-editor-analysis.php' );
	const parts = php.match( /implode\([\s\S]*?array\(([\s\S]*?)\n\t\t\t\)/ )[ 1 ]
		.split( '\n' ).map( ( l ) => l.trim().replace( /,$/, '' ) ).filter( Boolean )
		.map( ( l ) => l.replace( /' \. \$letter \. '/g, letter ).replace( /^'|'$/g, '' ) );
	check( parts.length === 4, 'the letter map has 4 parts' );
	const map = { 'ی': '[\\u064A\\u0649]', 'ک': '[\\u0643]', '': parts.join( '|' ) };
	const mapped = ( s ) => Object.keys( map ).reduce( ( t, to ) => t.replace( new RegExp( map[ to ], 'g' ), to ), s );
	const urlFor = ( keyword, url ) => {
		const Paper = function () {};
		Paper.prototype.setUrl = function ( u ) {
			this.url = u;
		};
		const window = {
			SEOfaMatcher: M,
			rankMath: { assessor: { diacritics: map } },
			rankMathAnalyzer: { Paper },
			wp: { data: { select: () => ( { getKeywords: () => keyword } ), dispatch: () => null } },
		};
		vm.runInNewContext( read( 'assets/js/seofa-editor-analysis.js' ), { window, wp: window.wp, setInterval: () => 0, clearInterval: () => 0 } );
		const paper = new Paper();
		paper.setUrl( url );
		return paper.url;
	};
	for ( const [ keyword, slug, found ] of [
		[ 'بهترین میوه برای آلودگی هوا', 'انتخاب-بهترین-میوه-برای-آلودگی-هوا', true ],
		[ 'مراقبتهای ویژه ای سی یو', 'مراقبتهای-ویژه-ای-سی-یو', true ],
		[ 'مراقبت\u200cهای بعد از عمل', 'مراقبتهای-بعد-از-عمل', true ],
		[ 'ترازو دیجیتال', 'ترازوهای-دیجیتال', true ],
		[ 'ترازو دیجیتال', 'وزنه-دیجیتال', false ],
		[ 'حرکت توسعه\u200cای گل\u200cگهر', 'حرکت-توسعهای-گلگهر', true ],
		[ 'توسعه\u200cای', 'توسعهای', true ],
	] ) {
		const url = urlFor( keyword, 'https://x.test/' + slug + '/' );
		check( url.includes( mapped( keyword ).replace( / /g, '-' ) ) === found, `URL ${ url } has «${ keyword }»: want ${ found }` );
	}
	check( urlFor( 'آجر', 'https://x.test/red-brick/' ) === 'https://x.test/red-brick/', 'a Latin URL is unchanged' );
}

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
check( sug[ 0 ].phrase === 'می شود' && sug[ 0 ].fixed === 'می\u200cشود', 'suggestion has the words it touches' );
for ( const [ text, sure ] of [
	[ 'می شود', true ], [ 'مي خوانم', true ], [ 'نمی توانند', true ], [ 'میشود', true ], [ 'می گلدان', false ], [ 'می کندش', false ], [ 'می بازار', false ],
	[ 'کتاب ها', true ], [ 'كتاب', true ], [ 'حرفه ای', true ], [ 'رفته اند', true ], [ 'گفته ام', false ],
	[ 'سلام ، خوب', true ], [ 'سلام ،خوب', true ], [ 'سلام،خوب', true ], [ 'تمام شد .بعد', false ], [ 'رفت.آمد', false ],
	[ '"سلام" گفت', true ], [ 'لوله 2" و 3" خوب', false ],
] ) {
	const all = Wr.suggest( text );
	check( all.length > 0 && all.every( ( s ) => s.sure ) === sure, `${ text }: want ${ sure ? 'sure' : 'a look' }, got ${ JSON.stringify( all.map( ( s ) => [ s.phrase, s.sure ] ) ) }` );
}
Wr.configure( { rules: { plural: false }, ignore: [ 'مي شود' ] } );
check( Wr.fixAll( 'کتاب ها می شود و می رود' ) === 'کتاب ها می شود و می\u200cرود', 'configure: a rule turned off and an ignored phrase' );
Wr.configure( { ignore: [ 'تیم ها' ] } );
check( Wr.fixAll( 'تیم ها، تیم های خوب و کتاب ها' ) === 'تیم ها، تیم\u200cهای خوب و کتاب\u200cها', 'an ignored phrase is matched as whole words' );
check( Wr.fixAll( 'تيم ها' ) === 'تیم ها', 'Arabic letters are corrected inside an ignored phrase' );
Wr.configure( { ignore: [ 'علي' ] } );
check( Wr.fixAll( 'علي و كتاب' ) === 'علي و کتاب', 'an ignored Arabic spelling stays' );
Wr.configure( {} );

// Site check: the same corrections on a stored post, with the block comments.
const Bulk = require( path.join( __dirname, '../../SEOFa/assets/js/seofa-bulk.js' ) );
const bulkFix = ( t ) => Wr.apply( t, Bulk.check( t ).edits );
{
	const faq = ( t, c, ct = c ) => `<!-- wp:rank-math/faq-block {"questions":[{"id":"q1","title":"${ t }","content":"${ c }","visible":true}]} -->\n<div class="x"><h3>${ t }</h3><div>${ ct }</div></div>\n<!-- /wp:rank-math/faq-block -->`;
	const z = '\u200c';
	for ( const [ name, input, want ] of [
		[ 'plain blocks', '<!-- wp:heading {"level":3} -->\n<h3>کتاب ها</h3>\n<!-- /wp:heading -->', `<!-- wp:heading {"level":3} -->\n<h3>کتاب${ z }ها</h3>\n<!-- /wp:heading -->` ],
		[ 'FAQ in both places', faq( 'چرا می شود؟', 'كتاب ها\\u003cbr\\u003eخوب', 'كتاب ها<br>خوب' ), faq( `چرا می${ z }شود؟`, `کتاب${ z }ها\\u003cbr\\u003eخوب`, `کتاب${ z }ها<br>خوب` ) ],
		[ 'FAQ with a quotation', faq( 'چیست', 'یک \\u0022کتاب\\u0022 خوب', 'یک "کتاب" خوب' ), faq( 'چیست', 'یک «کتاب» خوب' ) ],
		[ 'FAQ whose HTML differs is left alone', faq( 'چیست', 'کتاب ها', 'دفتر ها' ), faq( 'چیست', 'کتاب ها', 'دفتر ها' ) ],
		[ 'unknown block with its text in the comment is left alone', '<!-- wp:x/card {"text":"کتاب ها"} -->\n<p>کتاب ها</p>\n<!-- /wp:x/card -->', '<!-- wp:x/card {"text":"کتاب ها"} -->\n<p>کتاب ها</p>\n<!-- /wp:x/card -->' ],
		[ 'the name of a group does not matter', '<!-- wp:group {"metadata":{"name":"بخش ها"}} -->\n<div><p>کتاب ها</p></div>\n<!-- /wp:group -->', `<!-- wp:group {"metadata":{"name":"بخش ها"}} -->\n<div><p>کتاب${ z }ها</p></div>\n<!-- /wp:group -->` ],
		[ 'a dynamic block without HTML is left alone', '<!-- wp:x/latest {"heading":"تازه ها"} /-->\n<!-- wp:paragraph -->\n<p>می شود</p>\n<!-- /wp:paragraph -->', `<!-- wp:x/latest {"heading":"تازه ها"} /-->\n<!-- wp:paragraph -->\n<p>می${ z }شود</p>\n<!-- /wp:paragraph -->` ],
	] ) {
		const got = bulkFix( input );
		check( got === want, `bulk, ${ name }: ${ got }` );
	}
	check( Bulk.check( faq( 'چیست', 'کتاب ها', 'دفتر ها' ) ).skipped === 1, 'bulk counts what is left for the editor' );
	const text = '😀 كتاب ها "خوب" مي شود';
	const bytes = Bulk.toBytes( text, Bulk.check( text ).edits );
	const raw = Buffer.from( text );
	let out = Buffer.alloc( 0 );
	let at = 0;
	for ( const [ from, to, t ] of bytes ) {
		out = Buffer.concat( [ out, raw.subarray( at, from ), Buffer.from( t ) ] );
		at = to;
	}
	check( Buffer.concat( [ out, raw.subarray( at ) ] ).toString() === Wr.fixAll( text ), 'edits in bytes give the same text' );
}

console.log( `${ total - failed }/${ total } passed` );
process.exit( failed ? 1 : 0 );
