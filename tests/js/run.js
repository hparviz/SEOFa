/* Run: node tests/js/run.js — unit tests for SEOFa/assets/js. */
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

// Internal links: where a text can link to another page.
{
	const L = require( path.join( __dirname, '../../SEOFa/assets/js/seofa-links.js' ) );
	const z = '\u200c';
	const home = 'https://example.com/';
	const T = ( id, title, phrases = [], more = {} ) => Object.assign( { id, title, phrases, url: `${ home }p${ id }/` }, more );
	const scale = T( 1, 'خرید ترازوی دیجیتال', [ 'ترازو دیجیتال' ] );
	const place = ( html, targets = [ scale ], own ) => L.find( html, targets, own ).map( ( f ) => f.text ).join( '|' );
	for ( const [ name, html, want ] of [
		[ 'plain text', 'یک ترازو دیجیتال خوب', 'ترازو دیجیتال' ],
		[ 'another form of the words', `انواع ترازو${ z }های ديجيتال را ببینید`, `ترازو${ z }های ديجيتال` ],
		[ 'only whole words', 'ترازوسازی دیجیتال', '' ],
		[ 'not in a link', '<p><a href="/x">ترازو دیجیتال</a></p>', '' ],
		[ 'after a link', '<p><a href="/x">این</a> ترازو دیجیتال</p>', 'ترازو دیجیتال' ],
		[ 'not in a heading, but in the text after it', '<h2>ترازو دیجیتال</h2><p>این ترازو دیجیتالی است</p>', 'ترازو دیجیتالی' ],
		[ 'not in an attribute', '<img alt="ترازو دیجیتال > خوب" src="a.png">', '' ],
		[ 'not over a tag', 'ترازو <b>دیجیتال</b>', '' ],
		[ 'not in a comment', '<!-- ترازو دیجیتال -->', '' ],
		[ 'not in the settings of a shortcode', '[box title="ترازو دیجیتال"]', '' ],
		[ 'not in an unknown shortcode', '[button]ترازو دیجیتال[/button] متن', '' ],
		[ 'in the text of a page builder', '[vc_row][vc_column_text css="a]b"]ترازو دیجیتال[/vc_column_text][/vc_row]', 'ترازو دیجیتال' ],
		[ 'in a paragraph block', '<!-- wp:group {"tagName":"div"} -->\n<div><!-- wp:paragraph -->\n<p>ترازو دیجیتال</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:group -->', 'ترازو دیجیتال' ],
		[ 'not in a block that may not hold links', '<!-- wp:rank-math/faq-block {"questions":[{"content":"ترازو دیجیتال"}]} -->\n<div>ترازو دیجیتال</div>\n<!-- /wp:rank-math/faq-block -->', '' ],
		[ 'after a block without content', '<!-- wp:latest-posts /-->\n<!-- wp:paragraph -->\n<p>ترازو دیجیتال</p>\n<!-- /wp:paragraph -->', 'ترازو دیجیتال' ],
	] ) {
		const got = place( html );
		check( got === want, `links, ${ name }: ${ got }` );
	}
	const text = 'کفش ورزشی مردانه بخرید';
	check( place( text, [ T( 2, 'x', [ 'کفش ورزشی' ] ), T( 3, 'x', [ 'کفش ورزشی مردانه' ] ) ] ) === 'کفش ورزشی مردانه', 'links, the longest phrase wins' );
	check( place( text, [ T( 2, 'x', [ 'کفش ورزشی' ] ) ], T( 9, 'x', [ 'كفش ورزشي' ] ) ) === '', 'links, a page does not link its own subject to another page' );
	check( place( text, [ T( 2, 'کفش' ) ] ) === '' && place( text, [ T( 't2', 'کفش' ) ] ) === 'کفش', 'links, one word is enough for a category, not for a title' );
	const rings = [ 1, 2, 3, 4 ].map( ( n ) => T( n + 10, `انگشتر نقره مدل ${ n }`, [ 'انگشتر نقره' ], { product: true } ) );
	check( place( 'یک انگشتر نقره زیبا', rings ) === '' && place( 'یک انگشتر نقره زیبا', rings.slice( 0, 3 ).map( ( t ) => T( t.id, t.title, t.phrases, { product: true } ) ) ) === 'انگشتر نقره', 'links, a keyphrase in the names of many products leads to none of them' );
	check( place( 'یک انگشتر نقره زیبا', rings.concat( T( 't5', 'انگشتر نقره' ) ) ) === 'انگشتر نقره', 'links, but to their category' );
	check( place( 'یک انگشتر نقره زیبا', rings.map( ( t ) => T( t.id, t.title, t.phrases ) ) ) === 'انگشتر نقره', 'links, articles on one subject still have a main page' );
	check( place( 'با سایر زیورآلات', [ T( 't6', 'سایر' ) ] ) === '' && place( 'دوره‌های آموزشی ما', [ T( 't7', 'آموزشی' ) ] ) === '' && place( 'آموزش موسیقی', [ T( 't8', 'موسیقی' ) ] ) === 'موسیقی', 'links, not to the categories «سایر» and «آموزشی»' );
	check( place( 'یک تست ساده', [ T( 2, 'خرید میز', [ 'تست' ] ) ] ) === '' && place( 'یک میز ساده', [ T( 2, 'خرید میز', [ 'میز' ] ) ] ) === 'میز', 'links, a keyphrase of one word must be in the title' );
	const pair = [ T( 2, 'x', [ 'کفش ورزشی' ] ), T( 3, 'x', [ 'کفش ورزشی مردانه' ] ) ];
	check( L.find( text, pair, null, { 3: true } ).length === 0 && L.find( text, pair, pair[ 1 ] ).length === 0, 'links, not inside the longer phrase of a page that is linked, or of the page itself' );
	const second = L.find( `${ text } و کفش ورزشی زنانه`, pair, null, { 3: true } );
	check( second.length === 1 && second[ 0 ].target === pair[ 0 ] && second[ 0 ].start > text.length, 'links, the next place when the first is inside a longer phrase' );
	check( L.find( text, [ T( 4, 'x', [ 'کفش ورزشی' ] ), pair[ 0 ] ], null, { 2: true } ).length === 0, 'links, not to a second page with the keyphrase of a linked one' );
	check( place( `${ text }. ${ text }`, pair ) === 'کفش ورزشی مردانه', 'links, once for a target' );
	check( place( text, [ T( 2, 'x', [ 'کفش ورزشی' ], { skip: true } ) ] ) === '', 'links, not to a page kept out of Google' );
	check( place( 'مدل ۱۴۳ رسید', [ T( 2, 'x', [ '143' ] ) ] ) === '', 'links, a number alone is not a phrase' );
	check( place( 'فرش عرض ۱۴۳ سانت', [ T( 2, 'x', [ 'عرض 143' ] ) ] ) === 'عرض ۱۴۳', 'links, digits of any kind' );
	const f = L.find( '<p>برای خانه یک ترازو دیجیتال خوب &amp; ارزان</p>', [ T( 2, 'x', [ 'ترازو دیجیتال' ], { url: home + '?a=1&b=2' } ) ] )[ 0 ];
	check( f.before.trim() === 'برای خانه یک' && f.after.trim() === 'خوب & ارزان', `links, text around: ${ f.before }/${ f.after }` );
	const g = L.find( '<h2>تیتر</h2><p>یک <b>عدد</b> ترازو دیجیتال بخر</p><p>بعدی</p>', [ T( 2, 'x', [ 'ترازو دیجیتال' ] ) ] )[ 0 ];
	check( g.before.trim().replace( /\s+/g, ' ' ) === 'یک عدد' && g.after.trim() === 'بخر', `links, only the paragraph around: ${ g.before }/${ g.after }` );
	const h = L.find( 'الف '.repeat( 40 ) + 'ترازو دیجیتال' + ' ب'.repeat( 60 ), [ T( 2, 'x', [ 'ترازو دیجیتال' ] ) ] )[ 0 ];
	check( h.before.length < 60 && h.after.length < 60 && /^الف/.test( h.before ) && /…$/.test( h.after ), `links, short text around: ${ h.before }/${ h.after }` );
	check( L.add( 'یک ترازو دیجیتال', { target: { url: home + '?a=1&b="' }, start: 3, end: 16 } ) === `یک <a href="${ home }?a=1&amp;b=&quot;">ترازو دیجیتال</a>`, 'links, added' );

	const persian = L.key( home + '%DA%A9%D8%AA%D8%A7%D8%A8/', home );
	for ( const url of [ '/کتاب', 'http://www.example.com/کتاب/#a', home + 'کتاب/?utm_source=x', '//example.com/%da%a9%d8%aa%d8%a7%d8%a8' ] ) {
		check( L.key( url, home ) === persian, `links, same page: ${ url }` );
	}
	check( [ '#a', '', 'mailto:a@b.c', 'tel:021', 'http://' ].every( ( u ) => L.key( u, home ) === '' ), 'links, not a page' );
	check( L.key( home + '?p=1', home ) !== L.key( home + '?p=2', home ) && L.key( 'https://example.com/b/?p=1', 'https://example.com/b' ) !== L.key( 'https://example.com/b/?p=2', 'https://example.com/b' ), 'links, plain permalinks differ' );
	check( L.hrefs( `<a class="x" href='/a'>x</a><a href="/b">y</a><!-- wp:navigation-link {"url":"https:\\/\\/example.com\\/c?a=1\\u0026b=2"} /--><p data-href="/d">` ).join() === '/a,/b,https://example.com/c?a=1&b=2', 'links, addresses in a text' );
	const map = L.index( [ T( 1, 'a' ), T( 't1', 'b', [], { url: home + 'cat/' } ) ], home );
	check( Object.keys( L.linked( [ '/p1', '/cat/', '/zzz' ], map, home ) ).sort().join() === '1,t1' && L.linked( [ '/?p=1' ], map, home )[ 1 ], 'links, targets of addresses' );
	const moved = L.index( [ T( 1, 'a', [] ) ], 'https://example.com/' );
	const old = Object.keys( moved )[ 0 ].replace( 'example.com', '' );
	check( [ 'https://example.ir', 'http://www.example.ir', 'https://example.co.ir' ].every( ( h ) => L.linked( [ h + old ], moved, 'https://example.com/' )[ 1 ] ), 'links, the old address of the site' );
	check( [ 'https://other.ir' + old, 'https://blog.example.com' + old, 'https://example.ir/zzz' ].every( ( u ) => ! L.linked( [ u ], moved, 'https://example.com/' )[ 1 ] ), 'links, not another site' );

	const many = Array.from( { length: 9 }, ( _, i ) => T( 100 + i, 'x', [ `عبارت شماره ${ i }` ] ) );
	const pages = Array.from( { length: 8 }, ( _, i ) => ( { id: i, links: i ? { 100: true } : { 0: true }, found: many.map( ( target ) => ( { target } ) ) } ) );
	const plan = L.plan( pages );
	const per = ( of ) => Math.max( ...Object.values( plan.list.reduce( ( n, s ) => ( n[ of( s ) ] = ( n[ of( s ) ] || 0 ) + 1, n ), {} ) ) );
	check( plan.inbound[ 100 ] === 7 && ! plan.inbound[ 0 ], 'links, a link to itself does not count' );
	check( per( ( s ) => s.page.id ) === 3 && per( ( s ) => s.place.target.id ) <= 5 && plan.list.length === 24, 'links, only a few for a page and a target' );
	check( plan.list[ 0 ].place.target.id === 101, 'links, a target without links first' );

	// A large site must not freeze the browser: 100 long pages, 3000 targets.
	const words = 'کتاب خانه ترازو دیجیتال گل باغ شهر خرید فروش بهترین قیمت کفش ورزشی مردانه زنانه ساعت دیوار میز چوب آهن'.split( ' ' );
	const big = Array.from( { length: 3000 }, ( _, i ) => T( 1000 + i, 'x', [ [ words[ i % 20 ], words[ ( i * 7 + 3 ) % 20 ], words[ ( i * 13 + 5 ) % 20 ] + i ].join( ' ' ) ] ) );
	const long = Array.from( { length: 1500 }, ( _, i ) => words[ ( i * i + 3 ) % 20 ] ).join( ' ' );
	const began = Date.now();
	for ( let i = 0; i < 100; i++ ) {
		L.find( long + i, big );
	}
	const took = Date.now() - began;
	check( took < 5000, `links, 100 pages and 3000 targets took ${ took } ms` );
	console.log( `links: 100 pages, 3000 targets: ${ took } ms` );
}

console.log( `${ total - failed }/${ total } passed` );
process.exit( failed ? 1 : 0 );
