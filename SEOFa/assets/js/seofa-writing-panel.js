/**
 * SEOfa — Persian writing checker panel in the block editor (F4).
 *
 * Lists the suggestions of SEOfaWriting for the post title and the text of every block, each with
 * the text before and after. Nothing changes until the user clicks «Fix» or «Fix all».
 */
( function ( wp, W ) {
	'use strict';

	if ( ! wp || ! W || ! wp.plugins || ! wp.data ) {
		return;
	}

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useSelect = wp.data.useSelect;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var Button = wp.components.Button;
	var Panel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );

	if ( ! Panel ) {
		return;
	}

	var MAX_SHOWN = 30;

	// Blocks whose text is code or raw markup, not prose.
	var SKIP_BLOCKS = [ 'core/code', 'core/html', 'core/shortcode', 'core/preformatted' ];

	// Blocks that keep their texts in lists: attribute → the texts of one entry.
	var LIST_BLOCKS = {
		'rank-math/faq-block': { questions: [ 'title', 'content' ] },
		'rank-math/howto-block': { steps: [ 'title', 'content' ] },
		'core/table': { head: 'cells', body: 'cells', foot: 'cells' },
	};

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

	function toHtml( value ) {
		if ( value && typeof value.toHTMLString === 'function' ) {
			return value.toHTMLString();
		}
		return typeof value === 'string' ? value : '';
	}

	function richTextAttributes( name ) {
		var type = wp.blocks.getBlockType( name );
		if ( ! type || SKIP_BLOCKS.indexOf( name ) !== -1 ) {
			return [];
		}
		// The Classic block: posts written before the block editor are one block of plain HTML.
		if ( name === 'core/freeform' ) {
			return [ 'content' ];
		}
		return Object.keys( type.attributes || {} ).filter( function ( key ) {
			var a = type.attributes[ key ];
			return a.type === 'rich-text' || a.source === 'rich-text' || ( a.source === 'html' && a.type === 'string' );
		} );
	}

	/**
	 * Where the texts of a block are: [ [ 'content' ], [ 'questions', 0, 'title' ], … ].
	 */
	function textPaths( block ) {
		var paths = richTextAttributes( block.name ).map( function ( attr ) {
			return [ attr ];
		} );
		var lists = LIST_BLOCKS[ block.name ] || {};
		Object.keys( lists ).forEach( function ( attr ) {
			( block.attributes[ attr ] || [] ).forEach( function ( entry, i ) {
				if ( lists[ attr ] === 'cells' ) {
					( entry.cells || [] ).forEach( function ( cell, j ) {
						paths.push( [ attr, i, 'cells', j, 'content' ] );
					} );
					return;
				}
				lists[ attr ].forEach( function ( key ) {
					paths.push( [ attr, i, key ] );
				} );
			} );
		} );
		return paths;
	}

	function getIn( value, path ) {
		return path.reduce( function ( v, key ) {
			return v === undefined || v === null ? v : v[ key ];
		}, value );
	}

	/**
	 * A copy of value with the item at path replaced; value itself is not changed.
	 */
	function setIn( value, path, next ) {
		if ( ! path.length ) {
			return next;
		}
		var copy = Array.isArray( value ) ? value.slice() : Object.assign( {}, value );
		copy[ path[ 0 ] ] = setIn( value[ path[ 0 ] ], path.slice( 1 ), next );
		return copy;
	}

	/**
	 * Every piece of text the checker looks at, read from the current editor state.
	 */
	function sources( select ) {
		var list = [];
		var title = select( 'core/editor' ).getEditedPostAttribute( 'title' );
		if ( typeof title === 'string' && title ) {
			list.push( {
				key: 'title',
				html: title,
				write: function ( html ) {
					wp.data.dispatch( 'core/editor' ).editPost( { title: html } );
				},
			} );
		}

		var excerpt = select( 'core/editor' ).getEditedPostAttribute( 'excerpt' );
		if ( typeof excerpt === 'string' && excerpt ) {
			list.push( {
				key: 'excerpt',
				html: excerpt,
				write: function ( html ) {
					wp.data.dispatch( 'core/editor' ).editPost( { excerpt: html } );
				},
			} );
		}
		if ( window.SEOfaSeoFields ) {
			list = list.concat( window.SEOfaSeoFields.sources() );
		}

		( function walk( blocks ) {
			blocks.forEach( function ( block ) {
				textPaths( block ).forEach( function ( path ) {
					var value = getIn( block.attributes, path );
					var html = toHtml( value );
					if ( ! html ) {
						return;
					}
					list.push( {
						key: block.clientId + '/' + path.join( '.' ),
						html: html,
						write: function ( next ) {
							var RTD = wp.richText && wp.richText.RichTextData;
							var text = value && typeof value === 'object' && RTD ? RTD.fromHTMLString( next ) : next;
							// Read again: another text of the same list may have just been changed.
							var now = wp.data.select( 'core/block-editor' ).getBlockAttributes( block.clientId );
							var update = {};
							update[ path[ 0 ] ] = setIn( now[ path[ 0 ] ], path.slice( 1 ), text );
							wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( block.clientId, update );
						},
					} );
				} );
				walk( block.innerBlocks || [] );
			} );
		} )( select( 'core/block-editor' ).getBlocks() );

		return list;
	}

	function collect( select ) {
		var all = [];
		sources( select ).forEach( function ( src ) {
			W.suggest( src.html ).forEach( function ( s ) {
				all.push( { key: src.key + '#' + s.id, source: src.key, suggestion: s } );
			} );
		} );
		return all;
	}

	/**
	 * Applies suggestions, reading every text again first so the offsets are current.
	 */
	function fix( keys ) {
		sources( wp.data.select ).forEach( function ( src ) {
			var edits = [];
			W.suggest( src.html ).forEach( function ( s ) {
				if ( ! keys || keys.indexOf( src.key + '#' + s.id ) !== -1 ) {
					edits = edits.concat( s.edits );
				}
			} );
			if ( edits.length ) {
				src.write( W.apply( src.html, edits ) );
			}
		} );
	}

	// What the user ignored in the panel, also for the corrections on saving.
	var left = {};

	/** The sure corrections, made when the post is saved if the user turned that on. */
	function fixOnSave( edits, options ) {
		if ( options && ( options.isAutosave || options.isPreview ) ) {
			return edits;
		}
		var keys = collect( wp.data.select ).filter( function ( item ) {
			return item.suggestion.sure && ! left[ item.key ];
		} ).map( function ( item ) {
			return item.key;
		} );
		if ( ! keys.length ) {
			return edits;
		}
		fix( keys );
		// The editor has already collected what it saves: collect the corrected texts again.
		var editor = wp.data.select( 'core/editor' );
		var content = editor.getEditedPostContent();
		// As the editor itself does before it saves: otherwise the post still counts as changed afterwards.
		wp.data.dispatch( 'core/editor' ).editPost( { content: content }, { undoIgnore: true } );
		var next = Object.assign( {}, edits, { content: content } );
		[ 'title', 'excerpt' ].forEach( function ( key ) {
			var now = editor.getEditedPostAttribute( key );
			if ( typeof now === 'string' && now !== editor.getCurrentPostAttribute( key ) ) {
				next[ key ] = now;
			}
		} );
		wp.data.dispatch( 'core/notices' ).createInfoNotice(
			/* translators: %d: number of corrections. */
			sprintf( __( 'SEOfa made %d sure corrections in the Persian writing.', 'seofa' ), keys.length ),
			{ type: 'snackbar', id: 'seofa-writing-saved' }
		);
		return next;
	}

	if ( window.seofaWritingConfig && window.seofaWritingConfig.auto && wp.hooks ) {
		wp.hooks.addFilter( 'editor.preSavePost', 'seofa/writing', fixOnSave );
	}

	function Item( props ) {
		var s = props.item.suggestion;
		return el(
			'li',
			{ className: 'seofa-writing__item', style: { marginBottom: '12px' } },
			el( 'div', { style: { fontSize: '11px', opacity: 0.75 } }, ( PLACES[ props.item.source ] ? PLACES[ props.item.source ] + ' · ' : '' ) + ( LABELS[ s.rule ] || s.rule ) ),
			el( 'div', { dir: 'rtl', style: { textDecoration: 'line-through', opacity: 0.7 } }, s.before ),
			el( 'div', { dir: 'rtl' }, s.after ),
			el(
				'div',
				{ style: { display: 'flex', gap: '8px', marginTop: '4px' } },
				el( Button, { variant: 'secondary', size: 'small', onClick: props.onFix }, __( 'Fix', 'seofa' ) ),
				el( Button, { variant: 'tertiary', size: 'small', onClick: props.onIgnore }, __( 'Ignore', 'seofa' ) )
			)
		);
	}

	function WritingPanel() {
		var ignoredState = useState( {} );
		var ignored = ignoredState[ 0 ];
		var setIgnored = ignoredState[ 1 ];

		// Re-check only when the title or the blocks change, not on every editor update.
		var state = useSelect( function ( select ) {
			return {
				blocks: select( 'core/block-editor' ).getBlocks(),
				title: select( 'core/editor' ).getEditedPostAttribute( 'title' ),
				excerpt: select( 'core/editor' ).getEditedPostAttribute( 'excerpt' ),
				seo: window.SEOfaSeoFields ? window.SEOfaSeoFields.signature() : '',
			};
		}, [] );
		var all = wp.element.useMemo(
			function () {
				return collect( wp.data.select );
			},
			[ state.blocks, state.title, state.excerpt, state.seo ]
		);
		var items = all.filter( function ( item ) {
			return ! ignored[ item.key ];
		} );

		var body;
		if ( ! items.length ) {
			body = el( 'p', null, __( 'No suggestions. The Persian text looks fine.', 'seofa' ) );
		} else {
			body = [
				el(
					'p',
					{ key: 'count' },
					/* translators: %d: number of suggestions. */
					sprintf( __( 'Suggestions: %d', 'seofa' ), items.length )
				),
				el(
					Button,
					{
						key: 'all',
						variant: 'primary',
						onClick: function () {
							fix(
								items.map( function ( item ) {
									return item.key;
								} )
							);
						},
					},
					__( 'Fix all', 'seofa' )
				),
				el(
					'ul',
					{ key: 'list', style: { marginTop: '12px' } },
					items.slice( 0, MAX_SHOWN ).map( function ( item ) {
						return el( Item, {
							key: item.key,
							item: item,
							onFix: function () {
								fix( [ item.key ] );
							},
							onIgnore: function () {
								var next = Object.assign( {}, ignored );
								next[ item.key ] = true;
								left[ item.key ] = true;
								setIgnored( next );
							},
						} );
					} )
				),
			];
		}

		return el(
			Panel,
			{ name: 'seofa-writing', title: __( 'Persian writing (SEOfa)', 'seofa' ), className: 'seofa-writing' },
			body
		);
	}

	wp.plugins.registerPlugin( 'seofa-writing', { render: WritingPanel } );
} )( window.wp, window.SEOfaWriting );
