/**
 * SEOfa — Persian writing checker in the classic editor (F4).
 *
 * Fills the «Persian writing (SEOfa)» meta box with the suggestions of SEOfaWriting for the title
 * and the content (Visual or Text tab). Nothing changes until the user clicks «Fix» or «Fix all».
 * The page builds its DOM with textContent only: no HTML from the post is ever inserted as markup.
 */
( function ( W ) {
	'use strict';

	var box = document.getElementById( 'seofa-writing-box' );
	if ( ! box || ! W || ! window.wp || ! wp.i18n ) {
		return;
	}

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var MAX_SHOWN = 30;
	var ignored = {};
	var timer = null;

	var LABELS = {
		mi: __( 'Zero-width non-joiner after «می»', 'seofa' ),
		plural: __( 'Zero-width non-joiner before «ها» or «ترین»', 'seofa' ),
		suffix: __( 'Zero-width non-joiner before «ای», «اند» or «تر»', 'seofa' ),
		letters: __( 'Arabic letters «ي» or «ك»', 'seofa' ),
		punct: __( 'Spacing around punctuation', 'seofa' ),
		quotes: __( 'Persian quotation marks «»', 'seofa' ),
	};

	function visualEditor() {
		var ed = window.tinymce && window.tinymce.get( 'content' );
		return ed && ! ed.isHidden() ? ed : null;
	}

	function notify( el ) {
		if ( el ) {
			el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	}

	function sources() {
		var list = [];
		var title = document.getElementById( 'title' );
		if ( title && title.value ) {
			list.push( {
				key: 'title',
				html: title.value,
				write: function ( next ) {
					title.value = next;
					notify( title );
				},
			} );
		}

		var ed = visualEditor();
		var textarea = document.getElementById( 'content' );
		var content = ed ? ed.getContent() : textarea ? textarea.value : '';
		if ( content ) {
			list.push( {
				key: 'content',
				html: content,
				write: function ( next ) {
					if ( ed ) {
						// Save the text as it is now, so one Undo takes back only this
						// fix (text set by a script or a paste may have no undo level).
						ed.undoManager.add();
						ed.undoManager.transact( function () {
							ed.setContent( next );
						} );
						ed.save();
						ed.fire( 'change' );
					} else {
						textarea.value = next;
					}
					notify( textarea );
				},
			} );
		}
		return list;
	}

	function collect() {
		var all = [];
		sources().forEach( function ( src ) {
			W.suggest( src.html ).forEach( function ( s ) {
				var key = src.key + '#' + s.id;
				if ( ! ignored[ key ] ) {
					all.push( { key: key, suggestion: s } );
				}
			} );
		} );
		return all;
	}

	function fix( keys ) {
		sources().forEach( function ( src ) {
			var edits = [];
			W.suggest( src.html ).forEach( function ( s ) {
				if ( keys.indexOf( src.key + '#' + s.id ) !== -1 ) {
					edits = edits.concat( s.edits );
				}
			} );
			if ( edits.length ) {
				src.write( W.apply( src.html, edits ) );
			}
		} );
		render();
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
		var b = node( 'button', text, { type: 'button', class: 'button ' + cls } );
		b.addEventListener( 'click', onClick );
		return b;
	}

	function render() {
		var items = collect();
		box.textContent = '';

		if ( ! items.length ) {
			box.appendChild( node( 'p', __( 'No suggestions. The Persian text looks fine.', 'seofa' ) ) );
			return;
		}

		/* translators: %d: number of suggestions. */
		box.appendChild( node( 'p', sprintf( __( 'Suggestions: %d', 'seofa' ), items.length ) ) );
		box.appendChild(
			button( __( 'Fix all', 'seofa' ), 'button-primary', function () {
				fix(
					items.map( function ( item ) {
						return item.key;
					} )
				);
			} )
		);

		var ul = node( 'ul' );
		items.slice( 0, MAX_SHOWN ).forEach( function ( item ) {
			var s = item.suggestion;
			var li = node( 'li', '', { style: 'margin:12px 0;' } );
			li.appendChild( node( 'div', LABELS[ s.rule ] || s.rule, { style: 'font-size:11px;opacity:.75;' } ) );
			li.appendChild( node( 'div', s.before, { dir: 'rtl', style: 'text-decoration:line-through;opacity:.7;' } ) );
			li.appendChild( node( 'div', s.after, { dir: 'rtl' } ) );
			var actions = node( 'div', '', { style: 'margin-top:4px;display:flex;gap:6px;' } );
			actions.appendChild(
				button( __( 'Fix', 'seofa' ), 'button-small', function () {
					fix( [ item.key ] );
				} )
			);
			actions.appendChild(
				button( __( 'Ignore', 'seofa' ), 'button-small button-link', function () {
					ignored[ item.key ] = true;
					render();
				} )
			);
			li.appendChild( actions );
			ul.appendChild( li );
		} );
		box.appendChild( ul );
	}

	function later() {
		clearTimeout( timer );
		timer = setTimeout( render, 600 );
	}

	var watched = null;
	function watchEditor( ed ) {
		if ( ed && ed.id === 'content' && ed !== watched ) {
			watched = ed;
			ed.on( 'keyup change SetContent', later );
			later();
		}
	}

	[ 'title', 'content' ].forEach( function ( id ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.addEventListener( 'input', later );
		}
	} );
	if ( window.jQuery ) {
		window.jQuery( document ).on( 'tinymce-editor-init', function ( event, ed ) {
			watchEditor( ed );
		} );
	}
	// TinyMCE may start before or after this script: look for it for a while.
	var tries = 0;
	var finder = setInterval( function () {
		watchEditor( window.tinymce && window.tinymce.get( 'content' ) );
		if ( watched || ++tries > 30 ) {
			clearInterval( finder );
		}
	}, 500 );
	// Switching between the Visual and Text tabs changes where the content lives.
	document.addEventListener( 'click', function ( e ) {
		if ( e.target && /^content-(html|tmce)$/.test( e.target.id || '' ) ) {
			later();
		}
	} );

	render();
} )( window.SEOfaWriting );
