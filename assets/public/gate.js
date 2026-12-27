/**
 * First script of every page. Decides in the browser what may load.
 *
 * The server blocks for everybody and never looks at the visitor's cookie.
 * Here the choice is read and allowed elements are restored, in document order.
 * Resources that other scripts add later are held back in the same way.
 *
 * Attributes written in the page are not trusted: a node is restored only when
 * it carries the key of this response and names a service listed in the
 * configuration, which also decides the category. Addresses must be http(s).
 */
( function ( w, d ) {
	'use strict';

	var G = w.WPOG_GATE;
	G.nonce = d.currentScript ? d.currentScript.nonce : '';
	var C = G.config;
	var own = C.own;
	var services = {};
	var rules = {};
	var local = [];
	var choice = null;
	var once = {};
	var listeners = [];
	var seen = new WeakSet();
	var held = new Map();
	var lateOnes = new Map();
	var roots = new Set( [ d ] );
	var parsing = true;
	var ready = false;
	var locked = true;

	/* Rules */

	function rule( text, service, category ) {
		if ( '/' === text[ 0 ] ) {
			local.push( { path: text, service: service, category: category } );
			return;
		}
		var cut = text.indexOf( '/' );
		var host = cut < 0 ? text : text.slice( 0, cut );
		( rules[ host ] = rules[ host ] || [] ).push( { path: cut < 0 ? '' : text.slice( cut ), service: service, category: category } );
	}
	C.services.forEach( function ( s ) {
		services[ s.slug ] = s;
		s.domains.forEach( function ( text ) {
			rule( text, s.slug, s.category );
		} );
	} );
	Object.keys( C.known ).forEach( function ( category ) {
		C.known[ category ].split( ' ' ).forEach( function ( text ) {
			rule( text, '', category );
		} );
	} );
	Object.keys( rules ).forEach( function ( host ) {
		rules[ host ].sort( function ( a, b ) {
			return b.path.length - a.path.length;
		} );
	} );
	var hint = new RegExp( Object.keys( rules ).map( function ( host ) {
		return host.replace( '.*', '.' ).replace( /[.]/g, '\\.' );
	} ).join( '|' ) || '$^', 'i' );
	// Characters written in another way can hide a host.
	var hidden = /&(#|period|colon|sol|bsol|hyphen|dash|tab|newline)|%[2-7]|\\/i;

	function address( url ) {
		try {
			var u = new URL( url, d.baseURI );
			return 'https:' === u.protocol || 'http:' === u.protocol ? u : null;
		} catch ( e ) {
			return null;
		}
	}

	function begins( path, start ) {
		if ( start.indexOf( '*' ) < 0 ) {
			return 0 === path.indexOf( start );
		}
		var parts = start.split( '*' );
		var rest = path.slice( parts[ 0 ].length );
		return 0 === path.indexOf( parts[ 0 ] ) && 0 === rest.slice( rest.search( /[/?]|$/ ) ).indexOf( parts[ 1 ] );
	}

	/** Rule for an address, or null when it belongs to no known service. */
	function match( url ) {
		var u = address( String( url ).replace( /^\s*ws(s?:)/i, 'http$1' ) );
		if ( ! u ) {
			return null;
		}
		var path = u.pathname + u.search;
		var name = u.hostname.replace( /\.$/, '' );
		if ( name === location.hostname || own.indexOf( name ) >= 0 ) {
			return local.find( function ( r ) {
				return path.indexOf( r.path ) >= 0;
			} ) || null;
		}
		var labels = name.split( '.' );
		for ( var i = 0; i < labels.length; i++ ) {
			var left = labels.length - i - 1;
			var keys = [ labels.slice( i ).join( '.' ) ];
			if ( 1 === left || ( 2 === left && labels[ i + 1 ].length <= 3 ) ) {
				if ( i ) {
					keys.unshift( labels[ i - 1 ] + '.' + labels[ i ] + '.*' );
				}
				keys.push( labels[ i ] + '.*' );
			}
			for ( var k = 0; k < keys.length; k++ ) {
				var found = ( rules[ keys[ k ] ] || [] ).find( function ( r ) {
					return ! r.path || begins( path, r.path );
				} );
				if ( found ) {
					return found;
				}
			}
		}
		return null;
	}

	/* Choice */

	function read() {
		try {
			var m = d.cookie.match( new RegExp( '(?:^|;\\s*)' + C.cookie + '=([^;]+)' ) );
			var v = JSON.parse( decodeURIComponent( m[ 1 ] ) );
			return v.version === C.version && Date.now() - Date.parse( v.date ) < C.duration * 864e5 && v.categories ? v : null;
		} catch ( e ) {
			return null;
		}
	}

	function allowed( service, category ) {
		var s = services[ service ];
		var cat = s ? s.category : category;
		if ( C.open || 'necessary' === cat || ( s && s.free ) ) {
			return true;
		}
		if ( ! choice ) {
			return false;
		}
		var each = choice.services || {};
		if ( s && ! s.loose && Object.keys( each ).length ) {
			// A service added after the choice was never accepted.
			return true === each[ service ];
		}
		return true === choice.categories[ cat ];
	}

	function refused( url ) {
		var r = locked && url ? match( url ) : null;
		return r && ! once[ r.service ] && ! allowed( r.service, r.category ) ? r : null;
	}

	function update() {
		locked = ! C.open && ( C.services.some( function ( s ) {
			return ! allowed( s.slug );
		} ) || Object.keys( C.known ).some( function ( c ) {
			return ! allowed( '', c );
		} ) );
		watched.forEach( watchStyle );
		if ( ! locked ) {
			styleWatcher.disconnect();
		}
	}

	/* Native functions, before they are wrapped */

	var E = Element.prototype;
	var setAttr = E.setAttribute;
	var removeAttr = E.removeAttribute;
	var getAttr = E.getAttribute;
	var insertBefore = Node.prototype.insertBefore;
	var html = Object.getOwnPropertyDescriptor( E, 'innerHTML' );
	var textContent = Object.getOwnPropertyDescriptor( Node.prototype, 'textContent' );
	var urlName = { SCRIPT: 'src', IFRAME: 'src', IMG: 'src', LINK: 'href' };
	// What makes an element load something. Names in small letters belong to drawings.
	var link = [ 'href', 'xlink:href' ];
	var LOADS = {
		SCRIPT: [ 'src' ], IFRAME: [ 'src', 'srcdoc' ], IMG: [ 'src', 'srcset' ], LINK: [ 'href', 'imagesrcset' ], EMBED: [ 'src' ], OBJECT: [ 'data' ],
		VIDEO: [ 'src', 'poster' ], AUDIO: [ 'src' ], SOURCE: [ 'src', 'srcset' ], TRACK: [ 'src' ], INPUT: [ 'src' ],
		FRAME: [ 'src' ],
		script: link, image: link, use: link, feImage: link, set: [ 'to' ], animate: [ 'to', 'from', 'by', 'values' ],
	};
	[ 'BODY', 'TABLE', 'THEAD', 'TBODY', 'TFOOT', 'TR', 'TH', 'TD', 'COLGROUP', 'COL' ].forEach( function ( tag ) {
		LOADS[ tag ] = [ 'background' ];
	} );
	// Attributes that hold style. Only the first exists outside drawings.
	var PAINT = [ 'style', 'fill', 'stroke', 'filter', 'mask', 'clip-path', 'marker-start', 'marker-mid', 'marker-end', 'cursor' ];
	var SELECTOR = Object.keys( LOADS ).join() + ',style,[style*="image-set"],' + PAINT.map( function ( name ) {
		return '[' + name + '*="url("]';
	} );
	var MARKUP = /<(script|i?frame|img|link|embed|object|video|audio|source|track|input|body|t[a-z]+|col|svg|image|use|set|animate|style)|[\s"'/]style\s*=|url\(/i;
	// The entries of a srcset: an address may contain commas, a size may contain brackets.
	var SET = /[^\s,](?:\S*[^\s,])?(?:\([^)]*\)?|[^,(])*/g;
	// Elements whose content is text, even when it looks like markup.
	var TEXT = /^(SCRIPT|TEXTAREA|TITLE|XMP|IFRAME|NOSCRIPT|NOEMBED|NOFRAMES)$/;
	var RELS = /stylesheet|preload|prefetch|preconnect|icon|manifest/i;

	/* Style rules */

	// These run on text of strangers: at every character only one way to go on may fit, or time grows without limit.
	var STRING = '"[^"\\\\\\n]*(?:\\\\[^][^"\\\\\\n]*)*(?:"|(?=\\n)|$)|\'[^\'\\\\\\n]*(?:\\\\[^][^\'\\\\\\n]*)*(?:\'|(?=\\n)|$)';
	var URLS = 'url\\(\\s*(?!\\s)(?:(?:' + STRING + ')(?:[^()"\']|\\([^()]*\\))*|[^\\s"\'()\\\\]*(?:\\\\(?:[^0-9a-f]|[0-9a-f]{6}\\s?|[0-9a-f]{1,5}(?![0-9a-f])\\s?)[^\\s"\'()\\\\]*)*\\s*)(?:\\)|$)';
	var COMMENT = '\\/\\*[^*]*(?:\\*(?!\\/)[^*]*)*(?:\\*\\/|$)';
	var PART = COMMENT + '|' + URLS + '|' + STRING;
	var OTHER = '|(?!\\/\\*|' + URLS + ')';
	var RULES = new RegExp( COMMENT + '|@import(?![\\w-])(?:' + PART + OTHER + '[^;{"\'@])*(?:;|(?=@)|$)|@font-face(?:\\s|' + COMMENT + ')*\\{(?:' + PART + OTHER + '[^}"\'])*(?:\\}|$)|' + URLS + '|image-set\\((?:' + URLS + '|' + STRING + '|\\([^()]*\\)|[^()"\'])*\\)?|' + STRING, 'gi' );
	PART = new RegExp( PART, 'gi' );
	var variables = {};
	var rulesCut = [];
	var sheets = new Map();
	var fonts = [];

	/** The address in a string or in url( … ), as { rule, text }, when it must wait. */
	function part( text ) {
		var m = /^(?:url\(\s*)?(["']?)([^]*)$/i.exec( text );
		var inner = m[ 1 ] ? m[ 2 ].slice( 0, m[ 2 ].search( new RegExp( '(?:^|[^\\\\])(?:\\\\\\\\)*' + m[ 1 ] + '|$' ) ) + 1 ) : m[ 2 ].replace( /\)$/, '' ).trim();
		var r = '/' === text[ 0 ] ? null : refused( inner.replace( /\\(?:([0-9a-f]{1,6})\s?|\r?\n|([^]))/gi, function ( all, hex, char ) {
			return hex ? String.fromCharCode( parseInt( hex, 16 ) ) : char || '';
		} ) );
		return r && { rule: r, text: 'url(' + m[ 1 ] + inner + m[ 1 ] + ')' };
	}

	function isDrawing( node ) {
		return /svg$/.test( node.namespaceURI );
	}

	function isStyle( node ) {
		return /^style$/i.test( node.tagName );
	}

	/** Letters written as escapes mean the same without them, and a backslash at the end means nothing. */
	function plain( text ) {
		return text.replace( /\\(?:([0-9a-f]{1,6})\s?|([g-z])|[^]|$)/gi, function ( all, hex, char ) {
			char = hex ? String.fromCharCode( parseInt( hex, 16 ) ) : char;
			return /^[a-z]$/i.test( char ) ? char : all.slice( 1 ) && all;
		} );
	}

	/** Rule of the first refused address in a piece of style. */
	function painted( text ) {
		var found = null;
		( text.match( PART ) || [] ).some( function ( p ) {
			return ( found = part( p ) );
		} );
		return found && found.rule;
	}

	/** Style rules without refused imports and fonts. Other addresses become variables that are empty for now. */
	function css( text, node ) {
		if ( ! locked || 'string' !== typeof text || ! /url\(|import|image-set|\\/i.test( text ) || ! ( hint.test( text ) || hidden.test( text ) ) ) {
			return text;
		}
		var changed = false;
		function swap( all ) {
			var p = part( all );
			if ( ! p ) {
				return all;
			}
			changed = true;
			variables[ p.text ] = variables[ p.text ] || { name: '--wpog-v' + Object.keys( variables ).length, rule: p.rule };
			return 'var(' + variables[ p.text ].name + ',none)';
		}
		var out = plain( text ).replace( RULES, function ( all ) {
			if ( /^image-set/i.test( all ) ) {
				return all.replace( PART, swap );
			}
			if ( '@' !== all[ 0 ] ) {
				return /^url/i.test( all ) ? swap( all ) : all;
			}
			var r = painted( all );
			if ( ! r ) {
				return all;
			}
			changed = true;
			rulesCut.push( { text: all, rule: r, node: node } );
			return ' ';
		} );
		return changed ? out.replace( /<\/style/gi, '<\\/style' ) : text;
	}

	function cleanStyle( node ) {
		( isDrawing( node ) ? PAINT : [ 'style' ] ).forEach( function ( name ) {
			var text = getAttr.call( node, name );
			var next = text && css( text );
			if ( next !== text ) {
				setAttr.call( node, name, next );
			}
		} );
	}

	function cleanSheet( node ) {
		// Only its own text counts: in a drawing it can hold elements.
		var text = Array.prototype.map.call( node.childNodes, function ( n ) {
			return 3 === n.nodeType ? n.data : '';
		} ).join( '' );
		var next = css( text, node );
		if ( next !== text ) {
			textContent.set.call( node, next );
		}
	}

	// Scripts that write to element.style: browsers read the new value only after this.
	var watched = [];
	var styleWatcher = new MutationObserver( function ( list ) {
		if ( locked ) {
			list.forEach( function ( m ) {
				cleanStyle( m.target );
			} );
		}
	} );
	function watchStyle( root ) {
		if ( locked ) {
			styleWatcher.observe( root, { attributes: true, subtree: true, attributeFilter: PAINT } );
		}
	}

	function sheet( root, text ) {
		var node = d.createElement( 'style' );
		node.nonce = G.nonce;
		textContent.set.call( node, text );
		insertBefore.call( root, node, null );
		return node;
	}

	/** Give back the addresses and rules that are allowed now. */
	function repaint() {
		var text = '';
		Object.keys( variables ).forEach( function ( url ) {
			var v = variables[ url ];
			if ( allowed( v.rule.service, v.rule.category ) ) {
				text += v.name + ':' + url + ';';
			}
		} );
		watched.forEach( function ( root ) {
			var home = root.head || root.documentElement;
			if ( text && home ) {
				if ( sheets.has( root ) ) {
					sheets.get( root ).remove();
				}
				sheets.set( root, sheet( home, ':root{' + text + '}' ) );
			}
		} );
		rulesCut = rulesCut.filter( function ( c ) {
			if ( ! allowed( c.rule.service, c.rule.category ) ) {
				return true;
			}
			var node = c.node && c.node.parentNode ? c.node : null;
			var made = sheet( node ? node.parentNode : d.head, '' );
			if ( node ) {
				insertBefore.call( node.parentNode, made, node );
			}
			made.textContent = c.text;
		} );
		fonts = fonts.filter( function ( f ) {
			if ( ! allowed( f.rule.service, f.rule.category ) ) {
				return true;
			}
			if ( f.list.has( f.font ) ) {
				f.list.delete( f.font );
				f.list.add( f.make() );
			}
		} );
	}

	/* Modules */

	var maps = [];

	/** Rule of the first refused address that a script imports. */
	function imports( text ) {
		var found = null;
		var m;
		var names = /(["'`])(?:\\(?:\r\n|[^])|(?!\1)[^\\\n])+\1/g;
		var find = /\b(?:importScripts|import|from)(?:\s|\(|\/\*(?:(?!\*\/)[^]){0,999}\*\/|\/\/.{0,999}\n){0,99}((?:(["'`])(?:\\(?:\r\n|[^])|(?!\2)[^\\\n])+\2[\s,]*)+)/g;
		while ( ! found && /import/.test( text ) && ( m = find.exec( text ) ) ) {
			m[ 1 ].match( names ).some( function ( name ) {
				name = name.slice( 1, -1 ).replace( /\\(?:u\{([0-9a-f]+)\}|u([0-9a-f]{4})|x([0-9a-f]{2})|([^]))/gi, function ( all, a, b, c, char ) {
					return char || String.fromCharCode( parseInt( a || b || c, 16 ) );
				} );
				found = refused( name );
				maps.forEach( function ( list ) {
					Object.keys( list ).forEach( function ( key ) {
						if ( ! found && ( key === name || ( '/' === key.slice( -1 ) && 0 === name.indexOf( key ) ) ) ) {
							found = refused( list[ key ] );
						}
					} );
				} );
				return found;
			} );
		}
		return found;
	}

	/** Write an import map with the names that are allowed. The others follow after the choice. */
	function importMap( map ) {
		var lists = [ map.imports || {} ].concat( Object.keys( map.scopes || {} ).map( function ( scope ) {
			return map.scopes[ scope ];
		} ) );
		var at = d.currentScript;
		var left = lists.map( function ( list ) {
			var out = {};
			Object.keys( list ).forEach( function ( name ) {
				if ( refused( list[ name ] ) ) {
					out[ name ] = list[ name ];
					delete list[ name ];
				}
			} );
			maps.push( out );
			return out;
		} );
		function write() {
			var s = d.createElement( 'script' );
			setAttr.call( s, 'type', 'importmap' );
			s.nonce = G.nonce;
			textContent.set.call( s, JSON.stringify( map ) );
			insertBefore.call( at && at.parentNode || d.head, s, at && at.parentNode ? at : null );
		}
		write();
		return function () {
			var more = 0;
			lists.forEach( function ( list, i ) {
				Object.keys( list ).forEach( function ( name ) {
					delete list[ name ];
				} );
				Object.keys( left[ i ] ).forEach( function ( name ) {
					if ( ! refused( left[ i ][ name ] ) ) {
						list[ name ] = left[ i ][ name ];
						delete left[ i ][ name ];
						more++;
					}
				} );
			} );
			if ( more ) {
				delete map.integrity;
				write();
			}
		};
	}
	var mapsLeft = [];
	G.map = function ( map ) {
		mapsLeft.push( importMap( map ) );
	};

	/* Restoring scripts */

	var queue = [];
	var tail = [];
	var events = [];
	var waiting = 0;
	var late = new WeakSet();
	var written = new Map();

	function pump() {
		while ( queue.length ) {
			// Inline code must wait for the files that came before it.
			if ( waiting && ! getAttr.call( queue[ 0 ], 'data-wpog-url' ) ) {
				return;
			}
			run( queue.shift() );
		}
		if ( ! parsing && ! waiting && tail.length ) {
			queue = tail;
			tail = [];
			pump();
		}
		w.setTimeout( settle, 0 );
	}

	/** The page events come after the deferred files, as in a page that was never blocked. */
	function settle() {
		while ( ready && events.length && ! queue.length && ! tail.length && ! waiting ) {
			w.setTimeout( events.shift(), 0 );
		}
	}

	function enqueue( node ) {
		var module = 'module' === getAttr.call( node, 'data-wpog-type' );
		// Browsers ignore "defer" on inline code; tools that add it want it to follow the deferred files.
		if ( ! node.hasAttribute( 'async' ) && ( module || node.defer ) ) {
			tail.push( node );
		} else {
			queue.push( node );
		}
	}

	function run( old ) {
		if ( ! old.parentNode ) {
			return;
		}
		var s = d.createElement( 'script' );
		var url = getAttr.call( old, 'data-wpog-url' );
		var type = getAttr.call( old, 'data-wpog-type' );
		var onload = w.onload;
		Array.prototype.forEach.call( old.attributes, function ( a ) {
			if ( 'type' !== a.name && 0 !== a.name.indexOf( 'data-wpog-' ) ) {
				setAttr.call( s, a.name, a.value );
			}
		} );
		if ( type ) {
			s.type = type;
		}
		if ( old.nonce ) {
			s.nonce = old.nonce;
		}
		s.text = textContent.get.call( old );
		s.async = old.hasAttribute( 'async' );
		late.add( s );
		function finish() {
			flush( s );
			if ( w.onload !== onload && w.onload && 'complete' === d.readyState ) {
				w.setTimeout( w.onload, 0, new Event( 'load' ) );
			}
		}
		if ( url ) {
			url = address( url );
			if ( ! url ) {
				return;
			}
			setAttr.call( s, 'src', url.href );
			if ( ! s.async ) {
				waiting++;
			}
			s.addEventListener( 'load', done );
			s.addEventListener( 'error', done );
		}
		old.parentNode.replaceChild( s, old );
		if ( ! url ) {
			finish();
		}
		function done() {
			finish();
			if ( ! s.async ) {
				waiting--;
				pump();
			}
		}
	}

	/* A script that runs late still expects the events of page loading … */

	[ d, w ].forEach( function ( target ) {
		var add = target.addEventListener;
		target.addEventListener = function ( type, fn ) {
			var past = 'DOMContentLoaded' === type || ( 'load' === type && target === w && 'complete' === d.readyState );
			if ( past && fn && late.has( d.currentScript ) ) {
				events.push( function () {
					var e = new Event( type );
					if ( fn.handleEvent ) {
						fn.handleEvent( e );
					} else {
						fn.call( target, e );
					}
				} );
				w.setTimeout( settle, 0 );
				return;
			}
			return add.apply( this, arguments );
		};
	} );

	/* … and document.write() to add content where the script is. */

	function guardWrite( doc ) {
		var native = doc.write;
		var rest = '';
		function send() {
			var text = rest;
			rest = '';
			if ( text ) {
				native.call( doc, text );
			}
		}
		[ 'write', 'writeln' ].forEach( function ( name ) {
			doc[ name ] = function () {
				var text = Array.prototype.join.call( arguments, '' ) + ( 'writeln' === name ? '\n' : '' );
				var s = doc.currentScript;
				if ( s && late.has( s ) ) {
					written.set( s, ( written.get( s ) || '' ) + text );
					return;
				}
				text = rest + text;
				rest = '';
				// An element written in several steps is judged when it is complete.
				var cut = locked ? text.search( /<[a-z][^<>]*$/i ) : -1;
				if ( cut >= 0 ) {
					rest = text.slice( cut );
					text = text.slice( 0, cut );
					Promise.resolve().then( send );
				}
				native.call( doc, clean( text ) );
			};
		} );
	}

	function flush( s ) {
		var text = written.get( s );
		if ( ! text || ! s.parentNode ) {
			return;
		}
		written.delete( s );
		var t = d.createElement( 'template' );
		html.set.call( t, text );
		check( t.content );
		Array.prototype.forEach.call( t.content.querySelectorAll( 'script' ), function ( old ) {
			if ( held.has( old ) ) {
				return;
			}
			late.add( renew( old ) );
		} );
		insertBefore.call( s.parentNode, t.content, s.nextSibling );
	}

	/** A copy in the same place: browsers run a script only once, and never one that came as text. */
	function renew( old ) {
		var fresh = d.createElement( 'script' );
		Array.prototype.forEach.call( old.attributes, function ( a ) {
			setAttr.call( fresh, a.name, a.value );
		} );
		textContent.set.call( fresh, textContent.get.call( old ) );
		fresh.nonce = old.nonce;
		fresh.async = false;
		insertBefore.call( old.parentNode, fresh, old );
		old.remove();
		return fresh;
	}

	/* Restoring what the server blocked */

	function parsed( node ) {
		for ( var n = node; parsing && n; n = n.parentNode ) {
			if ( n.nextSibling ) {
				return true;
			}
		}
		return ! parsing;
	}

	function trusted( node ) {
		return getAttr.call( node, 'data-wpog-key' ) === C.key && services[ getAttr.call( node, 'data-wpog-service' ) ];
	}

	function move( node, from, to ) {
		var url = getAttr.call( node, from );
		if ( url && address( url ) ) {
			setAttr.call( node, to, url );
		}
		removeAttr.call( node, from );
	}

	/** A player or an animation that found nothing to play does not look again by itself. */
	function replay( node ) {
		var player = node.parentNode;
		if ( player && /^(set|animate)$/.test( node.tagName ) ) {
			insertBefore.call( player, node, node.nextSibling );
		}
		if ( 'SOURCE' === node.tagName && player && player.load && ! player.readyState ) {
			player.load();
		}
	}

	function restoreNode( node ) {
		var tag = node.tagName;
		if ( 'SCRIPT' === tag.toUpperCase() ) {
			enqueue( node );
		} else if ( isStyle( node ) ) {
			var css = d.createElement( 'style' );
			css.media = node.media;
			css.nonce = node.nonce || G.nonce;
			css.textContent = getAttr.call( node, 'data-wpog-css' );
			node.parentNode.replaceChild( css, node );
		} else if ( LOADS[ tag ] && ! node.classList.contains( 'wpog-embed' ) ) {
			var rest = JSON.parse( getAttr.call( node, 'data-wpog-rest' ) || '{}' );
			if ( 'IMG' === tag && getAttr.call( node, 'data-wpog-set' ) ) {
				rest.srcset = getAttr.call( node, 'data-wpog-set' );
			}
			removeAttr.call( node, 'data-wpog-rest' );
			removeAttr.call( node, 'data-wpog-set' );
			// Another service may appear in these: the guarded method holds back what is still refused.
			Object.keys( rest ).forEach( function ( name ) {
				if ( LOADS[ tag ].indexOf( name ) >= 0 && ( /^src(set|doc)$|^imagesrcset$/.test( name ) || address( rest[ name ] ) ) ) {
					node.setAttribute( name, rest[ name ] );
				}
			} );
			if ( urlName[ tag ] ) {
				move( node, 'data-wpog-url', urlName[ tag ] );
			}
			replay( node );
		} else if ( node.classList.contains( 'wpog-embed' ) ) {
			Array.prototype.forEach.call( node.querySelectorAll( '[data-wpog-key]' ), function ( child ) {
				if ( trusted( child ) && ! seen.has( child ) ) {
					seen.add( child );
					restoreNode( child );
				}
			} );
			while ( node.firstChild ) {
				insertBefore.call( node.parentNode, node.firstChild, node );
			}
			node.remove();
		}
	}

	function sweep() {
		roots.forEach( sweepRoot );
		pump();
	}

	function sweepRoot( root ) {
		var list = root.querySelectorAll( '[data-wpog-key]' );
		for ( var i = 0; i < list.length; i++ ) {
			var node = list[ i ];
			var s = trusted( node );
			if ( ! s || seen.has( node ) || ! allowed( s.slug ) ) {
				continue;
			}
			// Text or children may still be arriving; order matters, so stop here.
			if ( ! parsed( node ) ) {
				break;
			}
			seen.add( node );
			restoreNode( node );
		}
	}

	/** Shadow roots written in the page itself; nothing announces them. */
	function findRoots( root ) {
		root.querySelectorAll( '*' ).forEach( function ( n ) {
			var shadow = n.shadowRoot;
			if ( shadow && ! roots.has( shadow ) ) {
				roots.add( shadow );
				join( shadow );
				shadow.querySelectorAll( '[data-wpog-late]' ).forEach( adopt );
				findRoots( shadow );
			}
		} );
	}

	/* Resources added by other scripts */

	/** Rule that refuses the value of an attribute, or the text of a script when there is no name. */
	function denied( name, value ) {
		if ( ! locked || ! value ) {
			return null;
		}
		value = String( value );
		if ( ! name ) {
			return imports( value );
		}
		if ( 'srcdoc' === name ) {
			return inside( value );
		}
		var found = null;
		if ( LOADS.animate.indexOf( name ) >= 0 ) {
			value.split( ';' ).some( function ( url ) {
				return ( found = refused( url ) );
			} );
			return found || painted( plain( value ) );
		}
		if ( ! /srcset$/.test( name ) ) {
			return refused( value );
		}
		( value.match( SET ) || [] ).some( function ( entry ) {
			return ( found = refused( entry.split( /\s/ )[ 0 ] ) );
		} );
		return found;
	}

	/** Go through what an element loads: fn( name, value, rule ) for everything refused. */
	function each( node, fn, code ) {
		if ( 'LINK' === node.tagName && node.rel && ! RELS.test( node.rel ) ) {
			return;
		}
		( LOADS[ node.tagName ] || [] ).forEach( function ( name ) {
			var value = getAttr.call( node, name );
			var r = value && denied( name, value );
			if ( r ) {
				fn( name, value, r );
			}
		} );
		if ( code && 'SCRIPT' === node.tagName && ! node.hasAttribute( 'src' ) && 'text/plain' !== node.type ) {
			var text = textContent.get.call( node );
			var rule = denied( '', text );
			if ( rule ) {
				fn( '', text, rule );
			}
		}
	}

	/** Rule of the first refused thing in a document given as text. */
	function inside( text ) {
		var found = null;
		if ( hint.test( text ) || hidden.test( text ) ) {
			var t = d.createElement( 'template' );
			html.set.call( t, text );
			Array.prototype.some.call( t.content.querySelectorAll( SELECTOR ), function ( node ) {
				found = painted( plain( isStyle( node ) ? textContent.get.call( node ) : getAttr.call( node, 'style' ) || '' ) );
				each( node, function ( name, value, r ) {
					found = found || r;
				}, true );
				return found;
			} );
		}
		return found;
	}

	function hold( node, name, value, r ) {
		var list = held.get( node );
		if ( ! list ) {
			list = {};
			held.set( node, list );
			if ( 'SCRIPT' === node.tagName.toUpperCase() ) {
				node.wpogType = getAttr.call( node, 'type' ) || '';
				setAttr.call( node, 'type', 'text/plain' );
			}
		}
		list[ name ] = { value: value, rule: r };
		if ( name ) {
			removeAttr.call( node, name );
		}
		if ( held.size > 200 ) {
			// Pages that send measurements continuously: keep only the latest.
			held.forEach( function ( unused, n ) {
				if ( held.size > 200 && 'IMG' === n.tagName && ! n.isConnected ) {
					held.delete( n );
				}
			} );
		}
	}

	/** Stop holding one attribute of an element, and the element when it was the last one. */
	function drop( node, name ) {
		var list = held.get( node );
		if ( ! list || ! list[ name ] ) {
			return;
		}
		delete list[ name ];
		if ( Object.keys( list ).length ) {
			return;
		}
		held.delete( node );
		if ( 'SCRIPT' === node.tagName.toUpperCase() ) {
			if ( node.wpogType ) {
				setAttr.call( node, 'type', node.wpogType );
			} else {
				removeAttr.call( node, 'type' );
			}
		}
		if ( node.wpogBox ) {
			node.wpogBox.remove();
			node.wpogBox = null;
			node.style.display = node.wpogDisplay;
		}
	}

	/** Give back what is allowed now, or everything. */
	function release( node, all ) {
		var list = held.get( node );
		Object.keys( list ).forEach( function ( name ) {
			var value = list[ name ].value;
			var r = all ? null : denied( name, value );
			if ( r ) {
				list[ name ].rule = r;
				return;
			}
			drop( node, name );
			if ( name ) {
				setAttr.call( node, name, value );
				replay( node );
			} else if ( node.parentNode ) {
				renew( node );
			}
		} );
	}

	function checkOne( node, code ) {
		if ( isStyle( node ) ) {
			cleanSheet( node );
			return;
		}
		cleanStyle( node );
		each( node, function ( name, value, r ) {
			hold( node, name, value, r );
		}, code );
	}

	function check( node ) {
		if ( ! locked || ! node || ( 1 !== node.nodeType && 11 !== node.nodeType ) ) {
			return;
		}
		if ( 1 === node.nodeType && ( LOADS[ node.tagName ] || isStyle( node ) || isDrawing( node ) || node.hasAttribute( 'style' ) ) ) {
			checkOne( node, ! node.isConnected );
		}
		if ( node.firstElementChild ) {
			Array.prototype.forEach.call( node.querySelectorAll( SELECTOR ), function ( n ) {
				checkOne( n, ! node.isConnected );
			} );
		}
	}

	/** The same check for markup in a string, only when it mentions a known host. */
	function clean( text, parent ) {
		if ( ! locked || 'string' !== typeof text || ! MARKUP.test( text ) || ! ( hint.test( text ) || hidden.test( text ) ) ) {
			return text;
		}
		var t = d.createElement( 'template' );
		if ( parent && isDrawing( parent ) ) {
			// Inside a drawing the same names mean other elements.
			t = t.content.ownerDocument.createElementNS( parent.namespaceURI, 'svg' );
		}
		html.set.call( t, text );
		var before = html.get.call( t );
		var found = false;
		function look( node ) {
			var list = {};
			if ( isStyle( node ) ) {
				cleanSheet( node );
				return;
			}
			cleanStyle( node );
			each( node, function ( name, value ) {
				list[ name ] = value;
				if ( name ) {
					removeAttr.call( node, name );
				} else {
					list.type = getAttr.call( node, 'type' ) || '';
					setAttr.call( node, 'type', 'text/plain' );
				}
			}, true );
			if ( Object.keys( list ).length ) {
				var id = C.key + lateOnes.size;
				lateOnes.set( id, list );
				setAttr.call( node, 'data-wpog-late', id );
				found = true;
			}
		}
		( function walk( root ) {
			root.querySelectorAll( SELECTOR ).forEach( look );
			root.querySelectorAll( 'template[shadowrootmode]' ).forEach( function ( inner ) {
				walk( inner.content );
			} );
		}( t.content || t ) );
		var after = html.get.call( t );
		return found || after !== before ? after : text;
	}

	/** Elements cleaned as text lost what they load: hold it for them, or give it back. */
	function adopt( node ) {
		var list = lateOnes.get( getAttr.call( node, 'data-wpog-late' ) );
		removeAttr.call( node, 'data-wpog-late' );
		if ( ! list ) {
			return;
		}
		if ( 'type' in list ) {
			setAttr.call( node, 'type', list.type );
		}
		Object.keys( list ).forEach( function ( name ) {
			if ( 'type' !== name && ( ! name || ( LOADS[ node.tagName ] || [] ).indexOf( name ) >= 0 ) ) {
				hold( node, name, list[ name ], {} );
			}
		} );
		if ( held.has( node ) ) {
			release( node );
		}
	}

	/** A held frame that is visible gets the same notice as a blocked embed. */
	function cover( node ) {
		if ( ! C.placeholders || 'IFRAME' !== node.tagName || node.wpogBox || ! node.parentNode || node.offsetWidth < 60 || node.offsetHeight < 60 ) {
			return;
		}
		var box = d.createElement( 'div' );
		var list = held.get( node );
		var r = ( list.src || list.srcdoc ).rule;
		box.className = 'wpog-embed';
		box.style.minHeight = node.offsetHeight + 'px';
		setAttr.call( box, 'data-wpog-category', r.category );
		if ( r.service ) {
			setAttr.call( box, 'data-wpog-service', r.service );
		}
		box.wpogFrame = node;
		node.wpogBox = box;
		node.wpogDisplay = node.style.display;
		node.style.display = 'none';
		insertBefore.call( node.parentNode, box, node.nextSibling );
	}

	/** Stand-in for a connection that is refused: it fails as if there were no network. */
	function dead( win, url, events, more ) {
		var x = new win.EventTarget();
		var nothing = function () {};
		Object.assign( x, { url: String( url ), readyState: 3, bufferedAmount: 0, protocol: '', extensions: '', send: nothing, close: nothing, postMessage: nothing, terminate: nothing }, more );
		w.setTimeout( function () {
			events.forEach( function ( type ) {
				var e = 'close' === type ? new win.CloseEvent( type, { code: 1006 } ) : new win.Event( type );
				x.dispatchEvent( e );
				if ( 'function' === typeof x[ 'on' + type ] ) {
					x[ 'on' + type ]( e );
				}
			} );
		}, 0 );
		return x;
	}

	/** Rule for the file of a worker, or for what a worker made in the page imports. */
	function workerRule( url ) {
		var r = refused( url );
		if ( ! r && /^blob:/.test( url ) ) {
			try {
				var x = new XMLHttpRequest();
				x.open( 'GET', url, false );
				x.send();
				r = imports( x.responseText );
			} catch ( e ) {}
		}
		return r;
	}

	/** Watch a document or a shadow root for elements and styles added to it. */
	function join( root ) {
		if ( 9 === root.nodeType ) {
			watched.push( root );
		}
		watcher.observe( root, { childList: true, subtree: true } );
		watchStyle( root );
	}

	/** Frames without an address of their own run code of this page with their own set of functions. */
	var known = new WeakSet();
	function adoptFrame( win ) {
		try {
			if ( ! locked || ! win || win === w || win.WPOG_GATE ) {
				return;
			}
			if ( ! known.has( win.Element ) ) {
				known.add( win.Element );
				guard( win );
			}
			if ( ! known.has( win.document ) ) {
				known.add( win.document );
				guardWrite( win.document );
				join( win.document );
			}
		} catch ( e ) {
			// A frame of another site.
		}
	}

	/** Wrap what makes the browser load something, in this window or in one of its frames. */
	function guard( win ) {
		var E = win.Element.prototype;
		var N = win.Node.prototype;
		var nativeSet = E.setAttribute;
		var nativeSetNS = E.setAttributeNS;

		function describe( proto, name, change ) {
			var p = proto && Object.getOwnPropertyDescriptor( proto, name );
			if ( p && p.configurable && ( p.get || p.set ) ) {
				Object.defineProperty( proto, name, Object.assign( { configurable: true, enumerable: p.enumerable, get: p.get, set: p.set }, change( p ) ) );
			}
		}
		function property( type, name ) {
			var key = name.toLowerCase();
			describe( win[ type ] && win[ type ].prototype, name, function ( p ) {
				return {
					get: function () {
						var list = held.get( this );
						return list && list[ key ] ? list[ key ].value : p.get.call( this );
					},
					set: function ( value ) {
						var r = denied( key, value );
						if ( r ) {
							hold( this, key, String( value ), r );
						} else {
							drop( this, key );
							p.set.call( this, value );
						}
					},
				};
			} );
		}
		function wrap( proto, name, before ) {
			var native = proto && proto[ name ];
			if ( native ) {
				proto[ name ] = function () {
					if ( locked ) {
						before( arguments, this );
					}
					return native.apply( this, arguments );
				};
			}
		}
		/** Constructors: make( arguments, native ) may return something else. */
		function creator( name, make ) {
			var native = win[ name ];
			if ( native ) {
				win[ name ] = new Proxy( native, {
					construct: function ( target, args, self ) {
						return ( locked && make( args, target ) ) || Reflect.construct( target, args, self );
					},
				} );
			}
		}

		[ 'HTMLScriptElement src', 'HTMLIFrameElement src srcdoc', 'HTMLImageElement src srcset', 'HTMLLinkElement href imageSrcset', 'HTMLEmbedElement src', 'HTMLFrameElement src', 'HTMLObjectElement data', 'HTMLMediaElement src', 'HTMLVideoElement poster', 'HTMLSourceElement src srcset', 'HTMLTrackElement src', 'HTMLInputElement src' ].forEach( function ( row ) {
			row.split( ' ' ).forEach( function ( name, i, all ) {
				if ( i ) {
					property( all[ 0 ], name );
				}
			} );
		} );

		function setter( native, at ) {
			return function () {
				var list = LOADS[ this.tagName ];
				var name = list && String( arguments[ at ] ).toLowerCase();
				if ( list && list.indexOf( name ) >= 0 ) {
					var r = denied( name, arguments[ at + 1 ] );
					if ( r ) {
						hold( this, name, String( arguments[ at + 1 ] ), r );
						return;
					}
					drop( this, name );
				}
				return native.apply( this, arguments );
			};
		}
		E.setAttribute = setter( nativeSet, 0 );
		E.setAttributeNS = setter( nativeSetNS, 1 );

		/** Added nodes, or text added to a style element. */
		function nodes( args, parent ) {
			for ( var i = 0; i < args.length; i++ ) {
				if ( isStyle( parent ) ) {
					if ( 'string' === typeof args[ i ] ) {
						args[ i ] = css( args[ i ], parent );
					} else if ( args[ i ] && 3 === args[ i ].nodeType ) {
						var text = css( args[ i ].data, parent );
						if ( text !== args[ i ].data ) {
							args[ i ].data = text;
						}
					}
				} else {
					check( args[ i ] );
				}
			}
		}
		function first( args, parent ) {
			nodes( [ args[ 0 ] ], parent );
		}
		function markup( at ) {
			return function ( args ) {
				args[ at ] = clean( args[ at ] );
			};
		}
		[ 'appendChild', 'insertBefore', 'replaceChild' ].forEach( function ( name ) {
			wrap( N, name, first );
		} );
		[ 'append', 'prepend', 'before', 'after', 'replaceWith', 'replaceChildren' ].forEach( function ( name ) {
			wrap( E, name, nodes );
			wrap( win.DocumentFragment.prototype, name, nodes );
		} );
		wrap( E, 'insertAdjacentElement', function ( args ) {
			check( args[ 1 ] );
		} );
		wrap( E, 'insertAdjacentHTML', markup( 1 ) );
		wrap( win.Range.prototype, 'createContextualFragment', markup( 0 ) );
		var shadow = win.ShadowRoot && win.ShadowRoot.prototype;
		[ E, shadow ].forEach( function ( proto ) {
			var native = proto && proto.setHTMLUnsafe;
			if ( native ) {
				proto.setHTMLUnsafe = function () {
					arguments[ 0 ] = clean( arguments[ 0 ] );
					native.apply( this, arguments );
					findRoots( this );
				};
			}
		} );
		function writes( p ) {
			return {
				set: function ( value ) {
					p.set.call( this, isStyle( this ) ? css( value, this ) : TEXT.test( this.tagName ) ? value : clean( value, this ) );
				},
			};
		}
		describe( E, 'innerHTML', writes );
		describe( E, 'outerHTML', function ( p ) {
			return {
				set: function ( value ) {
					p.set.call( this, clean( value, this.parentNode ) );
				},
			};
		} );
		describe( shadow, 'innerHTML', writes );
		describe( N, 'textContent', function ( p ) {
			return {
				set: function ( value ) {
					p.set.call( this, locked && isStyle( this ) ? css( value, this ) : value );
				},
			};
		} );
		var attach = E.attachShadow;
		if ( attach ) {
			E.attachShadow = function () {
				var root = attach.apply( this, arguments );
				join( root );
				return root;
			};
		}
		var sheetProto = win.CSSStyleSheet.prototype;
		wrap( sheetProto, 'insertRule', function ( args ) {
			args[ 0 ] = css( String( args[ 0 ] ) ).trim() || '@media not all{}';
		} );
		[ 'replace', 'replaceSync' ].forEach( function ( name ) {
			wrap( sheetProto, name, function ( args ) {
				args[ 0 ] = css( args[ 0 ] );
			} );
		} );
		// Not every browser lets these be wrapped; styleWatcher sees the change in the others.
		var paint = function ( p ) {
			return {
				set: function ( value ) {
					p.set.call( this, css( value ) );
				},
			};
		};
		wrap( win.CSSStyleDeclaration.prototype, 'setProperty', function ( args ) {
			args[ 1 ] = css( args[ 1 ] );
		} );
		describe( win.CSSStyleDeclaration.prototype, 'cssText', paint );
		var styles = win.CSSStyleProperties || win.CSS2Properties;
		[ 'background', 'backgroundImage', 'borderImage', 'borderImageSource', 'content', 'cursor', 'listStyle', 'listStyleImage', 'mask', 'maskImage', 'webkitMask', 'webkitMaskImage' ].forEach( function ( name ) {
			[ name, name.replace( /[A-Z]/g, '-$&' ).replace( /^webkit/, '-webkit' ).toLowerCase() ].forEach( function ( key, i ) {
				if ( styles && ( ! i || key !== name ) ) {
					describe( styles.prototype, key, paint );
				}
			} );
		} );
		describe( win.HTMLIFrameElement.prototype, 'contentWindow', function ( p ) {
			return {
				get: function () {
					var inner = p.get.call( this );
					adoptFrame( inner );
					return inner;
				},
			};
		} );
		describe( win.HTMLIFrameElement.prototype, 'contentDocument', function ( p ) {
			return {
				get: function () {
					var doc = p.get.call( this );
					adoptFrame( doc && doc.defaultView );
					return doc;
				},
			};
		} );

		// Requests sent without an element.
		var beacon = win.navigator.sendBeacon;
		if ( beacon ) {
			win.navigator.sendBeacon = function ( url ) {
				return refused( url ) ? true : beacon.apply( win.navigator, arguments );
			};
		}
		var fetch = win.fetch;
		win.fetch = function ( input ) {
			return refused( input && input.url ? input.url : String( input ) ) ? Promise.reject( new TypeError( 'Blocked until consent' ) ) : fetch.apply( win, arguments );
		};
		var X = win.XMLHttpRequest.prototype;
		var open = X.open;
		var send = X.send;
		X.open = function ( method, url ) {
			this.wpogStop = !! refused( url );
			return open.apply( this, arguments );
		};
		X.send = function () {
			if ( ! this.wpogStop ) {
				return send.apply( this, arguments );
			}
			var x = this;
			w.setTimeout( function () {
				x.dispatchEvent( new ProgressEvent( 'error' ) );
				x.dispatchEvent( new ProgressEvent( 'loadend' ) );
			}, 0 );
		};
		creator( 'WebSocket', function ( args ) {
			return refused( args[ 0 ] ) && dead( win, args[ 0 ], [ 'error', 'close' ] );
		} );
		creator( 'EventSource', function ( args ) {
			return refused( args[ 0 ] ) && dead( win, args[ 0 ], [ 'error' ], { readyState: 2 } );
		} );
		creator( 'Worker', function ( args ) {
			return workerRule( String( args[ 0 ] ) ) && dead( win, args[ 0 ], [ 'error' ] );
		} );
		creator( 'SharedWorker', function ( args ) {
			return workerRule( String( args[ 0 ] ) ) && dead( win, args[ 0 ], [ 'error' ], { port: new MessageChannel().port1 } );
		} );
		creator( 'Audio', function ( args, native ) {
			var audio = refused( args[ 0 ] ) && new native();
			if ( audio ) {
				audio.src = args[ 0 ];
			}
			return audio;
		} );
		creator( 'FontFace', function ( args, native ) {
			var r = 'string' === typeof args[ 1 ] && painted( plain( args[ 1 ] ) );
			var font = r && new native( args[ 0 ], 'url("data:,")', args[ 2 ] || {} );
			if ( font ) {
				fonts.push( { font: font, rule: r, list: win.document.fonts, make: function () {
					return new native( args[ 0 ], args[ 1 ], args[ 2 ] || {} );
				} } );
			}
			return font;
		} );

		// A form sent by a script into a frame is a request in disguise; one sent by a person is not.
		[ 'submit', 'requestSubmit' ].forEach( function ( name ) {
			var native = win.HTMLFormElement.prototype[ name ];
			if ( native ) {
				win.HTMLFormElement.prototype[ name ] = function () {
					var person = win.navigator.userActivation;
					if ( ! person || person.isActive || /^(_self|_top|_parent|_blank)?$/i.test( getAttr.call( this, 'target' ) || '' ) || ! refused( getAttr.call( this, 'action' ) ) ) {
						return native.apply( this, arguments );
					}
				};
			}
		} );
	}

	var watcher = new MutationObserver( function ( list ) {
		var work = parsing;
		list.forEach( function ( m ) {
			m.addedNodes.forEach( function ( n ) {
				if ( 1 !== n.nodeType ) {
					return;
				}
				if ( lateOnes.size ) {
					if ( n.hasAttribute( 'data-wpog-late' ) ) {
						adopt( n );
					}
					n.querySelectorAll( '[data-wpog-late]' ).forEach( adopt );
				}
				if ( locked && LOADS[ n.tagName ] ) {
					checkOne( n );
				}
				if ( n.isConnected && ( n.hasAttribute( 'data-wpog-key' ) || ( ! parsing && n.querySelector( '[data-wpog-key]' ) ) ) ) {
					// Also copies of a template, which may land in a shadow root.
					work = true;
					roots.add( n.getRootNode() );
				}
			} );
		} );
		if ( work ) {
			sweep();
		}
		held.forEach( function ( unused, n ) {
			if ( n.isConnected ) {
				cover( n );
			}
		} );
	} );

	w.addEventListener( 'DOMContentLoaded', function () {
		ready = true;
		w.setTimeout( settle, 0 );
	}, true );
	d.addEventListener( 'readystatechange', function () {
		if ( parsing ) {
			parsing = false;
			if ( C.shadow ) {
				findRoots( d );
			}
			sweep();
		}
	} );

	function apply() {
		update();
		mapsLeft.forEach( function ( write ) {
			write();
		} );
		repaint();
		sweep();
		held.forEach( function ( unused, n ) {
			release( n );
		} );
	}

	/* Public */

	G.gpc = C.gpc && true === navigator.globalPrivacyControl;
	G.match = match;
	G.allowed = allowed;
	G.choice = function () {
		return choice;
	};
	/** Call fn( choice ) now, if there is one, and before anything is restored after a change. */
	G.on = function ( fn ) {
		listeners.push( fn );
		if ( choice ) {
			fn( choice );
		}
	};
	G.restore = function ( categories, each ) {
		var next = { categories: categories || {}, services: each || {} };
		if ( choice && JSON.stringify( [ next.categories, next.services ] ) === JSON.stringify( [ choice.categories, choice.services || {} ] ) ) {
			return;
		}
		choice = next;
		update();
		listeners.forEach( function ( fn ) {
			fn( next );
		} );
		apply();
	};
	/** Show one blocked embed for this page view, with the scripts of its service. */
	G.once = function ( box ) {
		var frame = box.wpogFrame;
		if ( frame && held.has( frame ) ) {
			release( frame, true );
			return true;
		}
		var s = trusted( box );
		if ( ! s || ! box.classList.contains( 'wpog-embed' ) ) {
			return false;
		}
		once[ s.slug ] = true;
		update();
		seen.add( box );
		restoreNode( box );
		d.querySelectorAll( 'script[data-wpog-key]' ).forEach( function ( n ) {
			if ( trusted( n ) === s && ! seen.has( n ) ) {
				seen.add( n );
				restoreNode( n );
			}
		} );
		pump();
		held.forEach( function ( unused, n ) {
			if ( 'SCRIPT' === n.tagName ) {
				release( n );
			}
		} );
		return true;
	};

	choice = read();
	update();
	guard( w );
	guardWrite( d );
	join( d );
	d.addEventListener( 'wpog:consent', function ( e ) {
		if ( e.detail && e.detail.categories ) {
			G.restore( e.detail.categories, e.detail.services );
		}
	} );
}( window, document ) );
