/**
 * SEOfa — Persian writing checker in the classic editor and on the edit page of categories and tags (F4).
 *
 * Fills the «Persian writing (SEOfa)» meta box with the suggestions of SEOfaWriting for the title,
 * the content and the excerpt or product short description (Visual or Text tab), or the name and the
 * description of a category, and the SEO title and meta description. Nothing changes until the user clicks «Fix» or «Fix all».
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
	var IS_TERM = !! document.getElementById( 'edittag' );
	var TITLE = IS_TERM ? 'name' : 'title';
	// Yoast SEO keeps the name of the description field when it makes an editor of it; Rank Math does not.
	var EDITORS = IS_TERM ? [ 'description', 'rank_math_description_editor' ] : [ 'content', 'excerpt' ];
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

	// Where a suggestion is, when it is not in the title or the content.
	var PLACES = {
		excerpt: __( 'Short description', 'seofa' ),
		'seo-title': __( 'SEO title', 'seofa' ),
		'seo-description': __( 'Meta description', 'seofa' ),
	};

	function visualEditor( id ) {
		var ed = window.tinymce && window.tinymce.get( id );
		// Until it has started, the editor is empty and the text is still in the textarea.
		return ed && ed.initialized && ! ed.isHidden() ? ed : null;
	}

	function notify( el ) {
		if ( el ) {
			el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	}

	/**
	 * The text of one of EDITORS, from its visual editor or its textarea.
	 */
	function editorSource( id ) {
		var ed = visualEditor( id );
		var textarea = document.getElementById( id );
		var text = ed ? ed.getContent() : textarea ? textarea.value : '';
		return text && {
			key: id,
			html: text,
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
		};
	}

	function sources() {
		var list = [];
		var title = document.getElementById( TITLE );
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

		EDITORS.forEach( function ( id ) {
			var src = editorSource( id );
			if ( src ) {
				list.push( src );
			}
		} );
		if ( window.SEOfaSeoFields ) {
			list = list.concat( window.SEOfaSeoFields.sources() );
		}
		return list;
	}

	function collect() {
		var all = [];
		sources().forEach( function ( src ) {
			W.suggest( src.html ).forEach( function ( s ) {
				var key = src.key + '#' + s.id;
				if ( ! ignored[ key ] ) {
					all.push( { key: key, source: src.key, suggestion: s } );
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
			li.appendChild( node( 'div', ( PLACES[ item.source ] ? PLACES[ item.source ] + ' · ' : '' ) + ( LABELS[ s.rule ] || s.rule ), { style: 'font-size:11px;opacity:.75;' } ) );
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

	var watched = [];
	function watchEditor( ed ) {
		if ( ed && EDITORS.indexOf( ed.id ) !== -1 && watched.indexOf( ed ) === -1 ) {
			watched.push( ed );
			ed.on( 'keyup change SetContent', later );
			later();
		}
	}

	// The SEO plugin's store may be created after this script.
	var seoWatched = false;
	function watchSeoFields() {
		if ( seoWatched || ! window.SEOfaSeoFields || ! wp.data || typeof wp.data.subscribe !== 'function' ) {
			return;
		}
		seoWatched = true;
		var last = '';
		wp.data.subscribe( function () {
			var now = window.SEOfaSeoFields.signature();
			if ( now !== last ) {
				last = now;
				later();
			}
		} );
		later();
	}

	[ TITLE ].concat( EDITORS ).forEach( function ( id ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.addEventListener( 'input', later );
		}
	} );
	if ( window.jQuery ) {
		window.jQuery( document ).on( 'tinymce-editor-init', function ( event, ed ) {
			watchEditor( ed );
			later();
		} );
	}
	// TinyMCE may start before or after this script: look for it for a while.
	var tries = 0;
	var finder = setInterval( function () {
		EDITORS.forEach( function ( id ) {
			watchEditor( window.tinymce && window.tinymce.get( id ) );
		} );
		watchSeoFields();
		if ( ++tries > 30 ) {
			clearInterval( finder );
		}
	}, 500 );
	// Switching between the Visual and Text tabs changes where the content lives.
	document.addEventListener( 'click', function ( e ) {
		if ( e.target && /-(html|tmce)$/.test( e.target.id || '' ) && EDITORS.indexOf( e.target.id.replace( /-\w+$/, '' ) ) !== -1 ) {
			later();
		}
	} );

	if ( window.seofaWritingConfig && window.seofaWritingConfig.auto ) {
		// Before the handlers of the page, which read the texts.
		document.addEventListener( 'submit', function ( e ) {
			if ( e.target && [ 'post', 'edittag' ].indexOf( e.target.id ) !== -1 ) {
				fix(
					collect().filter( function ( item ) {
						return item.suggestion.sure;
					} ).map( function ( item ) {
						return item.key;
					} )
				);
			}
		}, true );
	}

	render();
} )( window.SEOfaWriting );
