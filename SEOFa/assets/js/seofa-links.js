/**
 * SEOfa — finds places for internal links.
 *
 * A target is a published page or category: { id, title, url, phrases, skip, product }. Where the text of another
 * page has one of its phrases, in any Persian spelling (seofa-matcher.js), that place can link to it.
 *
 * find( html, targets, own, links ) → [ { target, start, end, text, before, after } ], at most one for a target,
 *   never overlapping, and never in a link, a heading, code or a block that cannot hold a link.
 * hrefs( html ) → addresses the text links to; key( url, home ) → the same text for the same page.
 * plan( pages, targets, linked, home ) → which of the places found to suggest, for a whole site.
 *
 * Works in browsers and in Node (tests).
 */
( function ( root ) {
	'use strict';

	var M = typeof module === 'object' && module.exports ? require( './seofa-matcher.js' ) : root.SEOfaMatcher;

	// Suggestions: most on one page, most for one target, and links after which a target has enough.
	var PER_PAGE = 3;
	var PER_TARGET = 5;
	var ENOUGH = 10;
	// «گردنبند نقره» in the names of so many other products is a kind of product, not one of them.
	var COMMON = 3;
	// Names of categories that are ordinary words in a text: those that hold the rest, and adjectives, as in
	// «خدمات درمانی» and «دوره‌های آموزشی».
	var REST = /^(?:سایر|سایر موارد|متفرقه|دیگر|موارد دیگر|عمومی|همه|جدید|ویژه|محصولات|دسته[\s\u200c]?بندی نشده|خدماتی|آموزشی|درمانی|پزشکی|فرهنگی|اجتماعی|اقتصادی|سیاسی|علمی|صنعتی|تجاری|هنری|ورزشی|مذهبی|تاریخی|خبری|شخصی|اداری|مالی|حقوقی|کاربردی|تخصصی|فنی|تفریحی)$/;

	var TOKEN = /<!--[\s\S]*?-->|<\/?([a-z][a-z0-9-]*)(?:"[^"]*"|'[^']*'|[^>"'])*>|\[(\/?)([a-z_][\w-]*)(?:"[^"]*"|'[^']*'|[^\]"'])*\]/gi;
	var BLOCK = /^<!--\s+(\/)?wp:([a-z][a-z0-9_/-]*)[\s\S]*?(\/)?-->$/;
	var SKIP = /^(a|h[1-6]|button|code|pre|script|style|textarea|select|label|iframe|svg|summary|title|noscript|figcaption|object|video|audio)$/;
	// Blocks whose text is stored as HTML that may hold a link, and shortcodes around normal text.
	var BLOCKS = /^(core\/)?(paragraph|list|list-item|freeform)$/;
	var SHORTCODES = /^(vc_column_text|et_pb_text)$/;

	/** Parts of the text where a link may be added: [ [ start, end ], … ]. */
	function ranges( html ) {
		var out = [];
		var tags = [];
		var blocks = [];
		var codes = [];
		var at = 0;
		var m;
		function close( stack, name ) {
			var i = stack.lastIndexOf( name );
			if ( i !== -1 ) {
				stack.length = i;
			}
		}
		function text( end ) {
			var block = blocks[ blocks.length - 1 ];
			var code = codes[ codes.length - 1 ];
			if ( end > at && ! tags.length && ( ! block || BLOCKS.test( block ) ) && ( ! code || SHORTCODES.test( code ) ) ) {
				out.push( [ at, end ] );
			}
		}
		TOKEN.lastIndex = 0;
		while ( ( m = TOKEN.exec( html ) ) ) {
			text( m.index );
			at = m.index + m[ 0 ].length;
			if ( m[ 1 ] ) {
				var tag = m[ 1 ].toLowerCase();
				if ( SKIP.test( tag ) ) {
					if ( m[ 0 ].charAt( 1 ) === '/' ) {
						close( tags, tag );
					} else if ( ! /\/>$/.test( m[ 0 ] ) ) {
						tags.push( tag );
					}
				}
			} else if ( m[ 3 ] ) {
				if ( m[ 2 ] ) {
					close( codes, m[ 3 ] );
				} else if ( html.indexOf( '[/' + m[ 3 ] + ']', at ) !== -1 ) {
					codes.push( m[ 3 ] );
				}
			} else {
				var b = BLOCK.exec( m[ 0 ] );
				if ( b && b[ 1 ] ) {
					close( blocks, b[ 2 ] );
				} else if ( b && ! b[ 3 ] ) {
					blocks.push( b[ 2 ] );
				}
			}
		}
		text( html.length );
		return out;
	}

	/** A text without what may differ between spellings: marks, spaces, ZWNJ, kinds of digits. */
	function compact( text ) {
		return M.normalize( text ).replace( /[\s\u200c]+/g, '' ).replace( /[۰-۹٠-٩]/g, function ( c ) {
			var code = c.charCodeAt( 0 );
			return String( code - ( code >= 0x06F0 ? 0x06F0 : 0x0660 ) );
		} );
	}

	/** The phrases of a target that are clear enough to link: [ { text, key, word } ], longest first. */
	function phrases( target ) {
		if ( ! target.found ) {
			var seen = {};
			var words = String( target.title || '' ).trim().split( /\s+/ );
			// The name of a category can be one word; the title of a page must say more than that.
			var title = /^t/.test( target.id ) ? ( REST.test( M.normalize( words.join( ' ' ) ) ) ? [] : [ target.title ] ) : words.length > 1 && words.length < 7 ? [ target.title ] : [];
			// A keyphrase of one word must be in the title: «تست» or «خرید», typed only to fill the field, is in every text.
			var name = compact( target.title );
			var given = ( target.phrases || [] ).filter( function ( p ) {
				return /\S\s+\S/.test( p ) || name.indexOf( compact( p ) ) !== -1;
			} );
			target.found = given.concat( title ).map( function ( p ) {
				p = String( p ).trim();
				return {
					text: p,
					key: compact( p ),
					word: p.split( /\s+/ ).map( compact ).sort( function ( a, b ) {
						return b.length - a.length;
					} )[ 0 ],
				};
			} ).filter( function ( p ) {
				var ok = p.key.length > 2 && /\p{L}/u.test( p.key ) && ! seen[ p.key ];
				seen[ p.key ] = true;
				return ok;
			} ).sort( function ( a, b ) {
				return b.key.length - a.key.length;
			} );
		}
		return target.found;
	}

	/** Whether a phrase of a product is in the names of several others: no reason to link to this one. */
	function isCommon( p, target, targets ) {
		if ( ! target.product ) {
			return false;
		}
		if ( p.common === undefined ) {
			var n = 0;
			p.common = targets.some( function ( other ) {
				if ( other.product && other.id !== target.id ) {
					other.name = other.name || compact( other.title );
					n += other.name.indexOf( p.key ) === -1 ? 0 : 1;
				}
				return n >= COMMON;
			} );
		}
		return p.common;
	}

	var EDGE = /<\/?(?:p|h[1-6]|li|ul|ol|div|td|tr|table|blockquote|section|figure|br|hr)\b[^>]*>|\n\s*\n/i;

	function plain( html ) {
		return html.replace( /<!--[\s\S]*?-->|<[^>]*>|\[[^\]]*\]/g, ' ' ).replace( /&nbsp;/g, ' ' ).replace( /&zwnj;/g, '\u200c' ).replace( /&quot;/g, '"' ).replace( /&lt;/g, '<' ).replace( /&gt;/g, '>' ).replace( /&amp;/g, '&' ).replace( /\s+/g, ' ' );
	}

	/**
	 * @param {string}   html    Text.
	 * @param {Object[]} targets All targets.
	 * @param {Object}   own     The page itself: what it is about must not link to another page.
	 * @param {Object}   links   Targets that the page links to already: { id: true }. They get no new link, but
	 *                           «اجاره دستگاه نوار قلب» is still theirs, and not a place for «اجاره دستگاه».
	 */
	function find( html, targets, own, links ) {
		var free = ranges( html );
		var small = compact( html );
		var triples = {};
		var mine = {};
		var found = [];
		if ( ! free.length ) {
			return found;
		}
		for ( var i = 0; i + 3 <= small.length; i++ ) {
			triples[ small.substr( i, 3 ) ] = true;
		}
		( own ? phrases( own ) : [] ).forEach( function ( p ) {
			mine[ p.key ] = true;
		} );
		function search( target, isTaken ) {
			phrases( target ).forEach( function ( p ) {
				// Most phrases are not in the text: find that out before the slow search.
				if ( ( ! isTaken && ( mine[ p.key ] || isCommon( p, target, targets ) ) ) || ( p.word.length > 2 && ! triples[ p.word.substr( 0, 3 ) ] ) || small.indexOf( p.word ) === -1 ) {
					return;
				}
				var re = M.buildRegex( p.text );
				var m;
				while ( re && ( m = re.exec( html ) ) ) {
					var start = m.index;
					var end = start + m[ 0 ].length;
					if ( free.some( function ( r ) {
						return r[ 0 ] <= start && end <= r[ 1 ];
					} ) ) {
						found.push( { target: target, start: start, end: end, text: m[ 0 ], length: p.key.length, isTaken: isTaken } );
					}
				}
			} );
		}
		if ( own ) {
			search( own, true );
		}
		targets.forEach( function ( target ) {
			var isTaken = !! ( links && links[ target.id ] );
			if ( ! ( own && own.id === target.id ) && ( isTaken || ! target.skip ) ) {
				search( target, isTaken );
			}
		} );
		// «کفش ورزشی مردانه» is a better place than the «کفش ورزشی» in it, everywhere in the text.
		found.sort( function ( a, b ) {
			return b.length - a.length || b.isTaken - a.isTaken;
		} );
		var kept = [];
		var done = {};
		return found.filter( function ( f ) {
			if ( kept.some( function ( other ) {
				return f.start < other.end && other.start < f.end;
			} ) ) {
				return false;
			}
			kept.push( f );
			if ( f.isTaken || done[ f.target.id ] ) {
				return false;
			}
			done[ f.target.id ] = true;
			return true;
		} ).map( function ( f ) {
			return {
				target: f.target,
				start: f.start,
				end: f.end,
				text: f.text,
				// Only the paragraph the words are in.
				before: plain( html.slice( Math.max( 0, f.start - 300 ), f.start ).split( EDGE ).pop() ).replace( /^\s+/, '' ).replace( /^.*(?=.{45}$)\S*\s/, '' ),
				after: plain( html.slice( f.end, f.end + 300 ).split( EDGE )[ 0 ] ).replace( /\s+$/, '' ).replace( /^(.{45}\S*)\s.*$/, '$1…' ),
			};
		} );
	}

	/** The addresses in a text: of its links, and in the settings of its blocks (buttons, menus). */
	function hrefs( html ) {
		var out = [];
		var re = /\shref\s*=\s*(?:"([^"]*)"|'([^']*)')|"url":"([^"]*)"/gi;
		var m;
		while ( ( m = re.exec( html ) ) ) {
			out.push( m[ 1 ] || m[ 2 ] || ( m[ 3 ] || '' ).replace( /\\u0026/g, '&' ).replace( /\\\//g, '/' ) );
		}
		return out;
	}

	/** The same text for every way to write the address of one page; '' for what is not a page. */
	function key( url, home ) {
		url = String( url || '' ).trim().replace( /&(amp|#0?38);/g, '&' );
		if ( ! url || url.charAt( 0 ) === '#' ) {
			return '';
		}
		var u;
		var base;
		try {
			base = new URL( home );
			u = new URL( url, base );
		} catch ( e ) {
			return '';
		}
		if ( ! /^https?:$/.test( u.protocol ) ) {
			return '';
		}
		var path = u.pathname;
		try {
			path = decodeURIComponent( path );
		} catch ( e ) {}
		var trim = function ( p ) {
			return p.replace( /\/+$/, '' ).toLowerCase();
		};
		// Without pretty permalinks the page is in the query: /?p=12.
		var query = trim( u.pathname ) === trim( base.pathname ) ? u.search : '';
		return u.host.toLowerCase().replace( /^www\./, '' ) + trim( path ) + query;
	}

	/** Address => target, for all targets. */
	function index( targets, home ) {
		var map = {};
		targets.forEach( function ( t ) {
			map[ key( t.url, home ) ] = t;
			if ( ! /^t/.test( t.id ) ) {
				map[ key( home.replace( /\/*$/, '/' ) + '?p=' + t.id, home ) ] = t;
			}
		} );
		delete map[ '' ];
		return map;
	}

	/** «example» of «www.example.com», «example.ir» and «example.co.ir»; '' for an address without a name. */
	function siteName( host ) {
		var m = /^(?:www\.)?([^.]{3,})(?:\.(?:co|com|org|net|ac))?\.[a-z]{2,}$/i.exec( host );
		return m ? m[ 1 ].toLowerCase() : '';
	}

	/**
	 * The page an address leads to. A site that moved from example.ir to example.com often has links to the old
	 * address, which redirects: the same path under the same name is the same page.
	 */
	function lead( url, map, home ) {
		var target = map[ key( url, home ) ];
		if ( ! target ) {
			try {
				var base = new URL( home );
				var u = new URL( String( url ).trim(), base );
				if ( /^https?:$/.test( u.protocol ) && u.host !== base.host && siteName( base.host ) && siteName( u.host ) === siteName( base.host ) ) {
					target = map[ key( base.origin + u.pathname + u.search, home ) ];
				}
			} catch ( e ) {}
		}
		return target;
	}

	/** IDs of the targets that some addresses lead to: { id: true }. */
	function linked( urls, map, home ) {
		var ids = {};
		urls.forEach( function ( url ) {
			var target = lead( url, map, home );
			if ( target ) {
				ids[ target.id ] = true;
			}
		} );
		return ids;
	}

	/**
	 * What to suggest on a whole site, targets with the fewest links first.
	 *
	 * @param {Object[]} pages [ { id, links: { id: true }, found: result of find() } ]
	 * @return {Object} inbound: { id: number of pages that link to it }, list: [ { page, place } ]
	 */
	function plan( pages ) {
		var inbound = {};
		var all = [];
		var onPage = {};
		var toTarget = {};
		pages.forEach( function ( page ) {
			Object.keys( page.links ).forEach( function ( id ) {
				if ( id !== String( page.id ) ) {
					inbound[ id ] = ( inbound[ id ] || 0 ) + 1;
				}
			} );
			page.found.forEach( function ( place ) {
				if ( ! page.links[ place.target.id ] ) {
					all.push( { page: page, place: place } );
				}
			} );
		} );
		all.forEach( function ( s, i ) {
			s.order = i;
		} );
		all.sort( function ( a, b ) {
			return ( inbound[ a.place.target.id ] || 0 ) - ( inbound[ b.place.target.id ] || 0 ) || a.order - b.order;
		} );
		return {
			inbound: inbound,
			list: all.filter( function ( s ) {
				var id = s.place.target.id;
				var page = s.page.id;
				if ( ( onPage[ page ] || 0 ) >= PER_PAGE || ( toTarget[ id ] || 0 ) >= PER_TARGET || ( inbound[ id ] || 0 ) + ( toTarget[ id ] || 0 ) >= ENOUGH ) {
					return false;
				}
				onPage[ page ] = ( onPage[ page ] || 0 ) + 1;
				toTarget[ id ] = ( toTarget[ id ] || 0 ) + 1;
				return true;
			} ),
		};
	}

	/** The text with a link at a place that find() gave. */
	function add( html, place ) {
		var url = place.target.url.replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' );
		return html.slice( 0, place.start ) + '<a href="' + url + '">' + html.slice( place.start, place.end ) + '</a>' + html.slice( place.end );
	}

	var api = { find: find, hrefs: hrefs, key: key, index: index, linked: linked, plan: plan, add: add };

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	} else {
		root.SEOfaLinks = api;
	}
} )( typeof window !== 'undefined' ? window : this );
