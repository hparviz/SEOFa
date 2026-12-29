/**
 * SEOfa — the site check and the backups (SEOfa page in the dashboard).
 *
 * The check reads the posts in small groups and finds the mistakes in the browser; nothing changes. A
 * correction reads the post again, sends only the small edits, and the server stores the old text first
 * (class-site-content.php, class-backups.php). The DOM is built with textContent only.
 */
( function ( W, B, config ) {
	'use strict';

	var app = document.getElementById( 'seofa-app' );
	if ( ! app || ! W || ! B || ! config || ! window.wp || ! wp.i18n ) {
		return;
	}

	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var PAGE = 50;

	var RULES = {
		mi: __( 'Zero-width non-joiner after «می»', 'seofa' ),
		plural: __( 'Zero-width non-joiner before «ها» or «ترین»', 'seofa' ),
		suffix: __( 'Zero-width non-joiner before «ای», «اند» or «تر»', 'seofa' ),
		letters: __( 'Arabic letters «ي» or «ك»', 'seofa' ),
		punct: __( 'Spacing around punctuation', 'seofa' ),
		quotes: __( 'Persian quotation marks «»', 'seofa' ),
	};

	var RESULTS = {
		done: __( 'Done', 'seofa' ),
		same: __( 'Nothing to change', 'seofa' ),
		already: __( 'Already restored', 'seofa' ),
		gone: __( 'It no longer exists', 'seofa' ),
		denied: __( 'You may not edit this', 'seofa' ),
		twin: __( 'Another category or tag already has this name: merge them first', 'seofa' ),
		locked: __( 'Someone is editing this post now', 'seofa' ),
		changed: __( 'Edited after the correction', 'seofa' ),
		unsafe: __( 'Skipped for safety: open it in the editor', 'seofa' ),
		failed: __( 'Could not be saved', 'seofa' ),
	};

	function number( n ) {
		try {
			return n.toLocaleString( config.locale );
		} catch ( e ) {
			return String( n );
		}
	}

	/** el( 'a', { href: '…' }, 'text', child, … ) */
	function el( tag, props ) {
		var node = document.createElement( tag );
		Object.keys( props || {} ).forEach( function ( key ) {
			if ( key.indexOf( 'on' ) === 0 ) {
				node.addEventListener( key.slice( 2 ), props[ key ] );
			} else if ( key in node && key !== 'list' ) {
				node[ key ] = props[ key ];
			} else {
				node.setAttribute( key, props[ key ] );
			}
		} );
		Array.prototype.slice.call( arguments, 2 ).forEach( function ( child ) {
			if ( child !== null && child !== undefined && child !== false ) {
				node.appendChild( typeof child === 'object' ? child : document.createTextNode( String( child ) ) );
			}
		} );
		return node;
	}

	function button( label, onclick, primary ) {
		return el( 'button', { type: 'button', className: 'button' + ( primary ? ' button-primary' : '' ), onclick: onclick }, label );
	}

	function head( icon, title, text ) {
		return el( 'header', { className: 'seofa-card-head' },
			el( 'span', { className: 'dashicons ' + icon, 'aria-hidden': 'true' } ),
			el( 'div', {}, el( 'h2', {}, title ), text && el( 'p', {}, text ) )
		);
	}

	function show( node ) {
		var children = Array.prototype.slice.call( arguments, 1 );
		node.textContent = '';
		children.forEach( function ( child ) {
			if ( child ) {
				node.appendChild( child );
			}
		} );
	}

	/** Rows with a «Show more» button, PAGE at a time. */
	function table( headings, rows, toRow ) {
		var body = el( 'tbody' );
		var more = button( __( 'Show more', 'seofa' ), add );
		var at = 0;
		function add() {
			rows.slice( at, at + PAGE ).forEach( function ( row ) {
				body.appendChild( toRow( row ) );
			} );
			at += PAGE;
			more.hidden = at >= rows.length;
		}
		add();
		return el( 'div', {},
			el( 'table', { className: 'seofa-table' },
				el( 'thead', {}, headings.reduce( function ( tr, h ) {
					tr.appendChild( el( 'th', { scope: 'col' }, h ) );
					return tr;
				}, el( 'tr' ) ) ),
				body
			),
			el( 'p', {}, more )
		);
	}

	function request( action, payload, again ) {
		var url = config.rest + action; // Without pretty permalinks the address already has a «?».
		return fetch( url + ( url.indexOf( '?' ) < 0 ? '?' : '&' ) + '_locale=user', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
			body: JSON.stringify( payload || {} ),
		} ).then( function ( res ) {
			if ( res.status === 401 || res.status === 403 ) {
				throw new Error( 'session' );
			}
			if ( ! res.ok ) {
				throw new Error( 'server' );
			}
			return res.json();
		} ).catch( function ( e ) {
			// A slow server drops a request now and then: try once more.
			if ( again || e.message === 'session' ) {
				throw e;
			}
			return request( action, payload, true );
		} );
	}

	function errorText( e ) {
		return e && e.message === 'session' ? __( 'You were logged out. Reload the page and log in again.', 'seofa' ) : __( 'The server did not answer. Reload the page and try again.', 'seofa' );
	}

	var busy = false;
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( busy ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	/** Work through a list in groups, `lines` groups at a time. work( group ) returns a promise. */
	function inGroups( list, size, work, progress, lines ) {
		var at = 0;
		var done = 0;
		var stopped = false;
		busy = true;
		progress( 0, list.length );
		function next() {
			if ( stopped || at >= list.length ) {
				return Promise.resolve();
			}
			var group = list.slice( at, at + size );
			at += group.length;
			return work( group ).then( function () {
				done += group.length;
				progress( done, list.length );
				return next();
			}, function ( e ) {
				stopped = true;
				throw e;
			} );
		}
		var running = [];
		for ( var i = 0; i < ( lines || 1 ); i++ ) {
			running.push( next() );
		}
		var promise = Promise.all( running );
		var end = function () {
			busy = false;
		};
		promise.then( end, end );
		return {
			promise: promise,
			stop: function () {
				stopped = true;
			},
		};
	}

	function progressBar( label ) {
		var bar = el( 'progress', { max: 1, value: 0, 'aria-label': label } );
		var text = el( 'span', { role: 'status' } );
		var stop = button( __( 'Stop', 'seofa' ), function () {} );
		return {
			node: el( 'div', {}, el( 'p', {}, label ), bar, el( 'div', { className: 'seofa-row' }, text, stop ) ),
			update: function ( done, all ) {
				bar.max = all || 1;
				bar.value = done;
				/* translators: 1: number done, 2: number in total */
				text.textContent = sprintf( __( '%1$s of %2$s', 'seofa' ), number( done ), number( all ) );
			},
			onStop: function ( fn ) {
				stop.addEventListener( 'click', function () {
					stop.disabled = true;
					fn();
				} );
			},
		};
	}

	/* ------------------------------------------------------------------ Site check */

	var items = [];
	var chosen = {};
	Object.keys( RULES ).forEach( function ( rule ) {
		chosen[ rule ] = true;
	} );

	/** The corrections to make: of the chosen rules, and only the sure ones when the user wants that. */
	function suggester( onlySure ) {
		return function ( text ) {
			return W.suggest( text ).filter( function ( s ) {
				return chosen[ s.rule ] && ( s.sure || ! onlySure );
			} );
		};
	}

	/** What the checker finds in one post, without its text. */
	function examine( data ) {
		var item = { id: data.id, title: data.title, type: data.type, status: data.status, edit: data.edit, seo: data.seo, empty: data.empty, found: [], skipped: 0 };
		data.fields.forEach( function ( field ) {
			if ( field.copy ) {
				return;
			}
			var result = B.check( field.text );
			item.skipped += result.skipped;
			result.suggestions.forEach( function ( s ) {
				item.found.push( { rule: s.rule, sure: s.sure, phrase: s.phrase.trim(), fixed: s.fixed.trim(), before: s.before, after: s.after } );
			} );
		} );
		return item;
	}

	function count( item, onlySure ) {
		return item.found.filter( function ( f ) {
			return chosen[ f.rule ] && ( f.sure || ! onlySure );
		} ).length;
	}

	function statusPill( status ) {
		var names = { draft: __( 'Draft', 'seofa' ), pending: __( 'Pending', 'seofa' ), private: __( 'Private', 'seofa' ), future: __( 'Scheduled', 'seofa' ) };
		return names[ status ] ? el( 'span', { className: 'seofa-pill is-draft' }, names[ status ] ) : null;
	}

	function titleCell( item ) {
		return el( 'td', {}, el( 'a', { href: item.edit, target: '_blank', rel: 'noopener' }, item.title ), ' ', statusPill( item.status ), el( 'small', {}, item.type ) );
	}

	function start( message ) {
		show( app, el( 'section', { className: 'seofa-card' },
			head( 'dashicons-search', __( 'Check the whole site', 'seofa' ), __( 'Finds Persian writing mistakes and missing SEO fields in all posts, pages, products, categories and tags. The check changes nothing.', 'seofa' ) ),
			message && el( 'p', { className: 'seofa-bad', role: 'alert' }, message ),
			button( __( 'Check the whole site', 'seofa' ), scan, true )
		) );
	}

	function scan() {
		var bar = progressBar( __( 'Checking…', 'seofa' ) );
		show( app, el( 'section', { className: 'seofa-card' }, bar.node ) );
		items = [];
		request( 'ids' ).then( function ( ids ) {
			var job = inGroups( ids, config.batch, function ( group ) {
				return request( 'items', { ids: group } ).then( function ( list ) {
					list.forEach( function ( data ) {
						items.push( examine( data ) );
					} );
				} );
			}, bar.update, 2 );
			bar.onStop( job.stop );
			return job.promise;
		} ).then( function () {
			results();
		} ).catch( function ( e ) {
			start( errorText( e ) );
		} );
	}

	/** Correct posts and categories, then show the results again. */
	function fix( list, onlySure ) {
		var suggest = suggester( onlySure );
		var bar = progressBar( __( 'Correcting… Keep this page open.', 'seofa' ) );
		var run = '';
		var log = { done: 0, changes: 0, problems: [] };
		show( app, el( 'section', { className: 'seofa-card' }, bar.node ) );
		window.scrollTo( 0, 0 );
		var byId = {};
		list.forEach( function ( item ) {
			byId[ item.id ] = item;
		} );
		var queue = list.slice();
		var job = inGroups( queue, config.batch, function ( group ) {
			// Read the posts again: they may have been edited since the check.
			return request( 'items', { ids: group.map( function ( item ) {
				return item.id;
			} ) } ).then( function ( fresh ) {
				var posts = [];
				fresh.forEach( function ( data ) {
					var total = 0;
					var fields = [];
					data.fields.forEach( function ( field ) {
						var result = B.check( field.text, suggest );
						if ( result.edits.length ) {
							total += field.copy ? 0 : result.suggestions.length;
							fields.push( { key: field.key, md5: field.md5, edits: B.toBytes( field.text, result.edits ) } );
						}
					} );
					if ( total ) {
						posts.push( { id: data.id, count: total, fields: fields } );
					}
				} );
				// Not tried again: when the answer is lost, the correction may have been made.
				return posts.length ? request( 'fix', { run: run, posts: posts }, true ).then( function ( answer ) {
					run = answer.run;
					var good = [];
					posts.forEach( function ( post ) {
						var result = answer.results[ post.id ] || 'failed';
						if ( result === 'later' ) {
							queue.push( byId[ post.id ] );
							return;
						}
						if ( result === 'done' || result === 'same' ) {
							log.done += result === 'done' ? 1 : 0;
							log.changes += result === 'done' ? post.count : 0;
							good.push( post.id );
						} else {
							log.problems.push( [ byId[ post.id ], RESULTS[ result === 'changed' ? 'failed' : result ] || RESULTS.failed ] );
						}
					} );
					return good.length ? request( 'items', { ids: good } ).then( function ( after ) {
						after.forEach( function ( data ) {
							items[ items.indexOf( byId[ data.id ] ) ] = examine( data );
						} );
					} ) : null;
				} ) : null;
			} );
		}, bar.update );
		bar.onStop( job.stop );
		job.promise.then( function () {
			results( log );
		} ).catch( function ( e ) {
			log.error = errorText( e );
			results( log );
		} );
	}

	function report( log ) {
		if ( ! log ) {
			return null;
		}
		var node = el( 'section', { className: 'seofa-card', role: 'status' },
			head( 'dashicons-yes-alt',
				/* translators: 1: number of corrections, 2: number of posts and categories */
				sprintf( __( '%1$s corrections in %2$s items were saved', 'seofa' ), number( log.changes ), number( log.done ) ),
				__( 'The old texts are in the backups. If you use a cache plugin, clear the cache now.', 'seofa' ) ),
			log.error && el( 'p', { className: 'seofa-bad' }, log.error ),
			log.done ? el( 'p', {}, el( 'a', { className: 'button', href: config.backups }, __( 'Backups and restore', 'seofa' ) ) ) : null
		);
		if ( log.problems.length ) {
			node.appendChild( el( 'h3', {}, __( 'Not corrected', 'seofa' ) ) );
			node.appendChild( table( [ __( 'Title', 'seofa' ), __( 'Reason', 'seofa' ) ], log.problems, function ( p ) {
				return el( 'tr', {}, titleCell( p[ 0 ] ), el( 'td', {}, p[ 1 ] ) );
			} ) );
		}
		return node;
	}

	function results( log ) {
		var writing = el( 'div' );
		show( app, report( log ), writing, seoCard(), imagesCard() );
		drawWriting( writing );
	}

	function drawWriting( node ) {
		var totals = {};
		var groups = {};
		var skipped = [];
		items.forEach( function ( item ) {
			if ( item.skipped ) {
				skipped.push( item );
			}
			item.found.forEach( function ( f ) {
				totals[ f.rule ] = ( totals[ f.rule ] || 0 ) + 1;
				if ( ! chosen[ f.rule ] ) {
					return;
				}
				var key = f.rule + ' ' + f.phrase;
				var g = groups[ key ] = groups[ key ] || { rule: f.rule, sure: true, phrase: f.phrase, fixed: f.fixed, before: f.before, after: f.after, n: 0, posts: {} };
				if ( ! f.sure && g.sure ) {
					g.sure = false;
					g.before = f.before;
				}
				g.n++;
				g.posts[ item.id ] = true;
			} );
		} );
		var list = Object.keys( groups ).map( function ( key ) {
			return groups[ key ];
		} ).sort( function ( a, b ) {
			return b.n - a.n;
		} );
		var todo = items.filter( function ( item ) {
			return count( item ) > 0;
		} ).sort( function ( a, b ) {
			return count( b ) - count( a );
		} );
		var sum = function ( onlySure ) {
			return todo.reduce( function ( n, item ) {
				return n + count( item, onlySure );
			}, 0 );
		};
		var all = sum();
		var sure = sum( true );
		var fixButton = function ( label, onlySure, primary ) {
			var these = todo.filter( function ( item ) {
				return count( item, onlySure ) > 0;
			} );
			return button( label, function () {
				/* translators: 1: number of corrections, 2: number of posts and categories */
				if ( window.confirm( sprintf( __( 'Save %1$s corrections in %2$s items? The old texts are stored first, and you can restore them.', 'seofa' ), number( onlySure ? sure : all ), number( these.length ) ) ) ) {
					fix( these, onlySure );
				}
			}, primary );
		};

		var stats = el( 'div', { className: 'seofa-stats' },
			el( 'div', {}, el( 'strong', {}, number( items.length ) ), __( 'checked', 'seofa' ) ),
			el( 'div', {}, el( 'strong', {}, number( todo.length ) ), __( 'with corrections', 'seofa' ) ),
			el( 'div', {}, el( 'strong', {}, number( sure ) ), __( 'sure corrections', 'seofa' ) ),
			el( 'div', {}, el( 'strong', {}, number( all - sure ) ), __( 'need a look', 'seofa' ) )
		);

		var rules = el( 'fieldset', { className: 'seofa-rules' }, el( 'legend', {}, __( 'Correct these:', 'seofa' ) ) );
		Object.keys( RULES ).forEach( function ( rule ) {
			if ( totals[ rule ] ) {
				rules.appendChild( el( 'label', {}, el( 'input', { type: 'checkbox', checked: chosen[ rule ], onchange: function () {
					chosen[ rule ] = this.checked;
					drawWriting( node );
				} } ), ' ', el( 'bdi', {}, RULES[ rule ] ), ' (' + number( totals[ rule ] ) + ')' ) );
			}
		} );

		var card = el( 'section', { className: 'seofa-card' },
			head( 'dashicons-editor-spellcheck', __( 'Persian writing', 'seofa' ), __( 'Look through the corrections that need a look, and click «Ignore» for one that is wrong on your site.', 'seofa' ) ),
			stats,
			Object.keys( totals ).length ? rules : null,
			el( 'div', { className: 'seofa-row' },
				todo.length ? null : el( 'p', {}, __( 'No corrections: the Persian text looks right.', 'seofa' ) ),
				/* translators: %s: number of corrections */
				sure ? fixButton( sprintf( __( 'Fix the sure ones (%s)', 'seofa' ), number( sure ) ), true, true ) : null,
				/* translators: %s: number of corrections */
				all > sure ? fixButton( sprintf( __( 'Fix all, also those that need a look (%s)', 'seofa' ), number( all ) ), false, false ) : null,
				button( __( 'Check again', 'seofa' ), scan )
			)
		);
		show( node, card );
		if ( ! todo.length && ! skipped.length ) {
			return;
		}

		var lists = el( 'section', { className: 'seofa-card' } );
		var corrections = function ( title, help, these, open ) {
			return these.length ? el( 'details', { open: open },
				el( 'summary', {}, sprintf( title, number( these.length ) ) ),
				el( 'p', {}, help ),
				table( [ __( 'Now', 'seofa' ), __( 'Corrected', 'seofa' ), __( 'Times', 'seofa' ), '' ], these, function ( g ) {
					var ignore = button( __( 'Ignore', 'seofa' ), function () {
						ignore.disabled = true;
						request( 'ignore', { phrase: g.phrase, add: true } ).then( function ( phrases ) {
							var now = window.seofaWritingConfig || {};
							// Which of the others are covered by the new phrase too («تیم ها» also covers «تیم ها،»)?
							var alone = function ( f ) {
								return W.suggest( f.phrase ).length > 0;
							};
							var before = items.map( function ( item ) {
								return item.found.map( alone );
							} );
							W.configure( { rules: now.rules, ignore: phrases } );
							items.forEach( function ( item, i ) {
								item.found = item.found.filter( function ( f, j ) {
									return f.phrase !== g.phrase && ( ! before[ i ][ j ] || alone( f ) );
								} );
							} );
							drawWriting( node );
						} ).catch( function ( e ) {
							ignore.disabled = false;
							window.alert( errorText( e ) );
						} );
					} );
					ignore.setAttribute( 'aria-label', __( 'Ignore', 'seofa' ) + ': ' + g.phrase );
					return el( 'tr', {},
						el( 'td', {}, el( 'del', {}, g.phrase ), el( 'small', {}, g.before ) ),
						el( 'td', {}, el( 'ins', {}, g.fixed ), el( 'small', {}, RULES[ g.rule ] ) ),
						/* translators: 1: number of times, 2: number of posts and categories */
						el( 'td', {}, sprintf( __( '%1$s in %2$s items', 'seofa' ), number( g.n ), number( Object.keys( g.posts ).length ) ) ),
						el( 'td', { className: 'seofa-end' }, ignore )
					);
				} )
			) : null;
		};
		if ( list.length ) {
			var unsure = list.filter( function ( g ) {
				return ! g.sure;
			} );
			[
				/* translators: %s: number of different corrections */
				corrections( __( 'Need a look (%s different)', 'seofa' ), __( 'These depend on the meaning of the sentence. Most of them are right, but read them first.', 'seofa' ), unsure, true ),
				/* translators: %s: number of different corrections */
				corrections( __( 'Sure (%s different)', 'seofa' ), __( 'These are right whatever the sentence means: Arabic letters, a zero-width non-joiner before «ها» and after «می» with a verb, and spaces before punctuation.', 'seofa' ), list.filter( function ( g ) {
					return g.sure;
				} ), ! unsure.length ),
			].forEach( function ( details ) {
				if ( details ) {
					lists.appendChild( details );
				}
			} );
			lists.appendChild( el( 'details', {},
				/* translators: %s: number of posts and categories */
				el( 'summary', {}, sprintf( __( 'Posts and categories with corrections (%s)', 'seofa' ), number( todo.length ) ) ),
				table( [ __( 'Title', 'seofa' ), __( 'Corrections', 'seofa' ), '' ], todo, function ( item ) {
					return el( 'tr', {},
						titleCell( item ),
						el( 'td', {}, number( count( item ) ) ),
						el( 'td', { className: 'seofa-end' }, button( __( 'Fix', 'seofa' ), function () {
							fix( [ item ] );
						} ) )
					);
				} )
			) );
		}
		if ( skipped.length ) {
			lists.appendChild( el( 'details', {},
				/* translators: %s: number of posts */
				el( 'summary', {}, sprintf( __( 'Fix these in the editor (%s)', 'seofa' ), number( skipped.length ) ) ),
				el( 'p', {}, __( 'These posts have a block that keeps its text in a special way. Open the post and use «Fix all» in the SEOfa section there.', 'seofa' ) ),
				table( [ __( 'Title', 'seofa' ), __( 'Corrections', 'seofa' ) ], skipped, function ( item ) {
					return el( 'tr', {}, titleCell( item ), el( 'td', {}, number( item.skipped ) ) );
				} )
			) );
		}
		node.appendChild( lists );
	}

	/** Posts without a keyphrase or description, with the keyphrase of another post, or without text. */
	function seoCard() {
		var live = items.filter( function ( item ) {
			return item.status === 'publish' && item.seo;
		} );
		if ( ! live.length ) {
			return null;
		}
		var same = {};
		live.forEach( function ( item ) {
			var key = item.seo.keyphrase.replace( /[يى]/g, 'ی' ).replace( /ك/g, 'ک' ).replace( /[\s\u200c]+/g, ' ' );
			if ( key ) {
				( same[ key ] = same[ key ] || [] ).push( item );
			}
		} );
		var twice = Object.keys( same ).filter( function ( key ) {
			return same[ key ].length > 1;
		} ).sort( function ( a, b ) {
			return same[ b ].length - same[ a ].length;
		} ).reduce( function ( list, key ) {
			return list.concat( same[ key ] );
		}, [] );
		var lists = [
			[ __( 'The same keyphrase on several pages (%s)', 'seofa' ), twice, __( 'These pages compete with each other in Google. Give each one its own keyphrase.', 'seofa' ) ],
			[ __( 'No focus keyphrase (%s)', 'seofa' ), live.filter( function ( item ) {
				return ! item.seo.keyphrase;
			} ) ],
			[ __( 'No meta description of its own (%s)', 'seofa' ), live.filter( function ( item ) {
				return ! item.seo.description;
			} ) ],
			[ __( 'No main text (%s)', 'seofa' ), live.filter( function ( item ) {
				return item.empty;
			} ) ],
		].filter( function ( l ) {
			return l[ 1 ].length;
		} );
		if ( ! lists.length ) {
			return null;
		}
		var card = el( 'section', { className: 'seofa-card' },
			head( 'dashicons-chart-line', __( 'SEO list', 'seofa' ), __( 'Published pages that need your decision. SEOfa does not fill these in.', 'seofa' ) ) );
		lists.forEach( function ( l ) {
			card.appendChild( el( 'details', {},
				el( 'summary', {}, sprintf( l[ 0 ], number( l[ 1 ].length ) ) ),
				l[ 2 ] ? el( 'p', {}, l[ 2 ] ) : null,
				table( [ __( 'Title', 'seofa' ), __( 'Focus keyphrase', 'seofa' ) ], l[ 1 ], function ( item ) {
					return el( 'tr', {}, titleCell( item ), el( 'td', {}, item.seo.keyphrase || '—' ) );
				} )
			) );
		} );
		return card;
	}

	/** Images without an alternative text, each with a field to write one. */
	function imagesCard() {
		var card = el( 'section', { className: 'seofa-card', hidden: true } );
		function load() {
			request( 'images' ).then( function ( list ) {
				if ( ! list.total ) {
					card.hidden = true;
					return;
				}
				/* translators: %s: number of images */
				show( card,
					head( 'dashicons-format-image', sprintf( __( 'Images without an alternative text (%s)', 'seofa' ), number( list.total ) ), __( 'Google Images and people who cannot see the picture read this text. Write in a few words what is in the picture. It is used for featured images, products, galleries and images you insert from now on; an image that is already inside a text keeps its own.', 'seofa' ) ),
					table( [ __( 'Image', 'seofa' ), __( 'Alternative text', 'seofa' ) ], list.items, imageRow ),
					list.total > list.items.length && button( __( 'Show the next images', 'seofa' ), load )
				);
				card.hidden = false;
			} ).catch( function () {
				card.hidden = true;
			} );
		}
		load();
		return card;
	}

	function imageRow( image ) {
		var input = el( 'input', { type: 'text', className: 'regular-text', dir: 'auto', maxLength: 500, 'aria-label': __( 'Alternative text', 'seofa' ) } );
		var status = el( 'small', { role: 'status' } );
		var save = button( __( 'Save', 'seofa' ), function () {
			if ( ! input.value.trim() ) {
				input.focus();
				return;
			}
			save.disabled = true;
			request( 'alt', { id: image.id, text: input.value }, true ).then( function ( answer ) {
				var done = answer.result === 'done';
				status.textContent = done ? __( 'Done', 'seofa' ) : answer.result === 'changed' ? __( 'This image already has an alternative text', 'seofa' ) : RESULTS[ answer.result ] || RESULTS.failed;
				status.className = done ? '' : 'seofa-bad';
				input.disabled = done;
				save.disabled = done;
			} ).catch( function ( e ) {
				status.textContent = errorText( e );
				status.className = 'seofa-bad';
				save.disabled = false;
			} );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' && ! save.disabled ) {
				save.click();
			}
		} );
		return el( 'tr', {},
			el( 'td', { className: 'seofa-image' },
				el( 'a', { href: image.edit, target: '_blank', rel: 'noopener' }, image.thumb ? el( 'img', { src: image.thumb, alt: '', width: 60, height: 60, loading: 'lazy' } ) : null, el( 'bdi', {}, image.name ) ),
				image.page && el( 'small', {}, image.page )
			),
			el( 'td', {}, el( 'div', { className: 'seofa-row' }, input, save ), status )
		);
	}

	/* ------------------------------------------------------------------ Backups */

	function backups( message ) {
		request( 'runs' ).then( function ( runs ) {
			var card = el( 'section', { className: 'seofa-card' },
				head( 'dashicons-backup', __( 'Backups and restore', 'seofa' ), __( 'Each time you correct texts from the site check, the old ones are stored here.', 'seofa' ) ),
				message && el( 'p', { role: 'status' }, el( 'strong', {}, message ) )
			);
			if ( ! runs.length ) {
				card.appendChild( el( 'p', {}, __( 'There are no backups yet.', 'seofa' ) ) );
			} else {
				card.appendChild( table( [ __( 'Date', 'seofa' ), __( 'Corrections', 'seofa' ), __( 'Size', 'seofa' ), '' ], runs, runRow ) );
			}
			show( app, card );
		} ).catch( function ( e ) {
			show( app, el( 'section', { className: 'seofa-card' }, el( 'p', { className: 'seofa-bad', role: 'alert' }, errorText( e ) ) ) );
		} );
	}

	function runRow( run ) {
		return el( 'tr', {},
			el( 'td', {}, run.date, el( 'small', {}, run.user ) ),
			el( 'td', {},
				/* translators: 1: number of times, 2: number of posts and categories */
				sprintf( __( '%1$s in %2$s items', 'seofa' ), number( run.changes ), number( run.items ) ),
				/* translators: %s: number of posts */
				run.restored ? el( 'small', {}, sprintf( __( '%s restored', 'seofa' ), number( run.restored ) ) ) : null ),
			el( 'td', {}, run.size ),
			el( 'td', { className: 'seofa-end' },
				run.restored < run.items ? button( __( 'Restore', 'seofa' ), function () {
					if ( window.confirm( __( 'Put the old texts of this run back? Those that were edited after the correction are left as they are.', 'seofa' ) ) ) {
						restoreRun( run );
					}
				}, true ) : null, ' ',
				button( __( 'List', 'seofa' ), function () {
					openRun( run );
				} ), ' ',
				button( __( 'Delete', 'seofa' ), function () {
					if ( window.confirm( __( 'Delete this backup for good? The site stays as it is, but this run can no longer be undone.', 'seofa' ) ) ) {
						request( 'delete_run', { run: run.run } ).then( function () {
							backups( __( 'The backup was deleted.', 'seofa' ) );
						} ).catch( function ( e ) {
							window.alert( errorText( e ) );
						} );
					}
				} )
			)
		);
	}

	function restoreRun( run ) {
		var bar = progressBar( __( 'Restoring… Keep this page open.', 'seofa' ) );
		var results = {};
		show( app, el( 'section', { className: 'seofa-card' }, bar.node ) );
		request( 'rows', { run: run.run } ).then( function ( rows ) {
			var queue = rows.filter( function ( row ) {
				return ! row.restored;
			} ).map( function ( row ) {
				return row.id;
			} );
			var job = inGroups( queue, config.batch, function ( group ) {
				return request( 'restore', { ids: group } ).then( function ( answer ) {
					group.forEach( function ( id ) {
						if ( answer[ id ] === 'later' ) {
							queue.push( id );
						} else {
							results[ id ] = answer[ id ];
						}
					} );
				} );
			}, bar.update );
			bar.onStop( job.stop );
			return job.promise;
		} ).then( function () {
			openRun( run, results );
		} ).catch( function ( e ) {
			backups( errorText( e ) );
		} );
	}

	/** The posts of a run, with the results of a restore when there was one. */
	function openRun( run, results ) {
		request( 'rows', { run: run.run } ).then( function ( rows ) {
			var done = Object.keys( results || {} ).filter( function ( id ) {
				return results[ id ] === 'done' || results[ id ] === 'already';
			} ).length;
			show( app, el( 'section', { className: 'seofa-card' },
				head( 'dashicons-backup', run.date ),
				/* translators: 1: number of posts restored, 2: number of posts tried */
				results && el( 'p', { role: 'status' }, el( 'strong', {}, sprintf( __( '%1$s of %2$s items were restored.', 'seofa' ), number( done ), number( Object.keys( results ).length ) ) ) ),
				el( 'p', {}, button( __( 'Back to the list', 'seofa' ), function () {
					backups();
				} ) ),
				table( [ __( 'Title', 'seofa' ), __( 'Corrections', 'seofa' ), '' ], rows, function ( row ) {
					var state = el( 'span', { role: 'status' }, row.restored ? __( 'Restored', 'seofa' ) : ( results && RESULTS[ results[ row.id ] ] ) || '' );
					var again = function ( force ) {
						action.disabled = true;
						request( 'restore', { ids: [ row.id ], force: force } ).then( function ( answer ) {
							var result = answer[ row.id ];
							action.disabled = false;
							if ( result === 'changed' && window.confirm( __( 'It was edited after the correction. Put the old text back anyway? The present text is stored as a new backup first.', 'seofa' ) ) ) {
								again( true );
								return;
							}
							state.textContent = result === 'done' ? __( 'Restored', 'seofa' ) : RESULTS[ result ] || RESULTS.failed;
							action.hidden = result === 'done';
						} ).catch( function ( e ) {
							action.disabled = false;
							state.textContent = errorText( e );
						} );
					};
					var action = button( __( 'Restore', 'seofa' ), function () {
						again( false );
					} );
					action.hidden = row.restored;
					return el( 'tr', {},
						el( 'td', {}, row.edit ? el( 'a', { href: row.edit, target: '_blank', rel: 'noopener' }, row.title ) : row.title ),
						el( 'td', {}, number( row.changes ) ),
						el( 'td', { className: 'seofa-end' }, state, ' ', action )
					);
				} )
			) );
		} ).catch( function ( e ) {
			backups( errorText( e ) );
		} );
	}

	if ( app.getAttribute( 'data-tab' ) === 'backups' ) {
		backups();
	} else {
		start();
	}
} )( window.SEOfaWriting, window.SEOfaBulk, window.seofaAdmin );
