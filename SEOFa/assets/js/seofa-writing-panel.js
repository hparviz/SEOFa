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

	var LABELS = {
		mi: __( 'Zero-width non-joiner after «می»', 'seofa' ),
		plural: __( 'Zero-width non-joiner before «ها» or «ترین»', 'seofa' ),
		suffix: __( 'Zero-width non-joiner before «ای», «ی» or «تر»', 'seofa' ),
		letters: __( 'Arabic letters «ي» or «ك»', 'seofa' ),
		punct: __( 'Spacing around punctuation', 'seofa' ),
		quotes: __( 'Persian quotation marks «»', 'seofa' ),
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

		( function walk( blocks ) {
			blocks.forEach( function ( block ) {
				richTextAttributes( block.name ).forEach( function ( attr ) {
					var value = block.attributes[ attr ];
					var html = toHtml( value );
					if ( ! html ) {
						return;
					}
					list.push( {
						key: block.clientId + '/' + attr,
						html: html,
						write: function ( next ) {
							var RTD = wp.richText && wp.richText.RichTextData;
							var update = {};
							update[ attr ] = value && typeof value === 'object' && RTD ? RTD.fromHTMLString( next ) : next;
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

	function Item( props ) {
		var s = props.item.suggestion;
		return el(
			'li',
			{ className: 'seofa-writing__item', style: { marginBottom: '12px' } },
			el( 'div', { style: { fontSize: '11px', opacity: 0.75 } }, LABELS[ s.rule ] || s.rule ),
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
			};
		}, [] );
		var all = wp.element.useMemo(
			function () {
				return collect( wp.data.select );
			},
			[ state.blocks, state.title ]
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
