/**
 * SEOfa — Persian writing checker (F4).
 *
 * suggest( html ): finds common Persian writing mistakes in the text of an HTML fragment (the
 * content of one block) and returns suggestions. Tags, attributes, shortcodes and
 * <code>/<pre>/<kbd>/<samp> are never touched, nor are spreadsheet formulas. Nothing is changed until the user applies a suggestion.
 *
 * Rules:
 *   mi       «می شود» → «می‌شود»          ZWNJ after the verb prefix می/نمی
 *            «می‌ شود», «میشود» → «می‌شود»
 *   plural   «کتاب ها» → «کتاب‌ها»        ZWNJ before ها/های/… and ترین
 *            «راهها», «کتابهای»           the same where it is joined
 *   suffix   «حرفه ای» → «حرفه‌ای»        ZWNJ before ای/ی after ه, and before تر
 *            «کرده اند» → «کرده‌اند»      and before ام/ایم/اید/اند after ه
 *   letters  «كتاب» → «کتاب»               Arabic ي/ى/ك → Persian ی/ک
 *            «ﮐﺘﺎﺏ» → «کتاب»               shapes of letters, from a text copied out of a PDF
 *   punct    «سلام ،» → «سلام،»            no space before Persian punctuation; a space after it
 *   quotes   "سلام" → «سلام»               Persian quotation marks
 *
 * Each suggestion: { id, rule, sure, edits: [ { start, end, text } ], before, after, phrase, fixed }. Offsets
 * are positions in the html string given to suggest(). apply( html, edits ) applies edits. phrase is
 * the words the edit touches («تیرآهن ها») and fixed is the same words after the edit. sure is false for a
 * correction that depends on the meaning, so that a person should look at it («می گلدان», quotation marks).
 *
 * configure( { rules: { mi: false }, ignore: [ 'بلوتوث ها' ] } ) turns rules off and leaves phrases
 * alone. In the browser it is read from window.seofaWritingConfig (SEOfa → Settings).
 *
 * Works in browsers and in Node (tests).
 */
