( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.hooks || ! wp.compose || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var config = window.utilfogeLexiconData || {};
	var enableAttrs = !!config.enableCustomAttrs;
	var enableAutocomplete = !!config.enableClassAutocomplete;
	var initialClasses = Array.isArray( config.classes ) ? config.classes : [];
	var initialTokens = config.tokens && typeof config.tokens === 'object'
		? config.tokens
		: { colors: {}, typography: {}, spacing: {} };

	var addFilter = wp.hooks.addFilter;
	var createHigherOrderComponent = wp.compose.createHigherOrderComponent;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useMemo = wp.element.useMemo;
	var useRef = wp.element.useRef;
	var useCallback = wp.element.useCallback;
	var InspectorAdvancedControls = wp.blockEditor.InspectorAdvancedControls;
	var TextControl = wp.components.TextControl;
	var Button = wp.components.Button;

	var SIDEBAR_PLUGIN_NAME = 'utilfoge-lexicon-sidebar';
	var SIDEBAR_FULL_ID = SIDEBAR_PLUGIN_NAME + '/' + SIDEBAR_PLUGIN_NAME;

	// Central reactive store shared by GB v2 block filters, Global Styles bar, and Lexicon sidebar.
	var listeners = [];
	var storeState = {
		classes: initialClasses.slice(),
		tokens: {
			colors: Object.assign( {}, initialTokens.colors || {} ),
			typography: Object.assign( {}, initialTokens.typography || {} ),
			spacing: Object.assign( {}, initialTokens.spacing || {} ),
		},
		css: config.combinedCss || '',
		activeTab: 'styles', // 'styles' | 'tokens'
		localInspectorMode: 'visual', // 'visual' | 'css'
		editingSelector: '', // Non-empty selector opens GlobalStyleBuilderView in Lexicon
		pendingBuilderOpts: null, // Optional { atRule, nestedRule } passed from "Go to style source"
	};

	function subscribe( fn ) {
		listeners.push( fn );
		return function () {
			listeners = listeners.filter( function ( l ) { return l !== fn; } );
		};
	}

	function notify() {
		listeners.forEach( function ( fn ) { fn( storeState ); } );
	}

	function getGbStylesBuilder() {
		return ( window.gb && window.gb.stylesBuilder ) ? window.gb.stylesBuilder : null;
	}

	function getGbBlockStyles() {
		return ( window.gb && window.gb.blockStyles ) ? window.gb.blockStyles : null;
	}

	// Build combined live CSS (:root tokens + all Global Styles) right in the browser for <16ms canvas updates.
	function compileBrowserLiveCss( overrideSelector, overrideCss ) {
		var lines = [];
		[ 'colors', 'typography', 'spacing' ].forEach( function ( group ) {
			var map = storeState.tokens[ group ] || {};
			Object.keys( map ).forEach( function ( k ) {
				var cleanKey = k.indexOf( '--' ) === 0 ? k : '--' + k;
				if ( map[ k ] ) {
					lines.push( '  ' + cleanKey + ': ' + map[ k ] + ';' );
				}
			} );
		} );

		var out = lines.length ? ':root {\n' + lines.join( '\n' ) + '\n}\n' : '';
		var seen = {};

		storeState.classes.forEach( function ( item ) {
			if ( ! item || ! item.selector ) return;
			var sel = item.selector;
			var rawCss = ( overrideSelector && sel === overrideSelector && typeof overrideCss === 'string' )
				? overrideCss
				: ( item.css || '' );
			seen[ sel ] = true;
			var trimmed = String( rawCss || '' ).trim();
			if ( ! trimmed ) return;
			if ( trimmed.indexOf( '{' ) !== -1 ) {
				out += trimmed + '\n';
			} else {
				out += sel + ' { ' + trimmed + ' }\n';
			}
		} );

		if ( overrideSelector && ! seen[ overrideSelector ] && overrideCss ) {
			var extra = String( overrideCss ).trim();
			if ( extra ) {
				out += ( extra.indexOf( '{' ) !== -1 ? extra : ( overrideSelector + ' { ' + extra + ' }' ) ) + '\n';
			}
		}

		return out;
	}

	// Inject live CSS into WP 6.7+/7.2 editor-canvas iframe head (and clear static initial tags so property deletions reflect immediately).
	function injectLiveCss( cssText ) {
		var styleId = 'utilfoge-lexicon-live';
		var iframe = document.querySelector( 'iframe[name="editor-canvas"]' );
		var targetDocs = [ document ];
		if ( iframe && iframe.contentDocument && iframe.contentDocument.head ) {
			targetDocs.push( iframe.contentDocument );
		}
		targetDocs.forEach( function ( doc ) {
			// Neutralize static PHP inline style tags once live stylesheet takes ownership.
			[ 'utilfoge-lexicon-canvas-inline-css', 'utilfoge-nuance-canvas-inline-css' ].forEach( function ( oldId ) {
				var oldTag = doc.getElementById( oldId );
				if ( oldTag && oldTag.textContent ) {
					oldTag.textContent = '';
				}
			} );

			var tag = doc.getElementById( styleId );
			if ( ! tag ) {
				tag = doc.createElement( 'style' );
				tag.id = styleId;
				doc.head.appendChild( tag );
			}
			tag.textContent = cssText || '';
		} );
	}

	function ensureIframeObserver() {
		storeState.css = compileBrowserLiveCss();
		injectLiveCss( storeState.css );
		var attempts = 0;
		var timer = setInterval( function () {
			attempts++;
			var iframe = document.querySelector( 'iframe[name="editor-canvas"]' );
			if ( iframe && iframe.contentDocument && iframe.contentDocument.head ) {
				injectLiveCss( storeState.css );
				if ( attempts > 6 ) {
					clearInterval( timer );
				}
			}
			if ( attempts > 25 ) {
				clearInterval( timer );
			}
		}, 500 );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', ensureIframeObserver );
	} else {
		ensureIframeObserver();
	}

	function apiPost( path, body ) {
		if ( wp.apiFetch ) {
			return wp.apiFetch( {
				path: path,
				method: 'POST',
				data: body,
			} );
		}
		return fetch( '/wp-json' + path, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.restNonce || '',
			},
			body: JSON.stringify( body ),
		} ).then( function ( r ) { return r.json(); } );
	}

	// Hydrate GenerateBlocks v2 nested `styles` (`data`) object from existing CSS rules whenever `entry.data` is empty.
	function hydrateEntryData( entry ) {
		if ( ! entry ) {
			return {};
		}
		if ( entry.data && typeof entry.data === 'object' && ! Array.isArray( entry.data ) && Object.keys( entry.data ).length > 0 ) {
			return JSON.parse( JSON.stringify( entry.data ) );
		}
		var rawCss = String( entry.css || '' ).trim();
		if ( ! rawCss ) {
			return {};
		}
		var sb = getGbStylesBuilder();
		if ( sb && typeof sb.cssToStyles === 'function' ) {
			try {
				var fullRule = rawCss.indexOf( '{' ) !== -1
					? rawCss
					: ( ( entry.selector || ( '.' + entry.name ) ) + ' { ' + rawCss + ' }' );
				var parsed = sb.cssToStyles( fullRule );
				if ( parsed && typeof parsed === 'object' && Object.keys( parsed ).length > 0 ) {
					return parsed;
				}
			} catch ( err ) {
				// Fallback below.
			}
		}
		if ( sb && typeof sb.parseCssToStyles === 'function' ) {
			try {
				return sb.parseCssToStyles( rawCss ) || {};
			} catch ( err2 ) {
				return {};
			}
		}
		return {};
	}

	// Seed virtual `gblocks_styles` entity records in @wordpress/core-data so GB v2's StylesBuilder
	// natively renders purple Global inheritance dots and "Go to style source" popovers on local blocks.
	var entitiesRegistered = false;
	function syncGbStyleEntities() {
		if ( ! wp.data || ! wp.data.dispatch ) {
			return;
		}
		var coreDispatch = wp.data.dispatch( 'core' );
		if ( ! coreDispatch ) {
			return;
		}
		try {
			if ( ! entitiesRegistered && typeof coreDispatch.addEntities === 'function' ) {
				entitiesRegistered = true;
				coreDispatch.addEntities( [
					{
						name: 'gblocks_styles',
						kind: 'postType',
						baseURL: '/utilfoge/v1/lexicon/gb-styles-entities',
						key: 'id',
					},
				] );
			}
			if ( typeof coreDispatch.receiveEntityRecords === 'function' ) {
				var records = storeState.classes.map( function ( entry, idx ) {
					return {
						id: idx + 1,
						gb_style_selector: entry.selector || ( '.' + entry.name ),
						gb_style_data: hydrateEntryData( entry ),
						gb_style_css: entry.css || '',
						gb_style_targets: Array.isArray( entry.targets ) ? entry.targets : [],
					};
				} );
				coreDispatch.receiveEntityRecords(
					'postType',
					'gblocks_styles',
					records,
					{ context: 'view', per_page: -1 },
					true
				);
			}
		} catch ( err ) {
			// Safe no-op if core store is not ready yet.
		}
	}

	setTimeout( syncGbStyleEntities, 150 );

	function isTargetBlock( name ) {
		return typeof name === 'string' && name.indexOf( 'generateblocks/' ) === 0;
	}

	function sanitizeClassToken( raw ) {
		return String( raw || '' )
			.trim()
			.replace( /^\.+/, '' )
			.replace( /[^a-zA-Z0-9_-]/g, '' );
	}

	function parseClasses( str ) {
		return String( str || '' )
			.split( /\s+/ )
			.map( function ( c ) { return c.trim(); } )
			.filter( Boolean );
	}

	function findEntryByName( clsName ) {
		var clean = String( clsName || '' ).replace( /^\.+/, '' );
		for ( var i = 0; i < storeState.classes.length; i++ ) {
			if ( storeState.classes[ i ].name === clean ) {
				return storeState.classes[ i ];
			}
		}
		return null;
	}

	function findEntryBySelector( sel ) {
		var cleanSel = String( sel || '' ).trim();
		for ( var i = 0; i < storeState.classes.length; i++ ) {
			if ( storeState.classes[ i ].selector === cleanSel ) {
				return storeState.classes[ i ];
			}
		}
		var asClass = cleanSel.replace( /^\.+/, '' );
		return findEntryByName( asClass );
	}

	function isClassSelectorEntry( entry ) {
		return !!( entry && typeof entry.selector === 'string' && /^\.[a-zA-Z_-][a-zA-Z0-9_-]*$/.test( entry.selector.trim() ) );
	}

	function openGeneralSidebarSafe( sidebarName ) {
		if ( ! wp.data || ! wp.data.dispatch ) return;
		var editPostDispatch = wp.data.dispatch( 'core/edit-post' );
		if ( editPostDispatch && typeof editPostDispatch.openGeneralSidebar === 'function' ) {
			editPostDispatch.openGeneralSidebar( sidebarName );
			return;
		}
		var interfaceDispatch = wp.data.dispatch( 'core/interface' );
		if ( interfaceDispatch && typeof interfaceDispatch.enableComplementaryArea === 'function' ) {
			interfaceDispatch.enableComplementaryArea( 'core', sidebarName );
		}
	}

	function openGlobalStyleInLexicon( selectorOrName, opts ) {
		var entry = findEntryBySelector( selectorOrName ) || findEntryByName( selectorOrName );
		var targetSel = entry ? entry.selector : ( String( selectorOrName || '' ).indexOf( '.' ) === 0 ? selectorOrName : '.' + sanitizeClassToken( selectorOrName ) );
		if ( ! targetSel || targetSel === '.' ) {
			return;
		}
		storeState.activeTab = 'styles';
		storeState.editingSelector = targetSel;
		storeState.pendingBuilderOpts = opts || null;
		openGeneralSidebarSafe( SIDEBAR_FULL_ID );
		notify();
	}

	function returnToBlockStylesInspector() {
		storeState.editingSelector = '';
		storeState.pendingBuilderOpts = null;
		openGeneralSidebarSafe( 'edit-post/block' );
		var bs = getGbBlockStyles();
		if ( bs && typeof bs.openBlockStylesTab === 'function' ) {
			bs.openBlockStylesTab( 'styles' );
		}
		notify();
	}

	// =========================================================================
	// 1. GLOBAL STYLE NAVIGATION HOOKS & 2-WAY UTILFOGE CSS MODE ENGINE
	//    (No GenerateBlocks Pro feature-gate unlocks; 100% WordPress.org safe)
	// =========================================================================
	// Wire native "Go to style source" from purple Global indicator dots on GB v2 controls.
	addFilter(
		'generateblocks.useBlockStyles.setGlobalStyle',
		'utilfoge-lexicon/set-global-style',
		function () {
			var fn = function ( selector, opts ) {
				openGlobalStyleInLexicon( selector, opts );
				return Promise.resolve();
			};
			fn.handlesGlobalStyleSearch = false;
			return fn;
		}
	);

	addFilter(
		'generateblocks.useBlockStyles.cancelEditGlobalStyle',
		'utilfoge-lexicon/cancel-edit-global-style',
		function () {
			return function () {
				returnToBlockStylesInspector();
				return Promise.resolve();
			};
		}
	);

	function toKebabProp( prop ) {
		var str = String( prop || '' );
		if ( str.indexOf( '--' ) === 0 ) {
			return str;
		}
		return str.replace( /([a-z0-9]|(?=[A-Z]))([A-Z])/g, '$1-$2' ).toLowerCase();
	}

	function formatDeclLines( declMap, indent ) {
		if ( ! declMap || typeof declMap !== 'object' || Array.isArray( declMap ) ) {
			return [];
		}
		var sb = getGbStylesBuilder();
		var lines = [];
		Object.keys( declMap ).sort().forEach( function ( key ) {
			if ( key === 'settings' ) {
				return;
			}
			var val = declMap[ key ];
			if ( val === '' || val === null || typeof val === 'undefined' ) {
				return;
			}
			if ( Array.isArray( val ) ) {
				if ( sb && typeof sb.stylesToCss === 'function' ) {
					var tmp = {};
					tmp[ key ] = val;
					var built = String( sb.stylesToCss( tmp ) || '' ).trim();
					if ( built ) {
						built = built.replace( /;+\s*$/, '' );
						lines.push( indent + built + ';' );
					}
				}
				return;
			}
			if ( typeof val === 'object' ) {
				return;
			}
			lines.push( indent + toKebabProp( key ) + ': ' + val + ';' );
		} );
		return lines;
	}

	function mergeRuleProps( target, incoming ) {
		var out = Object.assign( {}, target || {} );
		if ( ! incoming || typeof incoming !== 'object' || Array.isArray( incoming ) ) {
			return out;
		}
		Object.keys( incoming ).forEach( function ( k ) {
			var nextVal = incoming[ k ];
			var curVal = out[ k ];
			var nextPlain = nextVal && typeof nextVal === 'object' && ! Array.isArray( nextVal );
			var curPlain = curVal && typeof curVal === 'object' && ! Array.isArray( curVal );
			if ( nextPlain && curPlain ) {
				out[ k ] = Object.assign( {}, curVal, nextVal );
			} else if ( nextPlain ) {
				out[ k ] = Object.assign( {}, nextVal );
			} else {
				out[ k ] = nextVal;
			}
		} );
		return out;
	}

	function normalizeNestedSel( nk ) {
		var trimmed = String( nk || '' ).trim();
		if ( ! trimmed || trimmed === '&' ) {
			return '&';
		}
		return trimmed.indexOf( '&' ) === 0 ? trimmed : ( '& ' + trimmed );
	}

	function formatStylesForCssMode( allStyles ) {
		if ( ! allStyles || typeof allStyles !== 'object' || Array.isArray( allStyles ) ) {
			return '& {\n  \n}';
		}

		// Mirror GenerateBlocks v2's Wr() tree grouping so nested selectors and at-rules round-trip cleanly.
		var propertyRules = {};
		var nestedRules = {};
		var atRules = {};

		Object.keys( allStyles ).forEach( function ( key ) {
			var val = allStyles[ key ];
			if ( val === null || typeof val === 'undefined' || val === '' ) {
				return;
			}
			if ( key.indexOf( '@' ) === 0 && typeof val === 'object' && ! Array.isArray( val ) ) {
				atRules[ key ] = mergeRuleProps( atRules[ key ], val );
			} else if ( typeof val === 'object' && ! Array.isArray( val ) ) {
				Object.keys( val ).forEach( function ( subKey ) {
					var subVal = val[ subKey ];
					if ( subVal === null || typeof subVal === 'undefined' || subVal === '' ) {
						return;
					}
					if ( subKey.indexOf( '@' ) === 0 && typeof subVal === 'object' && ! Array.isArray( subVal ) ) {
						var curAt = atRules[ subKey ] || {};
						var patch = {};
						patch[ key ] = subVal;
						atRules[ subKey ] = mergeRuleProps( curAt, patch );
					} else {
						nestedRules[ key ] = nestedRules[ key ] || {};
						nestedRules[ key ][ subKey ] = subVal;
					}
				} );
			} else {
				propertyRules[ key ] = val;
			}
		} );

		var blocks = [];

		var baseLines = formatDeclLines( propertyRules, '  ' );
		if ( baseLines.length > 0 ) {
			blocks.push( '& {\n' + baseLines.join( '\n' ) + '\n}' );
		}

		Object.keys( nestedRules ).sort().forEach( function ( nk ) {
			var nLines = formatDeclLines( nestedRules[ nk ], '  ' );
			if ( nLines.length > 0 ) {
				blocks.push( normalizeNestedSel( nk ) + ' {\n' + nLines.join( '\n' ) + '\n}' );
			}
		} );

		Object.keys( atRules ).sort().forEach( function ( ak ) {
			var atObj = atRules[ ak ] || {};
			var innerBlocks = [];
			var atBaseProps = {};
			var atNested = {};

			Object.keys( atObj ).forEach( function ( subKey ) {
				var subVal = atObj[ subKey ];
				if ( subVal && typeof subVal === 'object' && ! Array.isArray( subVal ) ) {
					atNested[ subKey ] = subVal;
				} else {
					atBaseProps[ subKey ] = subVal;
				}
			} );

			var atBaseLines = formatDeclLines( atBaseProps, '    ' );
			if ( atBaseLines.length > 0 ) {
				innerBlocks.push( '  & {\n' + atBaseLines.join( '\n' ) + '\n  }' );
			}

			Object.keys( atNested ).sort().forEach( function ( nk ) {
				var nestedLines = formatDeclLines( atNested[ nk ], '    ' );
				if ( nestedLines.length > 0 ) {
					innerBlocks.push( '  ' + normalizeNestedSel( nk ) + ' {\n' + nestedLines.join( '\n' ) + '\n  }' );
				}
			} );

			if ( innerBlocks.length > 0 ) {
				blocks.push( ak + ' {\n' + innerBlocks.join( '\n' ) + '\n}' );
			}
		} );

		return blocks.length > 0 ? blocks.join( '\n\n' ) : '& {\n  \n}';
	}

	function toCamelProp( prop ) {
		var clean = String( prop || '' ).trim();
		if ( clean.indexOf( '--' ) === 0 ) {
			return clean;
		}
		return clean.replace( /-([a-z])/g, function ( _, ch ) {
			return ch.toUpperCase();
		} );
	}

	function parseSimpleDecls( declBody ) {
		var out = {};
		String( declBody || '' ).split( ';' ).forEach( function ( seg ) {
			var idx = seg.indexOf( ':' );
			if ( idx === -1 ) {
				return;
			}
			var k = toCamelProp( seg.slice( 0, idx ).trim() );
			var v = seg.slice( idx + 1 ).trim();
			if ( k && v ) {
				out[ k ] = v;
			}
		} );
		return out;
	}

	function parseCssModeToStyles( rawText ) {
		var src = String( rawText || '' );
		var noComments = src.replace( /\/\*[\s\S]*?\*\//g, '' ).trim();

		if ( ! noComments || /^&\s*\{\s*\}$/.test( noComments ) ) {
			return { ok: true, styles: {} };
		}

		// Verify balanced braces before attempting to sync.
		var depth = 0;
		for ( var i = 0; i < noComments.length; i++ ) {
			var ch = noComments.charAt( i );
			if ( ch === '{' ) {
				depth++;
			} else if ( ch === '}' ) {
				depth--;
				if ( depth < 0 ) {
					return { ok: false, error: 'Unclosed { } block' };
				}
			}
		}
		if ( depth !== 0 ) {
			return { ok: false, error: 'Unclosed { } block' };
		}

		var hasBraces = noComments.indexOf( '{' ) !== -1;
		var normalized = hasBraces ? noComments : ( '& {\n' + noComments + '\n}' );

		// Guard incomplete mid-typing declarations inside innermost { ... } blocks.
		var bodyMatches = normalized.match( /\{[^{}]*\}/g ) || [];
		for ( var b = 0; b < bodyMatches.length; b++ ) {
			var inner = bodyMatches[ b ].slice( 1, -1 );
			var parts = inner.split( ';' );
			for ( var p = 0; p < parts.length; p++ ) {
				var seg = parts[ p ].trim();
				if ( ! seg ) {
					continue;
				}
				if ( ! /^[a-zA-Z_-][a-zA-Z0-9_-]*\s*:\s*.+$/s.test( seg ) ) {
					return { ok: false, error: 'Complete property: value to sync' };
				}
			}
		}

		var sb = getGbStylesBuilder();
		var parsed = null;
		if ( sb && typeof sb.cssToStyles === 'function' ) {
			try {
				parsed = sb.cssToStyles( normalized );
			} catch ( err ) {
				return { ok: false, error: 'Invalid CSS syntax' };
			}
		} else if ( ! hasBraces ) {
			parsed = parseSimpleDecls( noComments );
		} else {
			// Minimal nested/at-rule fallback when cssToStyles is unavailable.
			parsed = {};
			var topRe = /([^{}]+)\{([^{}]*)\}/g;
			var m;
			while ( ( m = topRe.exec( normalized ) ) !== null ) {
				var sel = m[ 1 ].trim();
				var decls = parseSimpleDecls( m[ 2 ] );
				if ( Object.keys( decls ).length === 0 ) {
					continue;
				}
				if ( sel === '&' ) {
					Object.assign( parsed, decls );
				} else {
					parsed[ sel ] = Object.assign( {}, parsed[ sel ] || {}, decls );
				}
			}
		}

		if ( ! parsed || typeof parsed !== 'object' || Array.isArray( parsed ) ) {
			return { ok: false, error: 'Invalid CSS syntax' };
		}

		var cleaned = ( sb && typeof sb.cleanStylesObject === 'function' )
			? sb.cleanStylesObject( parsed )
			: parsed;

		return { ok: true, styles: cleaned || {} };
	}

	function ModeSwitch( props ) {
		var value = props.value === 'css' ? 'css' : 'visual';
		var onChange = props.onChange;
		return el(
			'div',
			{ className: 'uf-mode-switch', role: 'group', 'aria-label': 'Style editor mode' },
			el(
				'button',
				{
					type: 'button',
					className: value === 'visual' ? 'is-active' : '',
					'aria-pressed': value === 'visual',
					onClick: function () {
						if ( onChange ) onChange( 'visual' );
					},
				},
				'Visual'
			),
			el(
				'button',
				{
					type: 'button',
					className: value === 'css' ? 'is-active' : '',
					'aria-pressed': value === 'css',
					onClick: function () {
						if ( onChange ) onChange( 'css' );
					},
				},
				'CSS'
			)
		);
	}

	function UtilfogeCssEditor( props ) {
		var selectorLabel = props.selectorLabel || '&';
		var allStyles = props.allStyles || {};
		var onApplyStyles = props.onApplyStyles;
		var externalSyncKey = props.externalSyncKey || '';

		var _text = useState( function () { return formatStylesForCssMode( allStyles ); } );
		var text = _text[ 0 ];
		var setText = _text[ 1 ];

		var _status = useState( { ok: true, msg: '' } );
		var status = _status[ 0 ];
		var setStatus = _status[ 1 ];

		var _varOpen = useState( false );
		var varOpen = _varOpen[ 0 ];
		var setVarOpen = _varOpen[ 1 ];

		var _varQuery = useState( '' );
		var varQuery = _varQuery[ 0 ];
		var setVarQuery = _varQuery[ 1 ];

		var _cursorPos = useState( 0 );
		var cursorPos = _cursorPos[ 0 ];
		var setCursorPos = _cursorPos[ 1 ];

		var isFocusedRef = useRef( false );
		var textareaRef = useRef( null );
		var gutterRef = useRef( null );
		var serializedStyles = JSON.stringify( allStyles || {} );

		useEffect( function () {
			if ( ! isFocusedRef.current ) {
				setText( formatStylesForCssMode( allStyles ) );
				setStatus( { ok: true, msg: '' } );
			}
		}, [ serializedStyles, externalSyncKey ] );

		var allTokens = [];
		[ 'colors', 'spacing', 'typography' ].forEach( function ( grp ) {
			var map = storeState.tokens[ grp ] || {};
			Object.keys( map ).forEach( function ( k ) {
				var cleanKey = k.indexOf( '--' ) === 0 ? k : '--' + k;
				allTokens.push( { key: cleanKey, group: grp, val: String( map[ k ] || '' ) } );
			} );
		} );

		var popoverTokens = allTokens.filter( function ( item ) {
			var q = varQuery.trim().toLowerCase();
			if ( ! q ) return true;
			return item.key.toLowerCase().indexOf( q ) !== -1 || item.val.toLowerCase().indexOf( q ) !== -1;
		} );

		// Inline `--` autocomplete detection from text immediately before cursor.
		var beforeCursor = text.slice( 0, Math.min( cursorPos, text.length ) );
		var inlineMatch = isFocusedRef.current ? beforeCursor.match( /(var\()?(--[a-zA-Z0-9_-]*)$/ ) : null;
		var inlineSuggestions = [];
		if ( inlineMatch ) {
			var partialLower = inlineMatch[ 2 ].toLowerCase();
			inlineSuggestions = allTokens.filter( function ( item ) {
				return item.key.toLowerCase().indexOf( partialLower ) === 0;
			} ).slice( 0, 6 );
		}

		function handleChange( nextText, nextCursor ) {
			setText( nextText );
			if ( typeof nextCursor === 'number' ) {
				setCursorPos( nextCursor );
			}
			var res = parseCssModeToStyles( nextText );
			if ( res.ok ) {
				setStatus( { ok: true, msg: '' } );
				if ( typeof onApplyStyles === 'function' ) {
					onApplyStyles( res.styles );
				}
			} else {
				setStatus( { ok: false, msg: res.error } );
			}
		}

		function setSelectionSoon( pos ) {
			if ( typeof window.requestAnimationFrame === 'function' ) {
				window.requestAnimationFrame( function () {
					if ( textareaRef.current && typeof textareaRef.current.setSelectionRange === 'function' ) {
						textareaRef.current.setSelectionRange( pos, pos );
					}
				} );
			}
		}

		function handleKeyDown( e ) {
			var target = e.target;
			var start = typeof target.selectionStart === 'number' ? target.selectionStart : text.length;
			var end = typeof target.selectionEnd === 'number' ? target.selectionEnd : start;

			if ( e.key === 'Tab' ) {
				e.preventDefault();
				var tabbed = text.slice( 0, start ) + '  ' + text.slice( end );
				handleChange( tabbed, start + 2 );
				setSelectionSoon( start + 2 );
			} else if ( e.key === 'Enter' ) {
				var lineStart = text.lastIndexOf( '\n', start - 1 ) + 1;
				var curLineBefore = text.slice( lineStart, start );
				var indentMatch = curLineBefore.match( /^[ \t]*/ );
				var baseIndent = indentMatch ? indentMatch[ 0 ] : '';
				if ( curLineBefore.trim().slice( -1 ) === '{' ) {
					e.preventDefault();
					var nextIndent = baseIndent + '  ';
					var inserted = '\n' + nextIndent;
					var afterVal = text.slice( 0, start ) + inserted + text.slice( end );
					handleChange( afterVal, start + inserted.length );
					setSelectionSoon( start + inserted.length );
				}
			} else if ( e.key === 'Escape' && varOpen ) {
				e.preventDefault();
				setVarOpen( false );
			}
		}

		function insertTokenAtCursor( tokenKey ) {
			var cleanVar = tokenKey.indexOf( '--' ) === 0 ? tokenKey : '--' + tokenKey;
			var snippet = 'var(' + cleanVar + ')';
			var ta = textareaRef.current;
			var start = ( ta && typeof ta.selectionStart === 'number' ) ? ta.selectionStart : text.length;
			var end = ( ta && typeof ta.selectionEnd === 'number' ) ? ta.selectionEnd : start;
			var nextVal = text.slice( 0, start ) + snippet + text.slice( end );
			var nextPos = start + snippet.length;
			handleChange( nextVal, nextPos );
			setVarOpen( false );
			setVarQuery( '' );
			if ( ta && typeof ta.focus === 'function' ) {
				ta.focus();
				setSelectionSoon( nextPos );
			}
		}

		function applyInlineToken( tokenKey ) {
			if ( ! inlineMatch ) {
				insertTokenAtCursor( tokenKey );
				return;
			}
			var matchLen = inlineMatch[ 0 ].length;
			var start = Math.max( 0, Math.min( cursorPos, text.length ) - matchLen );
			var hasClosing = text.charAt( Math.min( cursorPos, text.length ) ) === ')' && !!inlineMatch[ 1 ];
			var snippet = hasClosing ? ( 'var(' + tokenKey ) : ( 'var(' + tokenKey + ')' );
			var nextVal = text.slice( 0, start ) + snippet + text.slice( Math.min( cursorPos, text.length ) );
			var nextPos = start + snippet.length;
			handleChange( nextVal, nextPos );
			if ( textareaRef.current && typeof textareaRef.current.focus === 'function' ) {
				textareaRef.current.focus();
				setSelectionSoon( nextPos );
			}
		}

		var lineCount = Math.max( 1, text.split( '\n' ).length );
		var lineNums = [];
		for ( var ln = 1; ln <= lineCount; ln++ ) {
			lineNums.push( el( 'div', { key: ln }, String( ln ) ) );
		}

		return el(
			'div',
			{ className: 'uf-css-editor', 'data-utilfoge-css-editor': selectorLabel },
			el(
				'div',
				{ className: 'uf-css-card' },
				el(
					'div',
					{ className: 'uf-css-editor__head' },
					el( 'code', { className: 'uf-css-editor__selector', title: selectorLabel }, selectorLabel ),
					el(
						'div',
						{ className: 'uf-css-editor__actions' },
						el(
							'button',
							{
								type: 'button',
								className: 'uf-css-tb-btn' + ( varOpen ? ' is-active' : '' ),
								title: 'Insert design token variable',
								onClick: function () { setVarOpen( ! varOpen ); },
							},
							'var()'
						),
						el(
							'button',
							{
								type: 'button',
								className: 'uf-css-tb-btn',
								title: 'Format CSS',
								onClick: function () {
									setText( formatStylesForCssMode( allStyles ) );
									setStatus( { ok: true, msg: '' } );
								},
							},
							'Format'
						)
					)
				),
				varOpen && el(
					'div',
					{ className: 'uf-css-var-popover', role: 'dialog', 'aria-label': 'Insert design token' },
					el( 'input', {
						type: 'text',
						className: 'uf-css-var-popover__search',
						placeholder: 'Filter tokens...',
						value: varQuery,
						autoFocus: true,
						onChange: function ( e ) { setVarQuery( e.target.value ); },
						onKeyDown: function ( e ) {
							if ( e.key === 'Escape' ) {
								setVarOpen( false );
							}
						},
					} ),
					el(
						'div',
						{ className: 'uf-css-var-popover__list' },
						popoverTokens.length === 0
							? el( 'div', { className: 'uf-css-var-popover__empty' }, 'No matching tokens.' )
							: popoverTokens.map( function ( item ) {
								return el(
									'button',
									{
										type: 'button',
										key: item.group + ':' + item.key,
										className: 'uf-css-var-row',
										onMouseDown: function ( ev ) { ev.preventDefault(); },
										onClick: function () { insertTokenAtCursor( item.key ); },
									},
									el(
										'span',
										{ className: 'uf-css-var-row__left' },
										item.group === 'colors' && el( 'span', {
											className: 'uf-css-token-dot',
											style: { background: item.val },
										} ),
										el( 'span', { className: 'uf-css-var-row__name' }, item.key )
									),
									el( 'span', { className: 'uf-css-var-row__val' }, item.val )
								);
							} )
					)
				),
				el(
					'div',
					{ className: 'uf-css-body' },
					el( 'div', { className: 'uf-css-gutter', ref: gutterRef, 'aria-hidden': 'true' }, lineNums ),
					el( 'textarea', {
						ref: textareaRef,
						className: 'uf-css-editor__textarea',
						spellCheck: false,
						autoComplete: 'off',
						autoCorrect: 'off',
						autoCapitalize: 'off',
						value: text,
						placeholder: '& {\n  padding: 1.5rem;\n}',
						onFocus: function ( e ) {
							isFocusedRef.current = true;
							if ( e.target && typeof e.target.selectionStart === 'number' ) {
								setCursorPos( e.target.selectionStart );
							}
						},
						onBlur: function () { isFocusedRef.current = false; },
						onClick: function ( e ) {
							if ( e.target && typeof e.target.selectionStart === 'number' ) {
								setCursorPos( e.target.selectionStart );
							}
						},
						onKeyUp: function ( e ) {
							if ( e.target && typeof e.target.selectionStart === 'number' ) {
								setCursorPos( e.target.selectionStart );
							}
						},
						onScroll: function ( e ) {
							if ( gutterRef.current ) {
								gutterRef.current.scrollTop = e.target.scrollTop;
							}
						},
						onKeyDown: handleKeyDown,
						onChange: function ( e ) {
							var nextCur = ( e.target && typeof e.target.selectionStart === 'number' )
								? e.target.selectionStart
								: e.target.value.length;
							handleChange( e.target.value, nextCur );
						},
					} )
				),
				inlineSuggestions.length > 0 && el(
					'div',
					{ className: 'uf-css-inline-ac', role: 'listbox', 'aria-label': 'Token suggestions' },
					inlineSuggestions.map( function ( item ) {
						return el(
							'button',
							{
								type: 'button',
								key: item.group + ':' + item.key,
								className: 'uf-css-inline-ac__item',
								onMouseDown: function ( ev ) { ev.preventDefault(); },
								onClick: function () { applyInlineToken( item.key ); },
							},
							item.group === 'colors' && el( 'span', {
								className: 'uf-css-token-dot',
								style: { background: item.val },
							} ),
							el( 'span', null, item.key )
						);
					} )
				),
				! status.ok && el(
					'div',
					{ className: 'uf-css-error-bar', role: 'status' },
					status.msg
				)
			),
			el(
				'p',
				{ className: 'uf-css-editor__help' },
				'Use & for this selector (&:hover, @media). Type -- to autocomplete tokens.'
			)
		);
	}

	// =========================================================================
	// 2. INJECT LEXICON DESIGN TOKENS INTO GENERATEBLOCKS V2 PICKERS
	// =========================================================================
	addFilter(
		'generateblocks.components.colorPalettes',
		'utilfoge-lexicon/color-palettes',
		function ( palettes ) {
			var colorsMap = storeState.tokens.colors || {};
			var keys = Object.keys( colorsMap );
			if ( ! keys.length ) {
				return palettes;
			}
			var lexiconColors = keys.map( function ( k ) {
				var cleanVar = k.indexOf( '--' ) === 0 ? k : '--' + k;
				var shortName = cleanVar.replace( /^--/, '' );
				return {
					name: shortName,
					slug: 'utilfoge-' + shortName,
					color: 'var(' + cleanVar + ')',
				};
			} );

			var base = Array.isArray( palettes ) ? palettes.slice() : [];
			// Normalize flat array into grouped palette format if needed.
			if ( base.length > 0 && ! Array.isArray( base[ 0 ].colors ) ) {
				base = [
					{
						name: 'Theme',
						slug: 'theme',
						colors: base,
					},
				];
			}
			return [
				{
					name: 'Lexicon Tokens',
					slug: 'utilfoge-lexicon-tokens',
					colors: lexiconColors,
				},
			].concat( base );
		}
	);

	addFilter(
		'generateblocks.control.props',
		'utilfoge-lexicon/variable-presets',
		function ( componentProps, ctx ) {
			if ( ! ctx || ! ctx.capabilities || ! ctx.capabilities.variablePresets || ! componentProps ) {
				return componentProps;
			}
			var cssProp = String( ctx.cssProp || '' );
			var isTypo = /font|lineHeight|letterSpacing|wordSpacing/i.test( cssProp );
			var existing = Array.isArray( componentProps.presets ) ? componentProps.presets.slice() : [];
			var seen = {};
			existing.forEach( function ( p ) {
				if ( p && p.name ) seen[ p.name ] = true;
			} );

			var added = [];
			var primaryGroup = isTypo ? 'typography' : 'spacing';
			var secondaryGroup = isTypo ? 'spacing' : 'typography';

			[ primaryGroup, secondaryGroup ].forEach( function ( grp ) {
				var map = storeState.tokens[ grp ] || {};
				var grpLabel = grp === 'typography' ? 'Lexicon Typography' : 'Lexicon Spacing';
				Object.keys( map ).forEach( function ( k ) {
					var cleanVar = k.indexOf( '--' ) === 0 ? k : '--' + k;
					if ( seen[ cleanVar ] ) return;
					if ( grp === 'typography' && cleanVar.indexOf( 'font-' ) !== -1 && cssProp !== 'fontFamily' ) {
						return;
					}
					seen[ cleanVar ] = true;
					added.push( {
						name: cleanVar,
						label: cleanVar.replace( /^--/, '' ),
						value: String( map[ k ] || '' ),
						group: grpLabel,
					} );
				} );
			} );

			if ( ! added.length ) {
				return componentProps;
			}

			return Object.assign( {}, componentProps, {
				presets: existing.concat( added ),
				presetToggleLabel: componentProps.presetToggleLabel || 'Design tokens',
			} );
		}
	);

	// =========================================================================
	// 3. BLOCK-LEVEL GLOBAL STYLES BAR (TOP OF GENERATEBLOCKS V2 INSPECTOR)
	// =========================================================================
	function compileStylesObjectToCss( selector, stylesData ) {
		var sb = getGbStylesBuilder();
		if ( sb && typeof sb.getCss === 'function' ) {
			return sb.getCss( selector, stylesData || {}, 'frontend' ).catch( function () {
				return fallbackSerializeStyles( selector, stylesData );
			} );
		}
		return Promise.resolve( fallbackSerializeStyles( selector, stylesData ) );
	}

	function fallbackSerializeStyles( selector, stylesData ) {
		var sb = getGbStylesBuilder();
		if ( sb && typeof sb.stylesToCss === 'function' ) {
			var body = sb.stylesToCss( stylesData || {} );
			return body ? ( selector + ' {\n' + body + '\n}' ) : '';
		}
		return '';
	}

	function createAndAttachGlobalStyle( rawClassName, blockAttrs, setAttributes, copyLocalStyles ) {
		var cleanName = sanitizeClassToken( rawClassName );
		if ( ! cleanName ) {
			return Promise.resolve( null );
		}
		var selector = '.' + cleanName;
		var existing = findEntryByName( cleanName );
		if ( existing ) {
			attachGlobalClassToBlock( cleanName, blockAttrs, setAttributes );
			openGlobalStyleInLexicon( existing.selector );
			return Promise.resolve( existing );
		}

		var initialData = ( copyLocalStyles && blockAttrs && blockAttrs.styles && typeof blockAttrs.styles === 'object' )
			? JSON.parse( JSON.stringify( blockAttrs.styles ) )
			: {};

		return compileStylesObjectToCss( selector, initialData ).then( function ( compiledCss ) {
			return apiPost( config.saveStyleUrl, {
				action: 'upsert',
				selector: selector,
				name: cleanName,
				label: cleanName,
				category: 'General',
				data: initialData,
				css: compiledCss || '',
				description: '',
			} ).then( function ( res ) {
				if ( res && res.success ) {
					storeState.classes = res.classes || storeState.classes;
					storeState.css = compileBrowserLiveCss();
					injectLiveCss( storeState.css );
					syncGbStyleEntities();

					// Attach to block globalClasses (and clear local styles if moved so zero duplicate CSS exists).
					var nextGc = Array.isArray( blockAttrs.globalClasses ) ? blockAttrs.globalClasses.slice() : [];
					if ( nextGc.indexOf( cleanName ) === -1 ) {
						nextGc.push( cleanName );
					}
					var cleanCustom = parseClasses( blockAttrs.className ).filter( function ( c ) { return c !== cleanName; } );
					var patch = {
						globalClasses: nextGc,
						className: cleanCustom.join( ' ' ),
					};
					if ( copyLocalStyles ) {
						patch.styles = {};
						patch.css = '';
					}
					setAttributes( patch );

					openGlobalStyleInLexicon( selector );
					return findEntryByName( cleanName );
				}
				return null;
			} );
		} );
	}

	function attachGlobalClassToBlock( clsName, blockAttrs, setAttributes ) {
		var clean = sanitizeClassToken( clsName );
		if ( ! clean ) return;
		if ( Array.isArray( blockAttrs.globalClasses ) ) {
			var nextGc = blockAttrs.globalClasses.slice();
			if ( nextGc.indexOf( clean ) === -1 ) {
				nextGc.push( clean );
			}
			// Strip from className so globalClasses + className never duplicate on save!
			var nextCustom = parseClasses( blockAttrs.className ).filter( function ( c ) { return c !== clean; } );
			setAttributes( {
				globalClasses: nextGc,
				className: nextCustom.join( ' ' ),
			} );
		} else {
			var cur = parseClasses( blockAttrs.className );
			if ( cur.indexOf( clean ) === -1 ) {
				cur.push( clean );
				setAttributes( { className: cur.join( ' ' ) } );
			}
		}
	}

	function detachClassFromBlock( clsName, blockAttrs, setAttributes ) {
		var patch = {};
		if ( Array.isArray( blockAttrs.globalClasses ) && blockAttrs.globalClasses.indexOf( clsName ) !== -1 ) {
			patch.globalClasses = blockAttrs.globalClasses.filter( function ( c ) { return c !== clsName; } );
		}
		var custom = parseClasses( blockAttrs.className );
		if ( custom.indexOf( clsName ) !== -1 ) {
			patch.className = custom.filter( function ( c ) { return c !== clsName; } ).join( ' ' );
		}
		if ( Object.keys( patch ).length > 0 ) {
			setAttributes( patch );
		}
	}

	function BlockGlobalStylesBar( props ) {
		var attrs = props.attributes || {};
		var setAttributes = props.setAttributes;
		var globalClasses = Array.isArray( attrs.globalClasses ) ? attrs.globalClasses : [];
		var hasLocalStyles = !!( attrs.styles && typeof attrs.styles === 'object' && Object.keys( attrs.styles ).length > 0 );

		var _query = useState( '' );
		var query = _query[ 0 ];
		var setQuery = _query[ 1 ];

		var _open = useState( false );
		var isOpen = _open[ 0 ];
		var setOpen = _open[ 1 ];

		var _busy = useState( false );
		var isBusy = _busy[ 0 ];
		var setBusy = _busy[ 1 ];

		var _tick = useState( 0 );
		var setTick = _tick[ 1 ];

		useEffect( function () {
			return subscribe( function () {
				setTick( function ( t ) { return t + 1; } );
			} );
		}, [] );

		var classEntries = storeState.classes.filter( isClassSelectorEntry );
		var cleanQuery = sanitizeClassToken( query );
		var exactMatch = cleanQuery ? findEntryByName( cleanQuery ) : null;

		var suggestions = classEntries.filter( function ( item ) {
			if ( globalClasses.indexOf( item.name ) !== -1 ) {
				return false;
			}
			if ( ! query.trim() ) {
				return true;
			}
			var q = query.trim().toLowerCase();
			return (
				( item.name && item.name.toLowerCase().indexOf( q ) !== -1 ) ||
				( item.selector && item.selector.toLowerCase().indexOf( q ) !== -1 ) ||
				( item.label && item.label.toLowerCase().indexOf( q ) !== -1 )
			);
		} ).slice( 0, 12 );

		function handleCreate( copyLocal ) {
			if ( ! cleanQuery || isBusy ) return;
			setBusy( true );
			createAndAttachGlobalStyle( cleanQuery, attrs, setAttributes, copyLocal ).finally( function () {
				setBusy( false );
				setQuery( '' );
				setOpen( false );
			} );
		}

		var inspectorMode = props.inspectorMode === 'css' ? 'css' : 'visual';
		var onChangeMode = props.onChangeMode;

		return el(
			'div',
			{ className: 'uf-gb-global-bar' },
			el(
				'div',
				{ className: 'uf-gb-global-bar__head' },
				el( 'span', { className: 'uf-gb-global-bar__title' }, 'Global Styles' ),
				el( ModeSwitch, {
					value: inspectorMode,
					onChange: onChangeMode,
				} )
			),
			el(
				'div',
				{
					className: 'uf-gb-global-bar__box',
					onClick: function () { setOpen( true ); },
				},
				globalClasses.map( function ( cls ) {
					return el(
						'span',
						{ key: cls, className: 'uf-gb-global-pill' },
						el( 'span', { className: 'uf-gb-global-pill__dot', 'aria-hidden': 'true' } ),
						el(
							'button',
							{
								type: 'button',
								className: 'uf-gb-global-pill__edit',
								title: 'Edit .' + cls + ' in Lexicon',
								onClick: function ( ev ) {
									ev.stopPropagation();
									var entry = findEntryByName( cls );
									if ( entry ) {
										openGlobalStyleInLexicon( entry.selector );
									} else {
										createAndAttachGlobalStyle( cls, attrs, setAttributes, false );
									}
								},
							},
							'.' + cls
						),
						el(
							'button',
							{
								type: 'button',
								className: 'uf-gb-global-pill__rm',
								'aria-label': 'Detach .' + cls,
								onClick: function ( ev ) {
									ev.stopPropagation();
									detachClassFromBlock( cls, attrs, setAttributes );
								},
							},
							'×'
						)
					);
				} ),
				el( 'input', {
					type: 'text',
					className: 'uf-gb-global-bar__input',
					value: query,
					disabled: isBusy,
					placeholder: globalClasses.length ? 'Add class...' : 'Search or create class...',
					onFocus: function () { setOpen( true ); },
					onBlur: function () { setTimeout( function () { setOpen( false ); }, 180 ); },
					onChange: function ( e ) { setQuery( e.target.value ); setOpen( true ); },
					onKeyDown: function ( e ) {
						if ( e.key === 'Enter' && cleanQuery ) {
							e.preventDefault();
							if ( exactMatch ) {
								attachGlobalClassToBlock( exactMatch.name, attrs, setAttributes );
								setQuery( '' );
								setOpen( false );
							} else {
								handleCreate( false );
							}
						} else if ( e.key === 'Backspace' && ! query && globalClasses.length > 0 ) {
							detachClassFromBlock( globalClasses[ globalClasses.length - 1 ], attrs, setAttributes );
						} else if ( e.key === 'Escape' ) {
							setOpen( false );
						}
					},
				} )
			),
			isOpen && ( suggestions.length > 0 || ( cleanQuery && ! exactMatch ) ) && el(
				'div',
				{ className: 'uf-gb-global-bar__menu' },
				cleanQuery && ! exactMatch && el(
					Fragment,
					null,
					el(
						'button',
						{
							type: 'button',
							className: 'uf-gb-global-bar__create',
							onMouseDown: function ( ev ) {
								ev.preventDefault();
								handleCreate( false );
							},
						},
						el( 'span', null, '+ Create ' ),
						el( 'code', null, '.' + cleanQuery ),
						el( 'span', { className: 'uf-gb-global-bar__hint' }, 'Blank style' )
					),
					hasLocalStyles && el(
						'button',
						{
							type: 'button',
							className: 'uf-gb-global-bar__create is-promote',
							onMouseDown: function ( ev ) {
								ev.preventDefault();
								handleCreate( true );
							},
						},
						el( 'span', null, '+ Create ' ),
						el( 'code', null, '.' + cleanQuery ),
						el( 'span', { className: 'uf-gb-global-bar__hint' }, 'Move local styles' )
					)
				),
				suggestions.map( function ( item ) {
					return el(
						'button',
						{
							type: 'button',
							key: item.name,
							className: 'uf-gb-global-bar__opt',
							onMouseDown: function ( ev ) {
								ev.preventDefault();
								attachGlobalClassToBlock( item.name, attrs, setAttributes );
								setQuery( '' );
								setOpen( false );
							},
						},
						el( 'code', null, item.selector || ( '.' + item.name ) ),
						el( 'span', { className: 'uf-gb-global-bar__cat' }, item.category || 'General' )
					);
				} )
			)
		);
	}

	function LocalBlockStylesTabWrapper( props ) {
		var _tick = useState( 0 );
		var setTick = _tick[ 1 ];

		useEffect( function () {
			return subscribe( function () {
				setTick( function ( t ) { return t + 1; } );
			} );
		}, [] );

		var attrs = props.attributes || {};
		var bs = getGbBlockStyles();
		var mode = storeState.localInspectorMode === 'css' ? 'css' : 'visual';
		var localSelector = ( bs && typeof bs.getSelector === 'function' && bs.getSelector( props.blockName, attrs.uniqueId ) )
			|| ( '.gb-block-' + ( attrs.uniqueId || 'local' ) );

		function handleModeChange( nextMode ) {
			storeState.localInspectorMode = nextMode === 'css' ? 'css' : 'visual';
			notify();
		}

		return el(
			Fragment,
			null,
			el( BlockGlobalStylesBar, {
				attributes: attrs,
				setAttributes: props.setAttributes,
				clientId: props.clientId,
				blockName: props.blockName,
				inspectorMode: mode,
				onChangeMode: handleModeChange,
			} ),
			mode === 'css'
				? el( UtilfogeCssEditor, {
					selectorLabel: localSelector,
					allStyles: attrs.styles || {},
					externalSyncKey: props.clientId,
					onApplyStyles: function ( nextStyles ) {
						props.setAttributes( { styles: nextStyles } );
					},
				} )
				: props.stylesTabContent
		);
	}

	function injectIntoBlockStylesTab( node, ctx, stateObj ) {
		if ( ! node || typeof node !== 'object' ) {
			return node;
		}
		var cloneElement = wp.element.cloneElement;
		var Children = wp.element.Children;
		if ( node.props && typeof node.props.stylesTab !== 'undefined' && typeof cloneElement === 'function' ) {
			stateObj.injected = true;
			return cloneElement( node, {
				stylesTab: el( LocalBlockStylesTabWrapper, {
					attributes: ctx.attributes,
					setAttributes: ctx.setAttributes,
					clientId: ctx.clientId,
					blockName: ctx.name,
					stylesTabContent: node.props.stylesTab,
				} ),
			} );
		}
		if ( node.props && typeof node.props.children !== 'undefined' && Children && typeof Children.map === 'function' && typeof cloneElement === 'function' ) {
			var nextChildren = Children.map( node.props.children, function ( child ) {
				return injectIntoBlockStylesTab( child, ctx, stateObj );
			} );
			if ( stateObj.injected ) {
				return cloneElement( node, { children: nextChildren } );
			}
		}
		return node;
	}

	function BlockInspectorWrapper( props ) {
		var _tick = useState( 0 );
		var setTick = _tick[ 1 ];

		useEffect( function () {
			return subscribe( function () {
				setTick( function ( t ) { return t + 1; } );
			} );
		}, [] );

		var attrs = props.attributes || {};
		var bs = getGbBlockStyles();
		var mode = storeState.localInspectorMode === 'css' ? 'css' : 'visual';
		var localSelector = ( bs && typeof bs.getSelector === 'function' && bs.getSelector( props.blockName, attrs.uniqueId ) )
			|| ( '.gb-block-' + ( attrs.uniqueId || 'local' ) );

		function handleModeChange( nextMode ) {
			var prevMode = storeState.localInspectorMode;
			storeState.localInspectorMode = nextMode === 'css' ? 'css' : 'visual';
			notify();
			if ( prevMode === 'css' && storeState.localInspectorMode === 'visual' && bs && typeof bs.openBlockStylesTab === 'function' ) {
				bs.openBlockStylesTab( 'styles' );
			}
		}

		return el(
			Fragment,
			null,
			el( BlockGlobalStylesBar, {
				attributes: attrs,
				setAttributes: props.setAttributes,
				clientId: props.clientId,
				blockName: props.blockName,
				inspectorMode: mode,
				onChangeMode: handleModeChange,
			} ),
			mode === 'css'
				? el( UtilfogeCssEditor, {
					selectorLabel: localSelector,
					allStyles: attrs.styles || {},
					externalSyncKey: props.clientId,
					onApplyStyles: function ( nextStyles ) {
						props.setAttributes( { styles: nextStyles } );
					},
				} )
				: props.defaultControls
		);
	}

	addFilter(
		'generateblocks.editor.inspectorControls',
		'utilfoge-lexicon/global-styles-inspector-bar',
		function ( replacement, ctx ) {
			if ( typeof replacement !== 'undefined' ) {
				return replacement;
			}
			if ( ! ctx || ctx.area !== 'default' || ! ctx.attributes || ! Array.isArray( ctx.attributes.globalClasses ) ) {
				return replacement;
			}
			var stateObj = { injected: false };
			var patched = injectIntoBlockStylesTab( ctx.defaultControls, ctx, stateObj );
			if ( stateObj.injected ) {
				return patched;
			}
			return el( BlockInspectorWrapper, {
				attributes: ctx.attributes,
				setAttributes: ctx.setAttributes,
				clientId: ctx.clientId,
				blockName: ctx.name,
				defaultControls: ctx.defaultControls,
			} );
		}
	);

	// =========================================================================
	// 4. ADVANCED PANEL: UNIFIED ADDITIONAL CSS CLASS(ES) PILLS & CUSTOM ATTRS
	// =========================================================================
	if ( enableAttrs ) {
		addFilter(
			'blocks.registerBlockType',
			'utilfoge-lexicon/custom-attrs',
			function ( settings, name ) {
				if ( ! isTargetBlock( name ) ) {
					return settings;
				}
				settings.attributes = Object.assign( {}, settings.attributes, {
					utilfogeCustomAttrs: {
						type: 'array',
						default: [],
					},
				} );
				return settings;
			}
		);
	}

	function syncAdvancedPanelDom( fieldEl ) {
		if ( ! fieldEl ) {
			return;
		}
		var panel = fieldEl.closest( '.components-panel__body' ) || fieldEl.closest( '.block-editor-block-inspector__advanced' );
		if ( ! panel ) {
			return;
		}

		var candidates = [];
		panel.querySelectorAll( 'label' ).forEach( function ( lbl ) {
			if ( fieldEl.contains( lbl ) ) return;
			var txt = ( lbl.textContent || '' ).trim().toLowerCase();
			if ( txt.indexOf( 'additional css class' ) !== -1 ) {
				candidates.push( lbl );
			}
		} );
		panel.querySelectorAll( 'p, span' ).forEach( function ( hint ) {
			if ( fieldEl.contains( hint ) ) return;
			var txt = ( hint.textContent || '' ).trim().toLowerCase();
			if ( txt.indexOf( 'separate multiple classes with spaces' ) !== -1 ) {
				candidates.push( hint );
			}
		} );

		candidates.forEach( function ( node ) {
			var wrapper =
				node.closest( '.components-base-control' ) ||
				node.closest( '.block-editor-block-inspector__advanced > div' ) ||
				node.parentElement;
			if ( ! wrapper || wrapper === panel || wrapper.contains( fieldEl ) ) {
				return;
			}
			while (
				wrapper.parentElement &&
				wrapper.parentElement !== panel &&
				! wrapper.parentElement.contains( fieldEl ) &&
				wrapper.parentElement.querySelectorAll( 'input, textarea, select' ).length === 1
			) {
				wrapper = wrapper.parentElement;
			}
			wrapper.classList.add( 'utilfoge-lexicon-hide-native' );
		} );

		var htmlIdLabel = null;
		panel.querySelectorAll( 'label' ).forEach( function ( lbl ) {
			var txt = ( lbl.textContent || '' ).trim().toLowerCase();
			if ( txt === 'html id' || txt === 'html anchor' || txt === 'aria label' ) {
				if ( ! htmlIdLabel ) htmlIdLabel = lbl;
			}
		} );

		var container = panel;
		if ( htmlIdLabel ) {
			var p = fieldEl.parentElement;
			while ( p && p !== panel ) {
				if ( p.contains( htmlIdLabel ) ) {
					container = p;
					break;
				}
				p = p.parentElement;
			}
		}

		container.classList.add( 'utilfoge-adv-reordered' );
		var titleHeading = container.querySelector( ':scope > .components-panel__body-title' );
		if ( titleHeading ) {
			titleHeading.classList.add( 'utilfoge-order-heading' );
		}

		var pillDirectChild = fieldEl;
		while ( pillDirectChild.parentElement && pillDirectChild.parentElement !== container ) {
			pillDirectChild = pillDirectChild.parentElement;
		}
		if ( pillDirectChild && pillDirectChild.parentElement === container ) {
			pillDirectChild.classList.add( 'utilfoge-order-top' );
		}

		var customAttrsEl = panel.querySelector( '.utilfoge-custom-attrs' );
		if ( customAttrsEl ) {
			var attrsDirectChild = customAttrsEl;
			while ( attrsDirectChild.parentElement && attrsDirectChild.parentElement !== container ) {
				attrsDirectChild = attrsDirectChild.parentElement;
			}
			if ( attrsDirectChild && attrsDirectChild.parentElement === container && attrsDirectChild !== pillDirectChild ) {
				attrsDirectChild.classList.add( 'utilfoge-order-bottom' );
			}
		}
	}

	var withLexiconAdvanced = createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			if ( ! isTargetBlock( props.name ) ) {
				return el( BlockEdit, props );
			}

			var _query = useState( '' );
			var query = _query[ 0 ];
			var setQuery = _query[ 1 ];

			var _open = useState( false );
			var isOpen = _open[ 0 ];
			var setOpen = _open[ 1 ];

			var _tick = useState( 0 );
			var setTick = _tick[ 1 ];

			var fieldRef = useRef( null );

			useEffect( function () {
				return subscribe( function () {
					setTick( function ( t ) { return t + 1; } );
				} );
			}, [] );

			var attrs = props.attributes || {};
			var supportsGlobalArr = Array.isArray( attrs.globalClasses );
			var globalCls = supportsGlobalArr ? attrs.globalClasses : [];
			var customCls = parseClasses( attrs.className ).filter( function ( c ) {
				return globalCls.indexOf( c ) === -1;
			} );
			var allPills = globalCls.map( function ( c ) {
				return { name: c, isGlobal: true };
			} ).concat(
				customCls.map( function ( c ) {
					return { name: c, isGlobal: !!findEntryByName( c ) };
				} )
			);

			var customAttrs = Array.isArray( attrs.utilfogeCustomAttrs ) ? attrs.utilfogeCustomAttrs : [];

			useEffect( function () {
				if ( ! enableAutocomplete ) {
					return;
				}
				var raf = window.requestAnimationFrame( function () {
					syncAdvancedPanelDom( fieldRef.current );
				} );
				var target = document.querySelector( '.interface-interface-skeleton__sidebar' ) || document.body;
				var observer = new MutationObserver( function () {
					if ( fieldRef.current ) {
						syncAdvancedPanelDom( fieldRef.current );
					}
				} );
				if ( target ) {
					observer.observe( target, { childList: true, subtree: true } );
				}
				return function () {
					window.cancelAnimationFrame( raf );
					observer.disconnect();
				};
			}, [ props.clientId, props.isSelected ] );

			function addClassToken( rawName ) {
				var clean = sanitizeClassToken( rawName );
				if ( ! clean ) return;
				var entry = findEntryByName( clean );
				if ( entry && supportsGlobalArr ) {
					attachGlobalClassToBlock( clean, attrs, props.setAttributes );
				} else {
					if ( globalCls.indexOf( clean ) === -1 && customCls.indexOf( clean ) === -1 ) {
						props.setAttributes( { className: customCls.concat( [ clean ] ).join( ' ' ) } );
					}
				}
				setQuery( '' );
			}

			function removeClassToken( clsName ) {
				detachClassFromBlock( clsName, attrs, props.setAttributes );
			}

			function handleKeyDown( e ) {
				if ( ( e.key === 'Enter' || e.key === ',' || e.key === ' ' ) && query.trim() ) {
					e.preventDefault();
					addClassToken( query.replace( /,$/, '' ) );
				} else if ( e.key === 'Backspace' && ! query && allPills.length > 0 ) {
					removeClassToken( allPills[ allPills.length - 1 ].name );
				}
			}

			function updateAttrRow( idx, field, val ) {
				var next = customAttrs.map( function ( row, i ) {
					if ( i !== idx ) return row;
					var copy = Object.assign( {}, row );
					copy[ field ] = val;
					return copy;
				} );
				props.setAttributes( { utilfogeCustomAttrs: next } );
			}

			function addAttrRow() {
				props.setAttributes( {
					utilfogeCustomAttrs: customAttrs.concat( [ { name: 'data-', value: '' } ] ),
				} );
			}

			function removeAttrRow( idx ) {
				props.setAttributes( {
					utilfogeCustomAttrs: customAttrs.filter( function ( _, i ) { return i !== idx; } ),
				} );
			}

			var appliedNames = allPills.map( function ( p ) { return p.name; } );
			var suggestions = storeState.classes.filter( function ( item ) {
				if ( ! isClassSelectorEntry( item ) ) return false;
				if ( appliedNames.indexOf( item.name ) !== -1 ) return false;
				if ( ! query ) return true;
				var q = query.toLowerCase();
				return (
					( item.name && item.name.toLowerCase().indexOf( q ) !== -1 ) ||
					( item.selector && item.selector.toLowerCase().indexOf( q ) !== -1 ) ||
					( item.label && item.label.toLowerCase().indexOf( q ) !== -1 )
				);
			} ).slice( 0, 15 );

			return el(
				Fragment,
				null,
				el( BlockEdit, props ),
				InspectorAdvancedControls && enableAutocomplete && el(
					InspectorAdvancedControls,
					null,
					el(
						'div',
						{ className: 'utilfoge-lexicon-field utilfoge-order-top', ref: fieldRef },
						el( 'label', { className: 'utilfoge-lexicon-label' }, 'Additional CSS Class(es)' ),
						el(
							'div',
							{
								className: 'utilfoge-lexicon-pillbox',
								onClick: function () { setOpen( true ); },
							},
							allPills.map( function ( pill ) {
								return el(
									'span',
									{
										key: pill.name,
										className: 'utilfoge-lexicon-pill' + ( pill.isGlobal ? ' is-global' : '' ),
										title: pill.isGlobal ? 'Click to edit .' + pill.name + ' in Lexicon' : pill.name,
									},
									el(
										'span',
										{
											style: pill.isGlobal ? { cursor: 'pointer' } : undefined,
											onClick: pill.isGlobal
												? function ( ev ) {
													ev.stopPropagation();
													openGlobalStyleInLexicon( '.' + pill.name );
												}
												: undefined,
										},
										pill.name
									),
									el(
										'button',
										{
											type: 'button',
											'aria-label': 'Remove ' + pill.name,
											onClick: function ( ev ) {
												ev.stopPropagation();
												removeClassToken( pill.name );
											},
										},
										'×'
									)
								);
							} ),
							el( 'input', {
								type: 'text',
								className: 'utilfoge-lexicon-input',
								value: query,
								placeholder: allPills.length ? 'Add class...' : 'Search or type class...',
								onFocus: function () { setOpen( true ); },
								onBlur: function () { setTimeout( function () { setOpen( false ); }, 160 ); },
								onChange: function ( e ) { setQuery( e.target.value ); setOpen( true ); },
								onKeyDown: handleKeyDown,
							} )
						),
						isOpen && suggestions.length > 0 && el(
							'div',
							{ className: 'utilfoge-lexicon-dropdown' },
							suggestions.map( function ( item ) {
								return el(
									'button',
									{
										type: 'button',
										key: item.name,
										className: 'utilfoge-lexicon-option',
										onMouseDown: function ( ev ) {
											ev.preventDefault();
											addClassToken( item.name );
										},
									},
									el( 'code', null, item.selector || ( '.' + item.name ) ),
									el( 'span', { className: 'utilfoge-lexicon-badge' }, item.category || 'Global' )
								);
							} )
						)
					)
				),
				InspectorAdvancedControls && enableAttrs && el(
					InspectorAdvancedControls,
					null,
					el(
						'div',
						{ className: 'utilfoge-custom-attrs utilfoge-order-bottom' },
						el( 'label', { className: 'utilfoge-lexicon-label' }, 'Custom Attributes' ),
						customAttrs.map( function ( row, idx ) {
							return el(
								'div',
								{ key: idx, className: 'utilfoge-custom-attrs__row' },
								el( TextControl, {
									placeholder: 'data-track',
									value: row.name || '',
									onChange: function ( v ) { updateAttrRow( idx, 'name', v ); },
								} ),
								el( TextControl, {
									placeholder: 'value',
									value: row.value || '',
									onChange: function ( v ) { updateAttrRow( idx, 'value', v ); },
								} ),
								el(
									Button,
									{
										isDestructive: true,
										isSmall: true,
										onClick: function () { removeAttrRow( idx ); },
									},
									'×'
								)
							);
						} ),
						el(
							Button,
							{ variant: 'secondary', isSmall: true, onClick: addAttrRow },
							'+ Add Attribute'
						),
						el(
							'p',
							{ style: { fontSize: '11px', color: '#646970', marginTop: '6px', marginBottom: 0 } },
							'Allowed: data-*, aria-*, role, rel, target, id, tabindex, loading, title.'
						)
					)
				)
			);
		};
	}, 'withLexiconAdvanced' );

	addFilter( 'editor.BlockEdit', 'utilfoge-lexicon/inspector-controls', withLexiconAdvanced );

	// =========================================================================
	// 5. LEXICON PLUGINSIDEBAR: [Global Styles] | [Design Tokens]
	//    Global Styles Editor mounts genuine GenerateBlocks v2 <StylesBuilder>!
	// =========================================================================
	function deepMergeStyles( target, patch ) {
		var out = Object.assign( {}, target || {} );
		if ( ! patch || typeof patch !== 'object' ) {
			return out;
		}
		Object.keys( patch ).forEach( function ( key ) {
			var nextVal = patch[ key ];
			if ( nextVal && typeof nextVal === 'object' && ! Array.isArray( nextVal ) ) {
				var curVal = ( out[ key ] && typeof out[ key ] === 'object' && ! Array.isArray( out[ key ] ) )
					? out[ key ]
					: {};
				out[ key ] = deepMergeStyles( curVal, nextVal );
			} else {
				out[ key ] = nextVal;
			}
		} );
		return out;
	}

	var DEFAULT_SELECTOR_SHORTCUTS = {
		default: {
			items: [
				{ label: 'Hover', value: '&:hover' },
				{ label: 'Hover & Focus', value: '&:is(:hover, :focus)' },
				{ label: 'Links', value: 'a' },
				{ label: 'Hovered links', value: 'a:hover' },
			],
		},
		interactions: {
			label: 'Interactions',
			items: [
				{ label: 'Hover', value: '&:hover' },
				{ label: 'Focus', value: '&:focus' },
				{ label: 'Hover & Focus', value: '&:is(:hover, :focus)' },
			],
		},
		links: {
			label: 'Links',
			items: [
				{ label: 'Links', value: 'a' },
				{ label: 'Hovered links', value: 'a:hover' },
				{ label: 'Hovered & focused links', value: 'a:is(:hover, :focus)' },
				{ label: 'Visited links', value: 'a:visited' },
			],
		},
		pseudoElements: {
			label: 'Pseudo Elements',
			items: [
				{ label: 'Before', value: '&:before' },
				{ label: 'After', value: '&:after' },
			],
		},
	};

	function GlobalStyleBuilderView( props ) {
		var entry = props.entry;
		var onBackToList = props.onBackToList;
		var onDeleted = props.onDeleted;
		var flash = props.flash;

		var sb = getGbStylesBuilder();
		var bs = getGbBlockStyles();

		var _allStyles = useState( function () { return hydrateEntryData( entry ); } );
		var allStyles = _allStyles[ 0 ];
		var setAllStyles = _allStyles[ 1 ];

		var _atRule = useState( function () {
			return ( storeState.pendingBuilderOpts && storeState.pendingBuilderOpts.atRule ) || '';
		} );
		var atRule = _atRule[ 0 ];
		var setAtRule = _atRule[ 1 ];

		var _nestedRule = useState( function () {
			return ( storeState.pendingBuilderOpts && storeState.pendingBuilderOpts.nestedRule ) || '';
		} );
		var nestedRule = _nestedRule[ 0 ];
		var setNestedRule = _nestedRule[ 1 ];

		var _metaOpen = useState( false );
		var metaOpen = _metaOpen[ 0 ];
		var setMetaOpen = _metaOpen[ 1 ];

		var _label = useState( entry.label || entry.name || entry.selector );
		var label = _label[ 0 ];
		var setLabel = _label[ 1 ];

		var _category = useState( entry.category || 'General' );
		var category = _category[ 0 ];
		var setCategory = _category[ 1 ];

		var hasStylesBuilder = !!( sb && sb.StylesBuilder );
		var _builderMode = useState( hasStylesBuilder ? 'visual' : 'css' );
		var builderMode = _builderMode[ 0 ];
		var setBuilderMode = _builderMode[ 1 ];

		var _saveState = useState( 'idle' ); // 'idle' | 'saving'
		var saveState = _saveState[ 0 ];
		var setSaveState = _saveState[ 1 ];

		var saveTimerRef = useRef( null );
		var latestPayloadRef = useRef( null );

		// Re-initialize when switching directly from one Global Style to another.
		useEffect( function () {
			setAllStyles( hydrateEntryData( entry ) );
			setLabel( entry.label || entry.name || entry.selector );
			setCategory( entry.category || 'General' );
			setAtRule( ( storeState.pendingBuilderOpts && storeState.pendingBuilderOpts.atRule ) || '' );
			setNestedRule( ( storeState.pendingBuilderOpts && storeState.pendingBuilderOpts.nestedRule ) || '' );
			storeState.pendingBuilderOpts = null;
			setSaveState( 'idle' );
		}, [ entry.selector ] );

		function persistPayloadNow( payload ) {
			if ( ! payload ) return Promise.resolve();
			setSaveState( 'saving' );
			return apiPost( config.saveStyleUrl, payload ).then( function ( res ) {
				if ( res && res.success ) {
					storeState.classes = res.classes || storeState.classes;
					storeState.css = compileBrowserLiveCss();
					injectLiveCss( storeState.css );
					syncGbStyleEntities();
					latestPayloadRef.current = null;
					setSaveState( 'idle' );
					notify();
				}
			} );
		}

		// Flush any debounced save on unmount so no keystroke is ever lost.
		useEffect( function () {
			return function () {
				if ( saveTimerRef.current ) {
					clearTimeout( saveTimerRef.current );
					saveTimerRef.current = null;
				}
				if ( latestPayloadRef.current ) {
					apiPost( config.saveStyleUrl, latestPayloadRef.current ).then( function ( res ) {
						if ( res && res.success ) {
							storeState.classes = res.classes || storeState.classes;
							storeState.css = compileBrowserLiveCss();
							injectLiveCss( storeState.css );
							syncGbStyleEntities();
							notify();
						}
					} );
					latestPayloadRef.current = null;
				}
			};
		}, [] );

		function commitNextStyles( nextData, nextMeta ) {
			var cleanData = ( sb && typeof sb.cleanStylesObject === 'function' )
				? sb.cleanStylesObject( nextData || {} )
				: ( nextData || {} );

			setAllStyles( cleanData );
			setSaveState( 'saving' );

			var curLabel = ( nextMeta && typeof nextMeta.label === 'string' ) ? nextMeta.label : label;
			var curCat = ( nextMeta && typeof nextMeta.category === 'string' ) ? nextMeta.category : category;

			compileStylesObjectToCss( entry.selector, cleanData ).then( function ( compiledCss ) {
				// Update in-memory entry + editor-canvas CSS immediately!
				storeState.classes = storeState.classes.map( function ( c ) {
					if ( c.selector !== entry.selector ) return c;
					return Object.assign( {}, c, {
						label: curLabel,
						category: curCat,
						data: cleanData,
						css: compiledCss,
					} );
				} );
				storeState.css = compileBrowserLiveCss( entry.selector, compiledCss );
				injectLiveCss( storeState.css );
				syncGbStyleEntities();

				var payload = {
					action: 'upsert',
					selector: entry.selector,
					name: entry.name || sanitizeClassToken( entry.selector ),
					label: curLabel,
					category: curCat,
					data: cleanData,
					css: compiledCss,
					targets: entry.targets || [],
					description: entry.description || '',
				};
				latestPayloadRef.current = payload;

				if ( saveTimerRef.current ) {
					clearTimeout( saveTimerRef.current );
				}
				saveTimerRef.current = setTimeout( function () {
					saveTimerRef.current = null;
					persistPayloadNow( payload );
				}, 450 );
			} );
		}

		function handleStyleChange( propOrObj, val ) {
			var patch = ( propOrObj && typeof propOrObj === 'object' )
				? propOrObj
				: ( function () {
					var o = {};
					o[ propOrObj ] = ( val === null || typeof val === 'undefined' ) ? '' : val;
					return o;
				} )();

			var scopedPatch = ( bs && typeof bs.buildChangedStylesObject === 'function' )
				? bs.buildChangedStylesObject( patch, atRule, nestedRule )
				: ( atRule && nestedRule
					? ( function () { var a = {}; a[ nestedRule ] = {}; a[ nestedRule ][ atRule ] = patch; return a; } )()
					: ( atRule
						? ( function () { var b = {}; b[ atRule ] = patch; return b; } )()
						: ( nestedRule
							? ( function () { var c = {}; c[ nestedRule ] = patch; return c; } )()
							: patch ) ) );

			var merged = deepMergeStyles( allStyles, scopedPatch );
			commitNextStyles( merged );
		}

		function handleDeleteStyle( key, nested ) {
			if ( sb && typeof sb.deleteStylesObjectKey === 'function' ) {
				commitNextStyles( sb.deleteStylesObjectKey( allStyles, key, nested ) );
			}
		}

		function handleUpdateKey( oldKey, newKey, nested ) {
			if ( sb && typeof sb.updateStylesObjectKey === 'function' ) {
				commitNextStyles( sb.updateStylesObjectKey( allStyles, oldKey, newKey, nested ) );
			}
		}

		function handleAtRuleChange( nextAt ) {
			setAtRule( nextAt );
			if ( sb && typeof sb.getPreviewWidth === 'function' && bs && typeof bs.getPreviewDevice === 'function' && wp.data ) {
				var w = sb.getPreviewWidth( nextAt );
				var dev = bs.getPreviewDevice( w );
				var editorDispatch = wp.data.dispatch( 'core/editor' );
				if ( dev && editorDispatch && typeof editorDispatch.setDeviceType === 'function' ) {
					editorDispatch.setDeviceType( dev );
				}
			}
		}

		function handleDeleteEntry() {
			if ( ! window.confirm( 'Delete Global Style ' + entry.selector + '?' ) ) {
				return;
			}
			if ( saveTimerRef.current ) {
				clearTimeout( saveTimerRef.current );
				saveTimerRef.current = null;
			}
			latestPayloadRef.current = null;
			apiPost( config.saveStyleUrl, {
				action: 'delete',
				name: entry.name,
				selector: entry.selector,
			} ).then( function ( res ) {
				if ( res && res.success ) {
					storeState.classes = res.classes || [];
					storeState.css = compileBrowserLiveCss();
					injectLiveCss( storeState.css );
					syncGbStyleEntities();
					flash( 'Deleted ' + entry.selector );
					onDeleted();
				}
			} );
		}

		var hasSelectedBlock = !!( wp.data && wp.data.select( 'core/block-editor' ) && wp.data.select( 'core/block-editor' ).getSelectedBlockClientId() );

		var currentScopedStyles = useMemo( function () {
			if ( sb && typeof sb.getStylesObject === 'function' ) {
				return sb.getStylesObject( allStyles, atRule, nestedRule );
			}
			return allStyles || {};
		}, [ allStyles, atRule, nestedRule, sb ] );

		return el(
			'div',
			{ className: 'uf-lex-builder-wrap' },
			el(
				'div',
				{ className: 'uf-lex-builder-nav' },
				el(
					'button',
					{
						type: 'button',
						className: 'uf-lex-back-link',
						onClick: function () {
							if ( saveTimerRef.current && latestPayloadRef.current ) {
								clearTimeout( saveTimerRef.current );
								saveTimerRef.current = null;
								persistPayloadNow( latestPayloadRef.current );
							}
							onBackToList();
						},
					},
					el(
						'svg',
						{ width: 14, height: 14, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': 'true' },
						el( 'path', { d: 'M15 18l-6-6 6-6' } )
					),
					el( 'span', null, 'All styles' ),
					saveState === 'saving' && el( 'span', { className: 'uf-lex-saving-dot', title: 'Saving...', 'aria-label': 'Saving' } )
				),
				el(
					'div',
					{ className: 'uf-lex-builder-nav__right' },
					el( ModeSwitch, {
						value: hasStylesBuilder ? builderMode : 'css',
						onChange: function ( nextMode ) {
							if ( ! hasStylesBuilder && nextMode === 'visual' ) {
								flash( 'Visual builder requires GenerateBlocks v2.' );
								return;
							}
							setBuilderMode( nextMode );
						},
					} ),
					el(
						'button',
						{
							type: 'button',
							className: 'uf-lex-icon-btn' + ( metaOpen ? ' is-active' : '' ),
							title: 'Style actions',
							'aria-label': 'Style actions',
							onClick: function () { setMetaOpen( ! metaOpen ); },
						},
						el(
							'svg',
							{ width: 16, height: 16, viewBox: '0 0 24 24', fill: 'currentColor', 'aria-hidden': 'true' },
							el( 'circle', { cx: 5, cy: 12, r: 1.8 } ),
							el( 'circle', { cx: 12, cy: 12, r: 1.8 } ),
							el( 'circle', { cx: 19, cy: 12, r: 1.8 } )
						)
					)
				)
			),
			metaOpen && el(
				'div',
				{ className: 'uf-lex-meta-drawer' },
				el(
					'div',
					{ className: 'uf-lex-meta-grid' },
					el(
						'div',
						null,
						el( 'label', null, 'Label' ),
						el( 'input', {
							type: 'text',
							value: label,
							onChange: function ( e ) {
								setLabel( e.target.value );
								commitNextStyles( allStyles, { label: e.target.value, category: category } );
							},
						} )
					),
					el(
						'div',
						null,
						el( 'label', null, 'Category' ),
						el( 'input', {
							type: 'text',
							value: category,
							onChange: function ( e ) {
								setCategory( e.target.value );
								commitNextStyles( allStyles, { label: label, category: e.target.value } );
							},
						} )
					)
				),
				el(
					'div',
					{ className: 'uf-lex-meta-actions' },
					hasSelectedBlock && el(
						'button',
						{
							type: 'button',
							className: 'uf-lex-meta-btn',
							onClick: returnToBlockStylesInspector,
						},
						'Return to block inspector'
					),
					isClassSelectorEntry( entry ) && hasSelectedBlock && el(
						'button',
						{
							type: 'button',
							className: 'uf-lex-meta-btn',
							onClick: function () {
								var blk = wp.data.select( 'core/block-editor' ).getSelectedBlock();
								if ( blk ) {
									attachGlobalClassToBlock( entry.name, blk.attributes || {}, function ( patch ) {
										wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( blk.clientId, patch );
									} );
									flash( 'Attached ' + entry.selector + ' to block' );
								}
							},
						},
						'+ Attach to selected block'
					)
				),
				el(
					'div',
					{ className: 'uf-lex-meta-foot' },
					el(
						'button',
						{
							type: 'button',
							className: 'uf-tok-del-link',
							onClick: handleDeleteEntry,
						},
						'Delete style'
					)
				)
			),
			( builderMode === 'visual' && hasStylesBuilder ) ? el(
				sb.StylesBuilder,
				{
					currentSelector: entry.selector,
					styles: currentScopedStyles,
					allStyles: allStyles,
					nestedRule: nestedRule,
					atRule: atRule,
					onStyleChange: handleStyleChange,
					onNestedRuleChange: setNestedRule,
					onAtRuleChange: handleAtRuleChange,
					onDeleteStyle: handleDeleteStyle,
					onUpdateKey: handleUpdateKey,
					onAllStylesChange: commitNextStyles,
					selectorShortcuts: DEFAULT_SELECTOR_SHORTCUTS,
					visibleSelectors: [ { label: 'Links', value: 'a' } ],
					setLocalTab: bs && bs.openBlockStylesTab ? bs.openBlockStylesTab : function () {},
					cancelEditStyle: returnToBlockStylesInspector,
					scope: 'global',
					allowCustomAdvancedSelector: false,
					allowCustomAtRule: false,
					allowDevTools: false,
					appliedGlobalStyles: [],
				}
			) : el(
				UtilfogeCssEditor,
				{
					selectorLabel: entry.selector,
					allStyles: allStyles,
					externalSyncKey: entry.selector + ':' + builderMode,
					onApplyStyles: function ( nextStyles ) {
						commitNextStyles( nextStyles );
					},
				}
			)
		);
	}

	function GlobalStylesListView( props ) {
		var onSelectStyle = props.onSelectStyle;
		var flash = props.flash;

		var _search = useState( '' );
		var search = _search[ 0 ];
		var setSearch = _search[ 1 ];

		var _cat = useState( '' );
		var category = _cat[ 0 ];
		var setCategory = _cat[ 1 ];

		var _creating = useState( false );
		var isCreating = _creating[ 0 ];
		var setCreating = _creating[ 1 ];

		var _newName = useState( '' );
		var newName = _newName[ 0 ];
		var setNewName = _newName[ 1 ];

		var _newCat = useState( 'General' );
		var newCat = _newCat[ 0 ];
		var setNewCat = _newCat[ 1 ];

		var _copyLocal = useState( false );
		var copyLocal = _copyLocal[ 0 ];
		var setCopyLocal = _copyLocal[ 1 ];

		var selectedBlock = ( wp.data && wp.data.select( 'core/block-editor' ) )
			? wp.data.select( 'core/block-editor' ).getSelectedBlock()
			: null;
		var selectedHasLocal = !!( selectedBlock && selectedBlock.attributes && selectedBlock.attributes.styles && Object.keys( selectedBlock.attributes.styles ).length > 0 );
		var selectedIsGb = !!( selectedBlock && isTargetBlock( selectedBlock.name ) );

		var categories = useMemo( function () {
			var map = {};
			storeState.classes.forEach( function ( c ) {
				if ( c.category ) map[ c.category ] = true;
			} );
			return Object.keys( map ).sort();
		}, [ storeState.classes ] );

		var filtered = storeState.classes.filter( function ( c ) {
			if ( category && c.category !== category ) return false;
			if ( search.trim() ) {
				var q = search.trim().toLowerCase();
				return (
					( c.selector && c.selector.toLowerCase().indexOf( q ) !== -1 ) ||
					( c.label && c.label.toLowerCase().indexOf( q ) !== -1 )
				);
			}
			return true;
		} );

		function handleCreateSubmit() {
			var clean = sanitizeClassToken( newName );
			if ( ! clean ) {
				flash( 'Enter a valid class name.' );
				return;
			}
			var selector = '.' + clean;
			var existing = findEntryByName( clean );
			if ( existing ) {
				setCreating( false );
				setNewName( '' );
				onSelectStyle( existing.selector );
				return;
			}

			var initialData = ( copyLocal && selectedHasLocal )
				? JSON.parse( JSON.stringify( selectedBlock.attributes.styles ) )
				: {};

			compileStylesObjectToCss( selector, initialData ).then( function ( compiledCss ) {
				apiPost( config.saveStyleUrl, {
					action: 'upsert',
					selector: selector,
					name: clean,
					label: clean,
					category: newCat || 'General',
					data: initialData,
					css: compiledCss || '',
				} ).then( function ( res ) {
					if ( res && res.success ) {
						storeState.classes = res.classes || storeState.classes;
						storeState.css = compileBrowserLiveCss();
						injectLiveCss( storeState.css );
						syncGbStyleEntities();

						if ( selectedIsGb && selectedBlock ) {
							attachGlobalClassToBlock( clean, selectedBlock.attributes || {}, function ( patch ) {
								if ( copyLocal && selectedHasLocal ) {
									patch.styles = {};
									patch.css = '';
								}
								wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( selectedBlock.clientId, patch );
							} );
						}

						setCreating( false );
						setNewName( '' );
						setCopyLocal( false );
						notify();
						onSelectStyle( selector );
					}
				} );
			} );
		}

		return el(
			'div',
			{ className: 'uf-lex-pane' },
			el(
				'div',
				{ className: 'uf-lex-search-row' },
				el( 'input', {
					type: 'text',
					placeholder: 'Search styles...',
					value: search,
					onChange: function ( e ) { setSearch( e.target.value ); },
				} ),
				el(
					'select',
					{
						value: category,
						onChange: function ( e ) { setCategory( e.target.value ); },
					},
					el( 'option', { value: '' }, 'All' ),
					categories.map( function ( cat ) {
						return el( 'option', { key: cat, value: cat }, cat );
					} )
				)
			),
			el(
				'div',
				{ className: 'uf-lex-cta-row' },
				el(
					'button',
					{
						type: 'button',
						className: 'uf-lex-pill-primary',
						onClick: function () { setCreating( ! isCreating ); },
					},
					'New Global Style'
				),
				el(
					'span',
					{ className: 'uf-lex-count-label' },
					filtered.length + ( filtered.length === 1 ? ' style' : ' styles' )
				)
			),
			isCreating && el(
				'div',
				{ className: 'uf-tok-item is-open', style: { marginBottom: '12px' } },
				el(
					'div',
					{ className: 'uf-tok-drawer', style: { borderTop: 0 } },
					el(
						'div',
						null,
						el( 'label', null, 'Class Name' ),
						el( 'input', {
							type: 'text',
							placeholder: '.hero-card',
							value: newName,
							autoFocus: true,
							onChange: function ( e ) { setNewName( e.target.value ); },
							onKeyDown: function ( e ) {
								if ( e.key === 'Enter' ) {
									e.preventDefault();
									handleCreateSubmit();
								}
							},
						} )
					),
					el(
						'div',
						null,
						el( 'label', null, 'Category' ),
						el( 'input', {
							type: 'text',
							placeholder: 'General',
							value: newCat,
							onChange: function ( e ) { setNewCat( e.target.value ); },
						} )
					),
					selectedIsGb && selectedHasLocal && el(
						'label',
						{ className: 'uf-lex-check-row' },
						el( 'input', {
							type: 'checkbox',
							checked: copyLocal,
							onChange: function ( e ) { setCopyLocal( e.target.checked ); },
						} ),
						el( 'span', null, 'Move selected block local styles into class' )
					),
					el(
						'div',
						{ className: 'uf-tok-drawer__foot' },
						el(
							'button',
							{
								type: 'button',
								className: 'components-button is-primary is-small',
								onClick: handleCreateSubmit,
							},
							'Create & Edit'
						),
						el(
							'button',
							{
								type: 'button',
								className: 'uf-tok-copy-btn',
								onClick: function () { setCreating( false ); },
							},
							'Cancel'
						)
					)
				)
			),
			el(
				'div',
				{ className: 'uf-lex-style-list' },
				filtered.length === 0
					? el( 'p', { className: 'uf-lex-empty' }, 'No matching Global Styles.' )
					: filtered.map( function ( item ) {
						var isClass = isClassSelectorEntry( item );
						var isApplied = !!(
							isClass &&
							selectedBlock &&
							selectedBlock.attributes &&
							(
								( Array.isArray( selectedBlock.attributes.globalClasses ) && selectedBlock.attributes.globalClasses.indexOf( item.name ) !== -1 ) ||
								parseClasses( selectedBlock.attributes.className ).indexOf( item.name ) !== -1
							)
						);

						return el(
							'div',
							{ key: item.selector, className: 'uf-lex-style-row' + ( isApplied ? ' is-applied' : '' ) },
							el(
								'button',
								{
									type: 'button',
									className: 'uf-lex-style-row__main',
									title: 'Edit ' + item.selector + ' with GenerateBlocks StylesBuilder',
									onClick: function () { onSelectStyle( item.selector ); },
								},
								el( 'span', { className: 'uf-lex-dot-icon' }, isClass ? '.' : 'T' ),
								el( 'span', { className: 'uf-lex-style-row__name' }, item.selector )
							),
							el(
								'div',
								{ className: 'uf-lex-style-row__actions' },
								isClass && selectedIsGb && el(
									'button',
									{
										type: 'button',
										className: 'uf-lex-apply-chip' + ( isApplied ? ' is-on' : '' ),
										title: isApplied ? 'Detach from selected block' : 'Attach to selected block',
										onClick: function () {
											if ( isApplied ) {
												detachClassFromBlock( item.name, selectedBlock.attributes || {}, function ( patch ) {
													wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( selectedBlock.clientId, patch );
												} );
												flash( 'Detached ' + item.selector );
											} else {
												attachGlobalClassToBlock( item.name, selectedBlock.attributes || {}, function ( patch ) {
													wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( selectedBlock.clientId, patch );
												} );
												flash( 'Attached ' + item.selector );
											}
										},
									},
									isApplied ? 'On block' : '+ Apply'
								),
								el( 'span', { className: 'uf-lex-cat-tag' }, item.category || 'General' )
							)
						);
					} )
			)
		);
	}

	function parseNumericUnit( val ) {
		var m = String( val || '' ).trim().match( /^(-?\d+(?:\.\d+)?)(px|rem|em|%|vw|vh|ch)$/ );
		return m ? { num: m[ 1 ], unit: m[ 2 ] } : null;
	}

	function DesignTokensView( props ) {
		var flash = props.flash;

		var _filter = useState( 'all' ); // 'all' | 'colors' | 'values'
		var tokenFilter = _filter[ 0 ];
		var setTokenFilter = _filter[ 1 ];

		var _searchOpen = useState( false );
		var searchOpen = _searchOpen[ 0 ];
		var setSearchOpen = _searchOpen[ 1 ];

		var _search = useState( '' );
		var tokenSearch = _search[ 0 ];
		var setTokenSearch = _search[ 1 ];

		var _rawMode = useState( false );
		var rawMode = _rawMode[ 0 ];
		var setRawMode = _rawMode[ 1 ];

		var _expanded = useState( '' );
		var expandedUid = _expanded[ 0 ];
		var setExpandedUid = _expanded[ 1 ];

		var _collapsed = useState( {} );
		var collapsedGroups = _collapsed[ 0 ];
		var setCollapsedGroups = _collapsed[ 1 ];

		var _adding = useState( false );
		var addingToken = _adding[ 0 ];
		var setAddingToken = _adding[ 1 ];

		var _newGroup = useState( 'colors' );
		var newGroup = _newGroup[ 0 ];
		var setNewGroup = _newGroup[ 1 ];

		var _newName = useState( '' );
		var newName = _newName[ 0 ];
		var setNewName = _newName[ 1 ];

		var _newVal = useState( '' );
		var newVal = _newVal[ 0 ];
		var setNewVal = _newVal[ 1 ];

		var _saveState = useState( 'idle' ); // 'idle' | 'saving'
		var saveState = _saveState[ 0 ];
		var setSaveState = _saveState[ 1 ];

		var saveTimerRef = useRef( null );

		var groups = [
			{ id: 'colors', label: 'Colors', isColor: true },
			{ id: 'typography', label: 'Typography', isColor: false },
			{ id: 'spacing', label: 'Spacing & Radius', isColor: false },
		];

		var visibleGroups = groups.filter( function ( g ) {
			if ( tokenFilter === 'colors' ) return g.isColor;
			if ( tokenFilter === 'values' ) return ! g.isColor;
			return true;
		} );

		var allCollapsed = visibleGroups.length > 0 && visibleGroups.every( function ( g ) {
			return !!collapsedGroups[ g.id ];
		} );

		var scheduleTokenSave = useCallback( function () {
			storeState.css = compileBrowserLiveCss();
			injectLiveCss( storeState.css );
			setSaveState( 'saving' );
			notify();

			if ( saveTimerRef.current ) {
				clearTimeout( saveTimerRef.current );
			}
			saveTimerRef.current = setTimeout( function () {
				saveTimerRef.current = null;
				apiPost( config.saveTokensUrl, {
					colors: storeState.tokens.colors,
					typography: storeState.tokens.typography,
					spacing: storeState.tokens.spacing,
				} ).then( function ( res ) {
					if ( res && res.success ) {
						setSaveState( 'idle' );
						notify();
					}
				} );
			}, 450 );
		}, [] );

		function updateTokenValue( groupId, key, val ) {
			storeState.tokens[ groupId ] = Object.assign( {}, storeState.tokens[ groupId ] );
			storeState.tokens[ groupId ][ key ] = val;
			scheduleTokenSave();
		}

		function renameTokenKey( groupId, origKey, rawNext ) {
			var trimmed = String( rawNext || '' ).trim();
			if ( ! trimmed ) return;
			var nextKey = trimmed.indexOf( '--' ) === 0 ? trimmed : '--' + trimmed.replace( /[^a-zA-Z0-9_-]/g, '-' ).toLowerCase();
			if ( nextKey === origKey ) return;
			var nextMap = {};
			Object.keys( storeState.tokens[ groupId ] || {} ).forEach( function ( k ) {
				nextMap[ k === origKey ? nextKey : k ] = storeState.tokens[ groupId ][ k ];
			} );
			storeState.tokens[ groupId ] = nextMap;
			setExpandedUid( groupId + ':' + nextKey );
			scheduleTokenSave();
		}

		function deleteToken( groupId, key ) {
			var nextMap = Object.assign( {}, storeState.tokens[ groupId ] );
			delete nextMap[ key ];
			storeState.tokens[ groupId ] = nextMap;
			setExpandedUid( '' );
			scheduleTokenSave();
		}

		function handleAddConfirm() {
			var rawN = newName.trim();
			var rawV = newVal.trim();
			if ( ! rawN || ! rawV ) {
				flash( 'Enter both token name and value.' );
				return;
			}
			var key = rawN.indexOf( '--' ) === 0 ? rawN : '--' + rawN.replace( /[^a-zA-Z0-9_-]/g, '-' ).toLowerCase();
			storeState.tokens[ newGroup ] = Object.assign( {}, storeState.tokens[ newGroup ] );
			storeState.tokens[ newGroup ][ key ] = rawV;
			setAddingToken( false );
			setNewName( '' );
			setNewVal( '' );
			setExpandedUid( newGroup + ':' + key );
			var nextCol = Object.assign( {}, collapsedGroups );
			nextCol[ newGroup ] = false;
			setCollapsedGroups( nextCol );
			scheduleTokenSave();
		}

		var rootPreview = useMemo( function () {
			var lines = [];
			groups.forEach( function ( g ) {
				var map = storeState.tokens[ g.id ] || {};
				Object.keys( map ).forEach( function ( k ) {
					var clean = k.indexOf( '--' ) === 0 ? k : '--' + k;
					lines.push( '  ' + clean + ': ' + map[ k ] + ';' );
				} );
			} );
			return ':root {\n' + lines.join( '\n' ) + '\n}';
		}, [ storeState.css ] );

		var q = tokenSearch.trim().toLowerCase();

		return el(
			'div',
			{ className: 'uf-lex-pane' },
			el(
				'div',
				{ className: 'uf-tok-toolbar' },
				el(
					'div',
					{ className: 'uf-tok-toolbar__icons' },
					el(
						'button',
						{
							type: 'button',
							className: 'uf-tok-icon-btn',
							title: allCollapsed ? 'Expand all' : 'Collapse all',
							onClick: function () {
								var next = Object.assign( {}, collapsedGroups );
								visibleGroups.forEach( function ( g ) {
									next[ g.id ] = ! allCollapsed;
								} );
								setCollapsedGroups( next );
							},
						},
						el(
							'svg',
							{ width: 14, height: 14, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 2 },
							el( 'polyline', { points: allCollapsed ? '6 9 12 15 18 9' : '18 15 12 9 6 15' } )
						)
					),
					el(
						'button',
						{
							type: 'button',
							className: 'uf-tok-icon-btn' + ( searchOpen ? ' is-active' : '' ),
							title: 'Search tokens',
							onClick: function () {
								var next = ! searchOpen;
								setSearchOpen( next );
								if ( ! next ) setTokenSearch( '' );
							},
						},
						el(
							'svg',
							{ width: 14, height: 14, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 2 },
							el( 'circle', { cx: 11, cy: 11, r: 8 } ),
							el( 'line', { x1: 21, y1: 21, x2: 16.65, y2: 16.65 } )
						)
					),
					el(
						'button',
						{
							type: 'button',
							className: 'uf-tok-root-btn' + ( rawMode ? ' is-active' : '' ),
							title: 'View compiled :root CSS',
							onClick: function () { setRawMode( ! rawMode ); },
						},
						':root'
					)
				),
				el(
					'div',
					{ className: 'uf-tok-filter-pills' },
					[ 'all', 'colors', 'values' ].map( function ( mode ) {
						var lbl = mode.charAt( 0 ).toUpperCase() + mode.slice( 1 );
						return el(
							'button',
							{
								type: 'button',
								key: mode,
								className: tokenFilter === mode ? 'is-active' : '',
								onClick: function () {
									setTokenFilter( mode );
									setRawMode( false );
								},
							},
							lbl
						);
					} )
				)
			),
			searchOpen && el(
				'div',
				{ className: 'uf-tok-search-box' },
				el( 'input', {
					type: 'text',
					placeholder: 'Filter tokens...',
					value: tokenSearch,
					autoFocus: true,
					onChange: function ( e ) { setTokenSearch( e.target.value ); },
				} )
			),
			el(
				'div',
				{ className: 'uf-lex-cta-row' },
				el(
					'button',
					{
						type: 'button',
						className: 'uf-tok-add-btn',
						onClick: function () {
							setRawMode( false );
							setAddingToken( ! addingToken );
						},
					},
					'+ Add token'
				),
				saveState === 'saving' && el(
					'span',
					{ className: 'uf-tok-saving-text' },
					'Saving...'
				)
			),
			addingToken && el(
				'div',
				{ className: 'uf-tok-item is-open', style: { marginBottom: '12px' } },
				el(
					'div',
					{ className: 'uf-tok-drawer', style: { borderTop: 0 } },
					el(
						'div',
						null,
						el( 'label', null, 'Group' ),
						el(
							'select',
							{
								value: newGroup,
								onChange: function ( e ) { setNewGroup( e.target.value ); },
							},
							el( 'option', { value: 'colors' }, 'Colors' ),
							el( 'option', { value: 'typography' }, 'Typography' ),
							el( 'option', { value: 'spacing' }, 'Spacing & Radius' )
						)
					),
					el(
						'div',
						null,
						el( 'label', null, 'Token Name' ),
						el( 'input', {
							type: 'text',
							placeholder: '--brand-primary',
							value: newName,
							onChange: function ( e ) { setNewName( e.target.value ); },
						} )
					),
					el(
						'div',
						null,
						el( 'label', null, 'Value' ),
						el( 'input', {
							type: 'text',
							placeholder: '#3858e9 or 1.5rem',
							value: newVal,
							onChange: function ( e ) { setNewVal( e.target.value ); },
						} )
					),
					el(
						'div',
						{ className: 'uf-tok-drawer__foot' },
						el(
							'button',
							{
								type: 'button',
								className: 'components-button is-primary is-small',
								onClick: handleAddConfirm,
							},
							'Add Token'
						),
						el(
							'button',
							{
								type: 'button',
								className: 'uf-tok-copy-btn',
								onClick: function () { setAddingToken( false ); },
							},
							'Cancel'
						)
					)
				)
			),
			rawMode ? el(
				'div',
				{ className: 'uf-tok-raw-box' },
				el( 'textarea', { readOnly: true, value: rootPreview } )
			) : visibleGroups.map( function ( grp ) {
				var map = storeState.tokens[ grp.id ] || {};
				var keys = Object.keys( map ).filter( function ( k ) {
					if ( ! q ) return true;
					return k.toLowerCase().indexOf( q ) !== -1 || String( map[ k ] ).toLowerCase().indexOf( q ) !== -1;
				} );
				var isCollapsed = !!collapsedGroups[ grp.id ];

				return el(
					'div',
					{ key: grp.id, className: 'uf-tok-group' + ( isCollapsed ? ' is-collapsed' : '' ) },
					el(
						'button',
						{
							type: 'button',
							className: 'uf-tok-group__toggle',
							onClick: function () {
								var next = Object.assign( {}, collapsedGroups );
								next[ grp.id ] = ! isCollapsed;
								setCollapsedGroups( next );
							},
						},
						el(
							'span',
							{ className: 'uf-tok-group__title' },
							el(
								'svg',
								{ width: 12, height: 12, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 2.5 },
								el( 'polyline', { points: '6 9 12 15 18 9' } )
							),
							grp.label
						)
					),
					! isCollapsed && el(
						'div',
						{ className: 'uf-tok-list' },
						keys.length === 0
							? el( 'p', { className: 'uf-lex-empty' }, 'No tokens.' )
							: keys.map( function ( k ) {
								var val = map[ k ];
								var uid = grp.id + ':' + k;
								var isOpen = expandedUid === uid;
								var displayName = k.replace( /^--/, '' );
								var parsedUnit = ! grp.isColor ? parseNumericUnit( val ) : null;
								var hexVal = /^#[0-9a-fA-F]{6}$/.test( val ) ? val : '#2563eb';

								return el(
									'div',
									{ key: k, className: 'uf-tok-item' + ( isOpen ? ' is-open' : '' ) },
									el(
										'div',
										{
											className: 'uf-tok-row',
											onClick: function () {
												setExpandedUid( isOpen ? '' : uid );
											},
										},
										el( 'span', { className: 'uf-tok-name' }, displayName ),
										el(
											'span',
											{ className: 'uf-tok-right' },
											grp.isColor ? el(
												'span',
												{
													className: 'uf-tok-swatch-wrap',
													style: { background: val },
													title: val,
													onClick: function ( ev ) { ev.stopPropagation(); },
												},
												el( 'input', {
													type: 'color',
													value: hexVal,
													onChange: function ( e ) {
														updateTokenValue( grp.id, k, e.target.value );
													},
												} )
											) : parsedUnit ? el(
												'span',
												{
													className: 'uf-tok-unit-pill',
													onClick: function ( ev ) { ev.stopPropagation(); },
												},
												el( 'input', {
													type: 'text',
													value: parsedUnit.num,
													onChange: function ( e ) {
														var n = e.target.value.trim();
														if ( n ) updateTokenValue( grp.id, k, n + parsedUnit.unit );
													},
												} ),
												el( 'span', null, parsedUnit.unit )
											) : el(
												'span',
												{ className: 'uf-tok-preview-text', title: val },
												val
											)
										)
									),
									isOpen && el(
										'div',
										{ className: 'uf-tok-drawer' },
										el(
											'div',
											null,
											el( 'label', null, 'CSS Variable' ),
											el( 'input', {
												type: 'text',
												defaultValue: k,
												onBlur: function ( e ) { renameTokenKey( grp.id, k, e.target.value ); },
											} )
										),
										el(
											'div',
											null,
											el( 'label', null, 'Value' ),
											el( 'input', {
												type: 'text',
												value: val,
												onChange: function ( e ) { updateTokenValue( grp.id, k, e.target.value ); },
											} )
										),
										el(
											'div',
											{ className: 'uf-tok-drawer__foot' },
											el(
												'button',
												{
													type: 'button',
													className: 'uf-tok-copy-btn',
													onClick: function () {
														var cleanVar = k.indexOf( '--' ) === 0 ? k : '--' + k;
														var refText = 'var(' + cleanVar + ')';
														if ( navigator.clipboard ) navigator.clipboard.writeText( refText );
														flash( 'Copied ' + refText );
													},
												},
												'Copy var()'
											),
											el(
												'button',
												{
													type: 'button',
													className: 'uf-tok-del-link',
													onClick: function () { deleteToken( grp.id, k ); },
												},
												'Delete'
											)
										)
									)
								);
							} )
					)
				);
			} )
		);
	}

	var PluginSidebar = ( wp.editor && wp.editor.PluginSidebar ) || ( wp.editPost && wp.editPost.PluginSidebar );
	if ( wp.plugins && wp.plugins.registerPlugin && PluginSidebar ) {
		var brandIcon = el(
			'svg',
			{ width: 20, height: 20, viewBox: '0 0 3334 3334', xmlns: 'http://www.w3.org/2000/svg' },
			el(
				'g',
				{ fill: 'currentColor' },
				el( 'path', { d: 'M2021.839,1345.509c-48.783,48.783 -127.994,48.783 -176.777,-0c-48.783,-48.783 -48.783,-127.994 -0,-176.777l446.639,-446.639c48.783,-48.783 127.994,-48.783 176.777,-0c48.783,48.783 48.783,127.994 0,176.777l-446.639,446.639Z' } ),
				el( 'path', { d: 'M905.242,2462.105c-48.783,48.783 -127.994,48.783 -176.777,-0c-48.783,-48.783 -48.783,-127.994 0,-176.777l446.639,-446.639c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 -0,176.777l-446.639,446.639Z' } ),
				el( 'path', { d: 'M1463.54,3020.404c-48.783,48.783 -127.994,48.783 -176.777,-0c-48.783,-48.783 -48.783,-127.994 0,-176.777l669.958,-669.958c48.783,-48.783 127.994,-48.783 176.777,-0c48.783,48.783 48.783,127.994 -0,176.777l-669.958,669.958Z' } ),
				el( 'path', { d: 'M2580.137,1903.807c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777l446.639,-446.639c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 -0,176.777l-446.639,446.639Z' } ),
				el( 'path', { d: 'M1956.722,1727.031c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 -0,176.777c-79.548,79.548 -69.074,199.013 -1.589,268.248c90.784,82.468 202.507,70.558 271.451,1.614c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 0,176.777c-157.444,157.444 -413.294,194.652 -621.713,1.703l-1.703,-1.703c-159.161,-159.161 -185.265,-438.15 0,-623.415Z' } ),
				el( 'path', { d: 'M1743.648,174.041c48.783,-48.783 127.994,-48.783 176.777,0c48.783,48.783 48.783,127.994 -0,176.777l-669.958,669.958c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777l669.958,-669.958Z' } ),
				el( 'path', { d: 'M180.413,1467.414c-48.783,-48.783 -48.783,-127.994 0,-176.777c48.783,-48.783 127.994,-48.783 176.777,0l446.639,446.639c48.783,48.783 48.783,127.994 -0,176.777c-48.783,48.783 -127.994,48.783 -176.777,-0l-446.639,-446.639Z' } ),
				el( 'path', { d: 'M627.051,1290.637c48.783,-48.783 127.994,-48.783 176.777,-0c48.783,48.783 48.783,127.994 0,176.777l-446.639,446.639c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777l446.639,-446.639Z' } ),
				el( 'path', { d: 'M803.828,1020.775c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777c185.265,-185.265 464.254,-159.161 625.118,1.703l1.636,1.767c191.314,206.652 154.105,462.502 -3.338,619.946c-48.783,48.783 -127.994,48.783 -176.777,0c-48.783,-48.783 -48.783,-127.994 -0,-176.777c68.953,-68.953 80.857,-180.696 -1.674,-271.515c-69.165,-67.42 -188.636,-77.898 -268.188,1.653Z' } ),
				el( 'path', { d: 'M1454.253,1624.658c-48.783,-48.783 -48.783,-127.994 -0,-176.777c48.783,-48.783 127.994,-48.783 176.777,0l111.66,111.66c48.783,48.783 48.783,127.994 -0,176.777c-48.783,48.783 -127.994,48.783 -176.777,-0l-111.66,-111.66Z' } )
			)
		);

		function LexiconSidebarHeader( headerProps ) {
			var activeTab = headerProps.activeTab;
			var onSelectTab = headerProps.onSelectTab;
			var selectedClientId = headerProps.selectedClientId;
			return el(
				'div',
				{ className: 'uf-lex-sidebar-header__inner', 'data-selected-block': selectedClientId || '' },
				el(
					'div',
					{ className: 'uf-lex-header-tabs', role: 'tablist', 'aria-label': 'Lexicon panels' },
					el(
						'button',
						{
							type: 'button',
							role: 'tab',
							'aria-selected': activeTab === 'styles',
							className: 'uf-lex-header-tab' + ( activeTab === 'styles' ? ' is-active' : '' ),
							onClick: function () { onSelectTab( 'styles' ); },
						},
						'Global Styles'
					),
					el(
						'button',
						{
							type: 'button',
							role: 'tab',
							'aria-selected': activeTab === 'tokens',
							className: 'uf-lex-header-tab' + ( activeTab === 'tokens' ? ' is-active' : '' ),
							onClick: function () { onSelectTab( 'tokens' ); },
						},
						'Design Tokens'
					)
				),
				el(
					'button',
					{
						type: 'button',
						className: 'uf-lex-header-close',
						'aria-label': 'Close Lexicon',
						title: 'Close Lexicon',
						onClick: function () { openGeneralSidebarSafe( 'edit-post/block' ); },
					},
					el(
						'svg',
						{ width: 18, height: 18, viewBox: '0 0 24 24', fill: 'currentColor', 'aria-hidden': 'true' },
						el( 'path', { d: 'M12 13.06l3.712 3.713 1.061-1.06L13.061 12l3.712-3.712-1.06-1.06L12 10.938 8.288 7.227l-1.061 1.06L10.939 12l-3.712 3.712 1.06 1.061L12 13.061z' } )
					)
				)
			);
		}

		function LexiconSidebarApp() {
			var _notice = useState( '' );
			var notice = _notice[ 0 ];
			var setNotice = _notice[ 1 ];

			var _tick = useState( 0 );
			var setTick = _tick[ 1 ];

			// Re-render when block selection changes so "+ Apply" and block actions stay accurate.
			var selectedClientId = ( wp.data && wp.data.useSelect )
				? wp.data.useSelect( function ( select ) {
					var be = select( 'core/block-editor' );
					return be && be.getSelectedBlockClientId ? be.getSelectedBlockClientId() : null;
				}, [] )
				: null;

			useEffect( function () {
				return subscribe( function () {
					setTick( function ( t ) { return t + 1; } );
				} );
			}, [] );

			function flash( msg ) {
				setNotice( msg );
				setTimeout( function () { setNotice( '' ); }, 2200 );
			}

			var activeTab = storeState.activeTab || 'styles';
			var editingEntry = storeState.editingSelector
				? ( findEntryBySelector( storeState.editingSelector ) || {
					selector: storeState.editingSelector,
					name: sanitizeClassToken( storeState.editingSelector ),
					label: sanitizeClassToken( storeState.editingSelector ),
					category: 'General',
					source: 'lexicon',
					data: {},
					css: '',
				} )
				: null;

			return el(
				PluginSidebar,
				{
					name: SIDEBAR_PLUGIN_NAME,
					title: 'Lexicon',
					icon: brandIcon,
					className: 'utilfoge-lexicon-sidebar',
					headerClassName: 'uf-lex-sidebar-header',
					header: el( LexiconSidebarHeader, {
						activeTab: activeTab,
						selectedClientId: selectedClientId,
						onSelectTab: function ( nextTab ) {
							storeState.activeTab = nextTab;
							notify();
						},
					} ),
				},
				notice && el( 'div', { className: 'utilfoge-sidebar-toast' }, notice ),
				activeTab === 'tokens'
					? el( DesignTokensView, { flash: flash } )
					: ( editingEntry
						? el( GlobalStyleBuilderView, {
							key: editingEntry.selector,
							entry: editingEntry,
							flash: flash,
							onBackToList: function () {
								storeState.editingSelector = '';
								notify();
							},
							onDeleted: function () {
								storeState.editingSelector = '';
								notify();
							},
						} )
						: el( GlobalStylesListView, {
							flash: flash,
							onSelectStyle: function ( selector ) {
								storeState.editingSelector = selector;
								notify();
							},
						} ) )
			);
		}

		wp.plugins.registerPlugin( SIDEBAR_PLUGIN_NAME, {
			icon: brandIcon,
			render: LexiconSidebarApp,
		} );
	}
} )( window.wp );
