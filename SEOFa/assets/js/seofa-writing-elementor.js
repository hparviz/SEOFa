/**
 * SEOfa — Persian writing checker in the Elementor editor (F4).
 *
 * A «Persian writing» button in the corner of the editor opens a list of the suggestions of
 * SEOfaWriting for the page title and the text, textarea and text editor controls of every widget.
 * Fixes go through Elementor's own commands, so they show in the panel and Undo reverts them.
 * The DOM is built with textContent only: no text from the page is ever inserted as markup.
 */
( function ( W ) {
	'use strict';

	if ( ! W || ! window.wp || ! wp.i18n ) {
		return;
	}

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var MAX_SHOWN = 30;
	var TEXT_CONTROLS = [ 'text', 'textarea', 'wysiwyg' ];
	var ignored = {};
	var open = false;
	var root;
	var toggle;
	var panel;

	var LABELS = {
		mi: __( 'Zero-width non-joiner after «می»', 'seofa' ),
		plural: __( 'Zero-width non-joiner before «ها» or «ترین»', 'seofa' ),
		suffix: __( 'Zero-width non-joiner before «ای», «اند» or «تر»', 'seofa' ),
		letters: __( 'Arabic letters «ي» or «ك»', 'seofa' ),
		punct: __( 'Spacing around punctuation', 'seofa' ),
		quotes: __( 'Persian quotation marks «»', 'seofa' ),
	};

	function ready() {
		return window.elementor && window.$e && elementor.documents && elementor.documents.getCurrent && elementor.documents.getCurrent();
	}

	function textControls( container ) {
		var controls = ( container.settings && container.settings.controls ) || {};
		return Object.keys( controls ).filter( function ( key ) {
			var c = controls[ key ];
			return c && TEXT_CONTROLS.indexOf( c.type ) !== -1 && typeof container.settings.get( key ) === 'string';
		} );
	}

	function setting( container, key, label ) {
		return {
			key: ( container.id || 'document' ) + '/' + key,
			label: label,
			html: container.settings.get( key ),
			write: function ( next ) {
				var settings = {};
				settings[ key ] = next;
				$e.run( 'document/elements/settings', { container: container, settings: settings, options: { external: true } } );
			},
		};
	}

	function sources() {
		var list = [];
		var doc = elementor.documents.getCurrent();
		var page = doc.container;
		if ( page && page.settings && typeof page.settings.get( 'post_title' ) === 'string' && page.settings.get( 'post_title' ) ) {
			list.push( setting( page, 'post_title', __( 'Title', 'seofa' ) ) );
		}

		( function walk( children ) {
			( children || [] ).forEach( function ( c ) {
				if ( c.model && c.model.get( 'elType' ) === 'widget' ) {
					var name = c.label || c.model.get( 'widgetType' );
					textControls( c ).forEach( function ( key ) {
						if ( c.settings.get( key ) ) {
							list.push( setting( c, key, name ) );
						}
					} );
				}
				walk( c.children );
			} );
		} )( page ? page.children : [] );

		return list;
	}

	function collect() {
		var all = [];
		sources().forEach( function ( src ) {
			W.suggest( src.html ).forEach( function ( s ) {
				var key = src.key + '#' + s.id;
				if ( ! ignored[ key ] ) {
					all.push( { key: key, source: src.label, suggestion: s } );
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

	function node( tag, text, style, attrs ) {
		var el = document.createElement( tag );
		if ( text ) {
			el.textContent = text;
		}
		if ( style ) {
			el.style.cssText = style;
		}
		Object.keys( attrs || {} ).forEach( function ( k ) {
			el.setAttribute( k, attrs[ k ] );
		} );
		return el;
	}

	function button( text, primary, onClick ) {
		var b = node(
			'button',
			text,
			'cursor:pointer;border-radius:3px;padding:4px 10px;font-size:12px;border:1px solid #93003c;' +
				( primary ? 'background:#93003c;color:#fff;' : 'background:#fff;color:#93003c;' ),
			{ type: 'button' }
		);
		b.addEventListener( 'click', onClick );
		return b;
	}

	function build() {
		root = node( 'div', '', 'position:fixed;bottom:16px;right:16px;z-index:99999;font-family:inherit;direction:' + ( 'rtl' === getComputedStyle( document.body ).direction ? 'rtl' : 'ltr' ) + ';', { id: 'seofa-writing-elementor' } );
		panel = node( 'div', '', 'display:none;width:320px;max-height:60vh;overflow:auto;background:#fff;color:#1f2124;border-radius:6px;box-shadow:0 4px 20px rgba(0,0,0,.25);padding:12px;margin-bottom:8px;font-size:13px;' );
		toggle = node( 'button', '', 'cursor:pointer;background:#1f2124;color:#fff;border:0;border-radius:20px;padding:8px 14px;font-size:12px;box-shadow:0 2px 8px rgba(0,0,0,.3);', { type: 'button' } );
		toggle.addEventListener( 'click', function () {
			open = ! open;
			render();
		} );
		root.appendChild( panel );
		root.appendChild( toggle );
		document.body.appendChild( root );
	}

	function render() {
		if ( ! ready() ) {
			return;
		}
		if ( ! root ) {
			build();
		}
		var items = collect();
		/* translators: %d: number of suggestions. */
		toggle.textContent = sprintf( __( 'Persian writing (SEOfa): %d', 'seofa' ), items.length );
		panel.style.display = open ? 'block' : 'none';
		if ( ! open ) {
			return;
		}

		panel.textContent = '';
		if ( ! items.length ) {
			panel.appendChild( node( 'p', __( 'No suggestions. The Persian text looks fine.', 'seofa' ), 'margin:0;' ) );
			return;
		}
		panel.appendChild(
			button( __( 'Fix all', 'seofa' ), true, function () {
				fix(
					items.map( function ( item ) {
						return item.key;
					} )
				);
			} )
		);
		items.slice( 0, MAX_SHOWN ).forEach( function ( item ) {
			var s = item.suggestion;
			var row = node( 'div', '', 'margin-top:12px;padding-top:8px;border-top:1px solid #eee;' );
			row.appendChild( node( 'div', item.source + ' · ' + ( LABELS[ s.rule ] || s.rule ), 'font-size:11px;opacity:.7;' ) );
			row.appendChild( node( 'div', s.before, 'text-decoration:line-through;opacity:.7;', { dir: 'rtl' } ) );
			row.appendChild( node( 'div', s.after, '', { dir: 'rtl' } ) );
			var actions = node( 'div', '', 'margin-top:4px;display:flex;gap:6px;' );
			actions.appendChild(
				button( __( 'Fix', 'seofa' ), false, function () {
					fix( [ item.key ] );
				} )
			);
			actions.appendChild(
				button( __( 'Ignore', 'seofa' ), false, function () {
					ignored[ item.key ] = true;
					render();
				} )
			);
			row.appendChild( actions );
			panel.appendChild( row );
		} );
	}

	// Elementor has no single "content changed" event for all widgets: re-check every few seconds,
	// and right away after every Elementor command (edits, undo, redo).
	setInterval( render, 3000 );
	window.addEventListener( 'load', function () {
		if ( window.$e && $e.commands && typeof $e.commands.on === 'function' ) {
			if ( window.seofaWritingConfig && window.seofaWritingConfig.auto ) {
				$e.commands.on( 'run:before', function ( component, command ) {
					// Not «document/save/auto», which runs while the user is typing.
					if ( [ 'document/save/default', 'document/save/update', 'document/save/publish', 'document/save/draft' ].indexOf( command ) !== -1 && ready() ) {
						fix(
							collect().filter( function ( item ) {
								return item.suggestion.sure;
							} ).map( function ( item ) {
								return item.key;
							} )
						);
					}
				} );
			}
			$e.commands.on( 'run:after', function () {
				setTimeout( render, 50 );
			} );
		}
		render();
	} );
} )( window.SEOfaWriting );
