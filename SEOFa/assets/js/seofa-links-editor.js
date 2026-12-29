/**
 * SEOfa — suggestions for internal links in the block editor and the classic editor.
 *
 * The list of pages is only loaded when the user asks for suggestions. A click adds one link to the text in
 * the editor; Undo takes it back, and nothing is saved before the user saves the post.
 * The list is built with textContent only: no HTML from the post is ever inserted as markup.
 */
( function ( L, config ) {
	'use strict';

	var wp = window.wp;
	if ( ! L || ! config || ! wp || ! wp.i18n ) {
		return;
	}

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var MAX = 10;
	var targets = null; // Loaded once.

	function load( page, all ) {
		// Without pretty permalinks the address already has a «?».
		return fetch( config.rest + 'targets' + ( config.rest.indexOf( '?' ) < 0 ? '?' : '&' ) + '_locale=user', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
			body: JSON.stringify( { page: page } ),
		} ).then( function ( res ) {
			if ( ! res.ok ) {
				throw new Error( 'server' );
			}
			return res.json();
		} ).then( function ( answer ) {
			all = all.concat( answer.items );
			return answer.more ? load( page + 1, all ) : all;
		} );
	}

	function node( tag, text, attrs ) {
		var el = document.createElement( tag );
		if ( text ) {
			el.textContent = text;
		}
		Object.keys( attrs || {} ).forEach( function ( k ) {
			el.setAttribute( k, attrs[ k ] );
		} );
		return el;
	}

	function button( text, cls, onClick ) {
		var b = node( 'button', text, { type: 'button', class: cls } );
		b.addEventListener( 'click', onClick );
		return b;
	}

	/**
	 * Suggestions in an element.
	 *
	 * @param {Element}  box     Element.
	 * @param {Function} sources Returns [ { html, write( html ) } ]: the texts as they are now.
	 * @param {string[]} classes Classes of a button and of the main button.
	 * @return {Function} To call when the text has changed.
	 */
	function widget( box, sources, classes ) {
		var hidden = {};
		var timer;

		function suggestions() {
			var list = sources();
			var map = L.index( targets, config.home );
			var urls = [];
			list.forEach( function ( src ) {
				urls = urls.concat( L.hrefs( src.html ) );
			} );
			var used = L.linked( urls, map, config.home );
			var own = targets.filter( function ( t ) {
				return t.id === config.post;
			} )[ 0 ];
			var free = targets.filter( function ( t ) {
				return ! used[ t.id ] && ! hidden[ t.id ] && t.id !== config.post;
			} );
			var out = [];
			list.forEach( function ( src ) {
				L.find( src.html, free, own ).forEach( function ( place ) {
					// Once for a page, in the first text that has a place for it.
					if ( ! used[ place.target.id ] ) {
						used[ place.target.id ] = true;
						out.push( { place: place, source: src } );
					}
				} );
			} );
			return out;
		}

		function insert( target ) {
			// Look again: the text may have changed since the list was drawn.
			suggestions().some( function ( s ) {
				if ( s.place.target.id === target.id ) {
					s.source.write( L.add( s.source.html, s.place ) );
					return true;
				}
				return false;
			} );
			draw();
		}

		function draw() {
			clearTimeout( timer );
			box.textContent = '';
			if ( ! targets ) {
				box.appendChild( node( 'p', __( 'Finds places in this text that can link to other pages of your site.', 'seofa' ) ) );
				box.appendChild( button( __( 'Suggest links', 'seofa' ), classes[ 0 ], start ) );
				return;
			}
			var list = suggestions();
			box.appendChild( node( 'p', list.length ?
				/* translators: %d: number of suggestions. */
				sprintf( __( 'Suggestions: %d', 'seofa' ), list.length ) :
				__( 'No places for a new link. SEOfa looks for the focus keyphrase and the title of your other pages in this text.', 'seofa' ), { role: 'status' } ) );
			var ul = node( 'ul' );
			list.slice( 0, MAX ).forEach( function ( s ) {
				var li = node( 'li', '', { style: 'margin:0 0 14px;' } );
				var quote = node( 'div', '', { dir: 'auto' } );
				quote.appendChild( document.createTextNode( s.place.before ) );
				quote.appendChild( node( 'strong', s.place.text, { style: 'text-decoration:underline;' } ) );
				quote.appendChild( document.createTextNode( s.place.after ) );
				li.appendChild( quote );
				var to = node( 'div', '', { style: 'font-size:12px;margin:3px 0;' } );
				to.appendChild( document.createTextNode( s.place.target.type + ': ' ) );
				to.appendChild( node( 'a', s.place.target.title, { href: s.place.target.url, target: '_blank', rel: 'noopener' } ) );
				li.appendChild( to );
				li.appendChild( button( __( 'Add link', 'seofa' ), classes[ 1 ], function () {
					insert( s.place.target );
				} ) );
				li.appendChild( document.createTextNode( ' ' ) );
				li.appendChild( button( __( 'Ignore', 'seofa' ), classes[ 2 ], function () {
					hidden[ s.place.target.id ] = true;
					draw();
				} ) );
				ul.appendChild( li );
			} );
			box.appendChild( ul );
		}

		function start() {
			box.textContent = '';
			box.appendChild( node( 'p', __( 'Reading the pages of your site…', 'seofa' ), { role: 'status' } ) );
			load( 1, [] ).then( function ( all ) {
				targets = all;
				draw();
			} ).catch( function () {
				draw();
				box.appendChild( node( 'p', __( 'The server did not answer. Reload the page and try again.', 'seofa' ), { role: 'alert' } ) );
			} );
		}

		draw();
		return function () {
			if ( targets ) {
				clearTimeout( timer );
				timer = setTimeout( draw, 800 );
			}
		};
	}

	/* ------------------------------------------------------------------ Classic editor */

	var classicBox = document.getElementById( 'seofa-links-box' );
	if ( classicBox ) {
		var visual = function () {
			var ed = window.tinymce && window.tinymce.get( 'content' );
			return ed && ed.initialized && ! ed.isHidden() ? ed : null;
		};
		var textarea = document.getElementById( 'content' );
		var changed = widget( classicBox, function () {
			var ed = visual();
			var html = ed ? ed.getContent() : textarea ? textarea.value : '';
			return html ? [ {
				html: html,
				write: function ( next ) {
					if ( ed ) {
						ed.undoManager.add();
						ed.undoManager.transact( function () {
							ed.setContent( next );
						} );
						ed.save();
						ed.fire( 'change' );
					} else {
						textarea.value = next;
						textarea.dispatchEvent( new Event( 'input', { bubbles: true } ) );
						textarea.dispatchEvent( new Event( 'change', { bubbles: true } ) );
					}
				},
			} ] : [];
		}, [ 'button', 'button button-small', 'button button-small button-link' ] );
		if ( textarea ) {
			textarea.addEventListener( 'input', changed );
		}
		// The visual editor may start before or after this script.
		var watched = null;
		var tries = 0;
		var finder = setInterval( function () {
			var ed = visual();
			if ( ed && ed !== watched ) {
				watched = ed;
				ed.on( 'keyup change SetContent', changed );
			}
			if ( ++tries > 60 ) {
				clearInterval( finder );
			}
		}, 500 );
		return;
	}

	/* ------------------------------------------------------------------ Block editor */

	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! wp.plugins || ! wp.data || ! wp.element || ! Panel ) {
		return;
	}

	var BLOCKS = [ 'core/paragraph', 'core/list-item', 'core/freeform' ];

	/** The texts of the blocks that can hold a link, and the others only for the links in them. */
	function blockSources() {
		var list = [];
		( function walk( blocks ) {
			blocks.forEach( function ( block ) {
				var value = block.attributes.content;
				var rich = value && typeof value === 'object' && typeof value.toHTMLString === 'function';
				var html = rich ? value.toHTMLString() : typeof value === 'string' ? value : '';
				if ( html && BLOCKS.indexOf( block.name ) !== -1 ) {
					list.push( {
						html: html,
						write: function ( next ) {
							var RTD = wp.richText && wp.richText.RichTextData;
							wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( block.clientId, { content: rich && RTD ? RTD.fromHTMLString( next ) : next } );
						},
					} );
				}
				walk( block.innerBlocks || [] );
			} );
		} )( wp.data.select( 'core/block-editor' ).getBlocks() );
		// Buttons and other blocks: in the text as it will be saved. Only links, so nothing is added there.
		list.push( {
			html: L.hrefs( wp.data.select( 'core/editor' ).getEditedPostContent() ).map( function ( url ) {
				return '<a href="' + url.replace( /"/g, '&quot;' ) + '"></a>';
			} ).join( '' ),
			write: function () {},
		} );
		return list;
	}

	function LinksPanel() {
		var el = wp.element.createElement;
		var update = wp.element.useRef( null );
		var blocks = wp.data.useSelect( function ( select ) {
			return select( 'core/block-editor' ).getBlocks();
		}, [] );
		// The panel has no content while it is closed: the ref is called each time it opens.
		var mount = wp.element.useCallback( function ( box ) {
			update.current = box ? widget( box, blockSources, [ 'components-button is-secondary', 'components-button is-secondary is-small', 'components-button is-tertiary is-small' ] ) : null;
		}, [] );
		wp.element.useEffect( function () {
			if ( update.current ) {
				update.current();
			}
		}, [ blocks ] );
		return el( Panel, { name: 'seofa-links', title: __( 'Internal links (SEOfa)', 'seofa' ), className: 'seofa-links' }, el( 'div', { ref: mount } ) );
	}

	wp.plugins.registerPlugin( 'seofa-links', { render: LinksPanel } );
} )( window.SEOfaLinks, window.seofaLinksConfig );