( function ( root ) {
	'use strict';

	var ZWNJ = '\u200c';
	// Letters of a Persian/Arabic word, and the marks that may sit on them.
	var L = '\\u0621-\\u063A\\u0641-\\u064A\\u066E-\\u06D3\\u06D5\\u06FA-\\u06FC\\u06FF\\uFEF5-\\uFEFC';
	var W = L + '\\u064B-\\u0652\\u0670\\u0640';
	// The shapes of the letters, one character for each: Unicode has them for old files, and a text copied
	// out of a PDF is often made of them. It looks right, but no search finds it.
	var SHAPES = '\uFB56-\uFB59\uFB7A-\uFB7D\uFB8A\uFB8B\uFB8E-\uFB95\uFBFC-\uFBFF\uFE80-\uFEFC';
	// Not «هات», which is usually «hot» («هات داگ», «هات ۱۰۰»), nor «هاش», which is the letter H («تیرآهن هاش»).
	var PLURAL = 'ها(?:یی|ی|یم|یت|یش|یمان|یتان|یشان|م|مان|تان|شان)?|ترین(?:ها|ی)?';

	// A space where a ZWNJ belongs, also when there is a ZWNJ next to the space («هزینه‌ ها»).
	var GAP = ZWNJ + '* ' + ZWNJ + '*';
	var WORD_END = '(?![' + W + ZWNJ + '])';

	// Letters that join the next one: after the others «کارهای» looks the same with and without a ZWNJ.
	var JOINING = 'بپتثجچحخسشصضطظعغفقکگلمنی';
	// Joined «ها» after ه («راهها»), and «های» after another letter («روشهای»), which some writers prefer.
	// Without «هایت» and «هایم»: «درنهایت», «فارنهایت».
	var JOINED = 'ها(?:یی|ی|یش|یمان|یتان|یشان)';

	// Verbs that are often written joined to «می». A list, because «میدان» and «میوه» are words too.
	var MI_VERBS = 'باشد|باشند|باشیم|باشید|شود|شوند|شویم|شوید|کند|کنند|کنیم|کنید|کنم|کرد|کردند|' +
		'توان|تواند|توانند|توانیم|توانید|توانم|گردد|گردند|گیرد|گیرند|دهد|دهند|دهیم|دهید|گوید|گویند|' +
		'آید|آیند|خواهد|خواهند|خواهید|خواهم|خواهیم|بایست|شوم|شد|شدند|دهم|گویم|گوییم|روم|رود|روند|رویم|روید|' +
		'رسد|رسند|زند|زنند|زنید|زنیم|ماند|مانند|سازد|سازند|سازیم|دانم|دانیم|دانید|دانند|داند|بینید|بینیم|بینند|' +
		'توانست|توانستند|خواست|خواستند|گردید|برد|برند|برید|بریم|رساند|رسانند|رسانید|گیرید|گیریم|گذارد|گذارند|آورد|آورند|خورد|خورند|خورید|خوریم|کشد|کشند|افتد|افتند|نماید|نمایند|نماییم|نمایید|یابد|یابند|پردازیم|پردازد|پردازند|پردازید';

	// «19 می» and «ماه می» are the month of May, unless a verb follows («ماه می شود»).
	var MAY = '(?<![0-9\u06F0-\u06F9\u0660-\u0669][ \\u00a0]می' + GAP + '|(?<![' + W + '])ماه[ \\u00a0]می' + GAP + ')';

	// Adjectives before «تر». A list, because «تر» alone also means wet.
	var ADJECTIVES = 'کم|بیش|مهم|بزرگ|کوچک|دقیق|سریع|آسان|ساده|راحت|سخت|سنگین|سبک|قوی|ضعیف|کامل|جامع|' +
		'شفاف|ارزان|گران|نزدیک|دور|طولانی|کوتاه|پیچیده|تخصصی|مطمئن|مناسب|زیبا|جدید|قدیمی|کهن|عمیق|' +
		'گسترده|وسیع|لوکس|روان|اقتصادی|سالم|تازه|شیک|محبوب|معتبر|مدرن|پیشرفته|متنوع|خلوت|شلوغ|خوشمزه|شیرین|' +
		'بلند|گرم|سرد|نرم|محکم|نازک|ضخیم|باریک|پهن|تیره|طبیعی|خاص|آرام|قدرتمند|مؤثر|موثر|مفید|هوشمند|ارزشمند|رسمی|' +
		'روشن|منظم|پایین|بالا|موفق|امن|ایمن|خوب|جذاب|حرفه‌ای|کاربردی|واضح|مقاوم|بادوام|پرکاربرد|مطلوب|متفاوت|' +
		'مرغوب|دلنشین|آگاهانه|صرفه|کیفیت|شدید|وخیم|خطرناک|رایج|شایع|جدی|جزئی|سفت|شکننده|حساس|زود|دیر|غلیظ|پررنگ|کمرنگ|فعال|دشوار|دسترس|پایدار|برجسته|درخشان|نمایان|ملایم|پائین|پیشرو|ارزنده';

	// Names of Latin letters. Two of them after «ای» spell an abbreviation: «ویژه ای سی یو» is «ویژه ICU».
	// One is not enough: «وسیله ای بی نظیر», «دوره ای سی روزه».
	var LETTER_NAME = '(?:ای|بی|سی|دی|اف|جی|اچ|آی|کی|کیو|ال|ام|ان|او|پی|آر|اس|تی|یو|وی|ایکس|وای)';
	var ABBREVIATION = '(?:[ \\u00a0' + ZWNJ + ']+' + LETTER_NAME + '){2}' + WORD_END;
	// «ای پی» (IP) and «ای دی» (ID) are clear on their own: «به همراه ای پی ثابت». Not «حادثه ای پی در پی»,
	// «به نکته ای پی بردیم», «جلسه ای دی ماه».
	var IP = '[ \\u00a0' + ZWNJ + ']+(?:پی' + WORD_END + '(?![ \\u00a0]+(?:در[ \\u00a0]+پی|ن?(?:می[ ' + ZWNJ + ']*)?(?:برد|بر|گرفت|گیر|ریخت)(?:م|ی|د|یم|ید|ند|ه)?)' + WORD_END + ')|' +
		'دی' + WORD_END + '(?![ \\u00a0]+(?:ماه|سال|[0-9\u06F0-\u06F9])))';

	// Verbs after «می», without their endings: a correction before one of these is sure.
	var VERB_STEMS = 'باش|شو|شد|کن|کرد|توان|توانست|گرد|گردید|گردان|گیر|گرفت|ده|داد|گو|گوی|گفت|آ|آی|آمد|آور|آورد|خواه|خواست|رو|رفت|رس|رسید|رسان|رساند|' +
		'زن|زد|مان|ماند|ساز|ساخت|دان|دانست|بین|دید|نما|نمای|نمود|یاب|یافت|پرداز|پرداخت|خور|خورد|خر|خرید|فروش|فروخت|خوان|خواند|نویس|نوشت|' +
		'گذار|گذاشت|گذر|گذشت|گذران|دار|داشت|بر|برد|بند|بست|پوش|پوشان|پوشید|پوشاند|پذیر|پذیرفت|پرس|پرسید|پسند|پسندید|پز|پخت|ریز|ریخت|شکن|شکست|شوی|شست|شناس|شناخت|شنو|شنید|' +
		'کش|کشید|کشان|کوش|کوشید|گشا|گشای|گشود|گرا|گزین|نشین|نشست|نشان|نشاند|نه|نهاد|انداز|انداخت|افت|افتاد|افزا|افزای|افزود|آموز|آموخت|آزما|آزمای|' +
		'ارز|ارزید|ایست|ایستاد|باز|باخت|بخش|بخشید|بار|بارید|پیوند|پیوست|پیما|پیمای|پیچ|پیچید|ترس|ترسید|تراش|تراشید|تاب|تابید|جه|جو|جوی|جوش|جوشید|چرخ|چرخید|چرخان|چین|چید|چسب|چسبید|چسبان|چسباند|' +
		'خواب|خوابید|خند|خندید|خیز|دو|دوز|دوخت|درخش|درخشید|روی|سپار|سپرد|سوز|سوخت|سوزان|سوزاند|سنج|سنجید|طلب|طلبید|فرست|فرستاد|فهم|فهمید|فشار|کاه|کاهد|کاست|کار|کاشت|لرز|لغز|میر|مرد|مال|نام|نامید|' +
		'انجام|انجامید|اندیش|اندیشید|انگیز|پر|پرید|پاش|پاشید|پال|پرور|پرورد|پرست|پندار|تپ|تاز|خراش|خز|رقص|رنج|سرا|سرای|سرود|شمار|شمرد|شتاب|طراز|غلت|فریب|گداز|گمار|گستر|گسترد|گسترش|مک|نواز|نواخت|هراس|ورز|ورزید|بای|بایست';
	var VERB_ENDINGS = '(?:م|ی|د|یم|ید|ند|ه)?';
	// Object endings («می‌کندش») and «ها» are left out: a person looks at those.
	var IS_VERB = new RegExp( '^ن?می[ ' + ZWNJ + ']*(?:' + VERB_STEMS + ')' + VERB_ENDINGS + '$' );
	// Stems that are nouns too: without an ending they are not a verb («ماه می باز»).
	var NOUNS = /[ \u200c](?:باز|بار|پر|مال|کار|جو|روی|نام|دو|نه|ده|رو|چین|چرخ|رقص|رنج|کش|بند|خواب|تاب|سوز|گذر|پوش|بخش|مان|باش|شو|کن|گو|پیچ|جوش|شمار|فشار|نشان|بین|زن|دار|ساز|دان|خر)$/;
	var PERSIAN_START = /^[\s\u00a0]*[\u0600-\u06ff]/;

	/**
	 * Whether a correction is right whatever the sentence means.
	 */
	function isSure( rule, text, at, phrase ) {
		if ( rule === 'mi' ) {
			phrase = persianLetters( phrase ).replace( /\u00a0/g, ' ' );
			return IS_VERB.test( phrase ) && ! NOUNS.test( phrase );
		}
		if ( rule === 'suffix' ) {
			return ! /[ \u200c]ام$/.test( phrase ); // «گفته ام», but also «شبکه ام …».
		}
		if ( rule === 'punct' ) {
			// A space before the mark is always wrong. A dot between two words may be an address or an abbreviation.
			return ! /[^\s\u00a0][:.][^\s\u00a0]|[\s\u00a0][:.][^\s\u00a0]/.test( phrase );
		}
		if ( rule === 'quotes' ) {
			// Not «لوله 2"», where the mark means inches, and not a very long quotation, which may be two halves.
			return phrase.length < 80 && PERSIAN_START.test( phrase.slice( 1 ) ) && ! /[0-9\u06f0-\u06f9]\s*$/.test( text.slice( Math.max( 0, at - 3 ), at ) );
		}
		return true; // Letters, «ها», «ترین».
	}

	var IS_SHAPE = new RegExp( '[' + SHAPES + ']', 'g' );

	function letter( c ) {
		c = c.normalize( 'NFKC' );
		return /[يى]/.test( c ) ? 'ی' : c.replace( 'ك', 'ک' );
	}

	// Same length as the text, so positions stay the same: «ﻻ», two letters in one, is left alone.
	function persianLetters( text ) {
		return text.replace( IS_SHAPE, function ( c ) {
			var one = letter( c );
			return one.length === 1 ? one : c;
		} ).replace( /[يى]/g, 'ی' ).replace( /ك/g, 'ک' );
	}

	var RULES = [
		{
			rule: 'mi',
			// The space after a standalone «می»/«نمی» that is followed by a word.
			re: new RegExp( '(?<![' + W + ZWNJ + '])ن?می(' + GAP + ')(?=[' + L + ']{2})(?:' + MAY + '|(?=(?:' + MI_VERBS + ')' + WORD_END + '))', 'g' ),
			edit: function ( m, at ) {
				var end = at + m[ 0 ].length;
				return [ { start: end - m[ 1 ].length, end: end, text: ZWNJ } ];
			},
		},
		{
			rule: 'mi',
			// «میشود», «نمیکند».
			re: new RegExp( '(?<=(?<![' + W + ZWNJ + '])ن?می)(?=(?:' + MI_VERBS + ')' + WORD_END + ')', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at, text: ZWNJ } ];
			},
		},
		{
			rule: 'plural',
			// The word before is not itself «ها» (the interjection «ها ها»).
			re: new RegExp( '(?<=[' + W + ']{2})(?<![^' + W + ']ها|^ها)' + GAP + '(?=(?:' + PLURAL + ')(?![' + W + ZWNJ + ']))', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: ZWNJ } ];
			},
		},
		{
			rule: 'plural',
			// «راهها», «گروههای». Not «جبههای», where a ه is missing, nor laughter.
			re: new RegExp( '(?<=[' + W + ']ه)(?<!هه)(?<!(?<![' + W + '])(?:جبه|اله|مواجه|شبه|وجه|بدیه|قهقه|بره))(?<!(?<![' + W + '])ده(?=های))(?=(?:ها|' + JOINED + ')' + WORD_END + ')', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at, text: ZWNJ } ];
			},
		},
		{
			rule: 'plural',
			look: true,
			// «روشهای». Not «تنهایی», «انتهای», «اشتهای», «منهای», «گرانبهای», «فقهای».
			re: new RegExp( '(?<=[' + W + '][' + JOINING + '])(?<!(?<![' + W + '])(?:تن|انت|بیانت|منت|اشت|من|ال|فق|سف|[' + L + ']{1,4}(?<=گران|خون|کم|بی|نیم|پیش)ب))(?=' + JOINED + WORD_END + ')', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at, text: ZWNJ } ];
			},
		},
		{
			rule: 'suffix',
			// «حرفه ای», «خانه ی»: a word of three letters or more that ends in ه («که ای» is left alone).
			// Not «ویژه ای سی یو», where «ای» is the letter I.
			re: new RegExp( '(?<=[' + W + ']{2}ه)(?<!(?<![' + W + '])همه)' + GAP + '(?=ای' + WORD_END + ')(?!ای(?:' + ABBREVIATION + '|' + IP + '))|(?<=[' + W + ']{2}ه)' + GAP + '(?=ی' + WORD_END + ')', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: ZWNJ } ];
			},
		},
		{
			rule: 'suffix',
			// «کرده ایم», «شده اند», «گفته ام». Not «شبکه ام بی سی», where «ام» is the letter M.
			re: new RegExp( '(?<=[' + W + ']{2}ه)' + GAP + '(?=(?:ایم|اید|اند|ام(?! (?:بی|آر|تی|پی|اس|کی|جی|دی|وی|ال|اف|ان)' + WORD_END + '))' + WORD_END + ')', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: ZWNJ } ];
			},
		},
		{
			rule: 'suffix',
			// «دقیق تر», «کم تری».
			re: new RegExp( '(?<=(?<![' + W + ZWNJ + '])(?:' + ADJECTIVES + '))' + GAP + '(?=تری?' + WORD_END + ')', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: ZWNJ } ];
			},
		},
		{
			rule: 'letters',
			re: new RegExp( '[' + W + SHAPES + ZWNJ + ']*[يىك' + SHAPES + '][' + W + SHAPES + ZWNJ + ']*', 'g' ),
			raw: true,
			// One edit per letter, so another rule can work inside the same word («مي شود»).
			edit: function ( m, at ) {
				var edits = [];
				for ( var i = 0; i < m[ 0 ].length; i++ ) {
					var c = m[ 0 ].charAt( i );
					var persian = /[يىك]/.test( c ) || c > '\uFB00' ? letter( c ) : c;
					if ( persian !== c ) {
						edits.push( { start: at + i, end: at + i + 1, text: persian } );
					}
				}
				return edits;
			},
		},
		{
			rule: 'letters',
			// Arabic digits («٤٥٦») in a Persian text. Not the number of a verse: «﴿٢﴾».
			re: /(?<![﴿\u0660-\u0669])[\u0660-\u0669]+/g,
			raw: true,
			edit: function ( m, at ) {
				return m[ 0 ].split( '' ).map( function ( c, i ) {
					return { start: at + i, end: at + i + 1, text: String.fromCharCode( c.charCodeAt( 0 ) + 0x90 ) };
				} );
			},
		},
		{
			rule: 'punct',
			// «شرح :متن», «تمام شد .بعد»: the space is on the wrong side of the mark. Not «دات .نت».
			re: new RegExp( '(?<=[' + W + '»”)])[ \\u00a0]+([:.،؛؟!])(?=[' + L + '])(?!نت' + WORD_END + ')', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: m[ 1 ] + ' ' } ];
			},
		},
		{
			rule: 'punct',
			// Spaces between a word and the punctuation mark that follows it.
			re: new RegExp( '(?<=[' + W + '»”)])[ \\u00a0]+(?=[:.،؛؟!](?![' + L + '.\\d]))', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: '' } ];
			},
		},
		{
			rule: 'punct',
			// «روز ۳ ، ۷ و ۱۴». Not a dot or a colon, which may belong to the next number.
			re: /(?<=[0-9\u06F0-\u06F9\u0660-\u0669])[ \u00a0]+(?=[،؛؟](?![^\s\u00a0<&]))/g,
			edit: function ( m, at ) {
				return [ { start: at, end: at + m[ 0 ].length, text: '' } ];
			},
		},
		{
			rule: 'punct',
			// A missing space after «،», «؛», «؟», «!» or «.» between two Persian words. A dot after a
			// single letter is an abbreviation («ق.م.م»), and so is one before a short word with its own dot
			// («ای.وی.»). «دیجی‌کالا.کام» is an address.
			re: new RegExp( '(?<=[' + W + '][،؛؟!]|[' + W + ZWNJ + '][' + W + ']\\.(?![' + L + ']{1,2}\\.|(?:کام|نت|آی‌?آر)' + WORD_END + '))(?=[' + L + '])', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at, text: ' ' } ];
			},
		},
		{
			rule: 'punct',
			// «کریستال:سواروسکی». Shown, not sure: it may be written so on purpose.
			look: true,
			re: new RegExp( '(?<=[' + W + '][' + W + ']:)(?=[' + L + '][' + L + '])', 'g' ),
			edit: function ( m, at ) {
				return [ { start: at, end: at, text: ' ' } ];
			},
		},
	];

	var QUOTES = new RegExp( '"([^"]*)"|“([^“”]*)”', 'g' );
	// A quote right after one of these is a string in a formula: =IF(A1&gt;0,"بدهکار","بستانکار").
	var IN_FORMULA = /(?:[,=<>&]|&[lg]t;|&amp;|[A-Z]\()(?:\s|&nbsp;)*$/;
	// Arabic text keeps its own letters: «احمد عسیری (عربی: أحمد عسيري؛ زادهٔ …)».
	var IN_ARABIC = /عربی:[^()؛\n]*$/;
	var IN_WORD = new RegExp( '[' + W + SHAPES + ZWNJ + ']' );
	var IN_PHRASE = new RegExp( '[' + W + SHAPES + ZWNJ + '0-9\u06F0-\u06F9\u0660-\u0669:.،؛؟!]' );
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

	/**
	 * Spreadsheet formulas in a text: [ [ start, end ], … ], from «=NAME(» to its closing parenthesis.
	 */
	function formulas( text ) {
		var spans = [];
		var re = /=\s*\(*[A-Z][A-Z0-9.]+\(/g;
		var m;
		while ( ( m = re.exec( text ) ) ) {
			var depth = 0;
			var i = m.index;
			for ( ; i < text.length && text.charAt( i ) !== '\n'; i++ ) {
				if ( text.charAt( i ) === '(' ) {
					depth++;
				} else if ( text.charAt( i ) === ')' && --depth === 0 ) {
					i++;
					break;
				}
			}
			spans.push( [ m.index, i ] );
			re.lastIndex = Math.max( i, m.index + 1 );
		}
		return spans;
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

	var off = {};
	var ignored = null;
	var ignoredRaw = [];

	function oneSpace( text ) {
		return text.replace( /[\s\u00a0]+/g, ' ' ).trim();
	}

	function configure( config ) {
		config = config || {};
		off = {};
		Object.keys( config.rules || {} ).forEach( function ( rule ) {
			off[ rule ] = ! config.rules[ rule ];
		} );
		ignoredRaw = ( config.ignore || [] ).map( function ( phrase ) {
			return oneSpace( String( phrase ) );
		} );
		var phrases = ( config.ignore || [] ).map( function ( phrase ) {
			return persianLetters( String( phrase ) ).trim();
		} ).filter( Boolean ).sort( function ( a, b ) {
			return b.length - a.length;
		} ).map( function ( phrase ) {
			return phrase.replace( /[.*+?^${}()|[\]\\\/]/g, '\\$&' ).replace( /[\s\u00a0]+/g, '[\\s\\u00a0]+' );
		} );
		ignored = phrases.length ? new RegExp( '(?<![' + W + '])(?:' + phrases.join( '|' ) + ')(?![' + W + '])', 'g' ) : null;
	}

	/**
	 * The words that a suggestion touches, before and after it: [ «کتاب ها», «کتاب‌ها» ].
	 */
	function around( text, edits, part ) {
		var from = edits[ 0 ].start;
		var to = edits[ edits.length - 1 ].end;
		while ( from > 0 && part.test( text.charAt( from - 1 ) ) ) {
			from--;
		}
		while ( to < text.length && part.test( text.charAt( to ) ) ) {
			to++;
		}
		var phrase = text.slice( from, to );
		return [ phrase, apply( phrase, edits.map( function ( e ) {
			return { start: e.start - from, end: e.end - from, text: e.text };
		} ) ) ];
	}

	function runSuggestions( run ) {
		var found = [];
		var text = run.text;

		// The other rules read «ي» and «ك» as Persian letters, so one pass finds everything.
		var persian = persianLetters( text );

		RULES.forEach( function ( r ) {
			r.re.lastIndex = 0;
			var m;
			while ( ( m = r.re.exec( r.raw ? text : persian ) ) ) {
				if ( r.rule !== 'letters' || ! IN_ARABIC.test( text.slice( Math.max( 0, m.index - 120 ), m.index ) ) ) {
					found.push( { rule: r.rule, look: r.look, edits: r.edit( m, m.index ) } );
				}
				if ( m[ 0 ] === '' ) {
					r.re.lastIndex++;
				}
			}
		} );

		QUOTES.lastIndex = 0;
		var q;
		while ( ( q = QUOTES.exec( text ) ) ) {
			var inner = q[ 1 ] !== undefined ? q[ 1 ] : q[ 2 ];
			// Quotes inside «…» are a second level and stay as they are.
			var nested = text.lastIndexOf( '«', q.index ) > text.lastIndexOf( '»', q.index ) ||
				// The same for “…” inside “…”.
				( q[ 2 ] !== undefined && q.index > 0 && text.lastIndexOf( '“', q.index - 1 ) > text.lastIndexOf( '”', q.index - 1 ) );
			// Text that has its own «» inside the quotes would get them twice.
			if ( ! nested && ! /^\s*«|»\s*$/.test( inner ) && HAS_LETTER.test( inner ) && inner.indexOf( '\n' ) === -1 && ! IN_FORMULA.test( text.slice( Math.max( 0, q.index - 20 ), q.index ) ) ) {
				var close = q.index + q[ 0 ].length - 1;
				found.push( {
					rule: 'quotes',
					edits: [
						// «کوبیک », with a space inside the quotes, is not right either.
						{ start: q.index, end: q.index + 1 + /^[ \u00a0]*/.exec( inner )[ 0 ].length, text: '«' },
						{ start: close - /[ \u00a0]*$/.exec( inner )[ 0 ].length, end: close + 1, text: '»' },
					],
				} );
			}
		}

		var skip = formulas( text );
		if ( skip.length ) {
			found = found.filter( function ( s ) {
				return ! skip.some( function ( span ) {
					return s.edits[ 0 ].start < span[ 1 ] && s.edits[ s.edits.length - 1 ].end > span[ 0 ];
				} );
			} );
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

		if ( ignored ) {
			var kept = [];
			var hit;
			ignored.lastIndex = 0;
			while ( ( hit = ignored.exec( persian ) ) ) {
				kept.push( [ hit.index, hit.index + hit[ 0 ].length ] );
			}
			found = found.filter( function ( s ) {
				return ! kept.some( function ( span ) {
					// «تيرآهن هاي» still gets its Persian letters when «تیرآهن های» is ignored.
					if ( s.rule === 'letters' && ignoredRaw.indexOf( oneSpace( text.slice( span[ 0 ], span[ 1 ] ) ) ) === -1 ) {
						return false;
					}
					return s.edits[ 0 ].start >= span[ 0 ] && s.edits[ s.edits.length - 1 ].end <= span[ 1 ];
				} );
			} );
		}
		found = found.filter( function ( s ) {
			return ! off[ s.rule ];
		} );

		return found.map( function ( s ) {
			var words = around( text, s.edits, s.rule === 'punct' || s.rule === 'quotes' ? IN_PHRASE : IN_WORD );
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
				sure: ! s.look && isSure( s.rule, text, first, s.rule === 'quotes' ? text.slice( first, last ) : words[ 0 ] ),
				edits: s.edits.map( function ( e ) {
					return { start: run.start + e.start, end: run.start + e.end, text: e.text };
				} ),
				before: before,
				after: apply( before, local ),
				phrase: words[ 0 ],
				fixed: words[ 1 ],
			};
		} );
	}

	/**
	 * Settings that a page builder keeps as JSON in a text field (WPForms style settings in Elementor):
	 * changing a quotation mark would break them.
	 */
	function isJson( text ) {
		if ( ! /^\s*[{[]/.test( text ) ) {
			return false;
		}
		try {
			JSON.parse( text );
			return true;
		} catch ( e ) {
			return false;
		}
	}

	function suggest( html ) {
		if ( html == null || html === '' || isJson( html ) ) {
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

	var api = { suggest: suggest, apply: apply, fixAll: fixAll, configure: configure };

	if ( root && root.seofaWritingConfig ) {
		configure( root.seofaWritingConfig );
	}

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.SEOfaWriting = api;
	}
} )( typeof window !== 'undefined' ? window : this );
