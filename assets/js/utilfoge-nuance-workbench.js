( function () {
	'use strict';

	var data = window.utilfogeNuanceWorkbenchData;
	if ( ! data ) {
		return;
	}

	var state = {
		canvasMode: 'nuance',    // 'nuance' | 'site'
		lens: data.initialLens || 'design_system', // 'design_system' | 'blocks_elements' | 'theme_templates'
		viewport: 'desktop',     // 'desktop' | 'tablet' | 'mobile'
		sidebarTab: 'styles',    // 'styles' | 'tokens'
		editorMode: 'css',       // 'visual' | 'css'
		search: '',
		category: '',
		classes: Array.isArray( data.classes ) ? data.classes.slice() : [],
		canonicalStyles: ( data.canonicalStyles && typeof data.canonicalStyles === 'object' ) ? data.canonicalStyles : {},
		utilityBridge: ( data.utilityBridge && typeof data.utilityBridge === 'object' ) ? data.utilityBridge : {},
		darkPreview: false,
		tokens: {
			colors: Object.assign( {}, ( data.tokens && data.tokens.colors ) || {} ),
			typography: Object.assign( {}, ( data.tokens && data.tokens.typography ) || {} ),
			spacing: Object.assign( {}, ( data.tokens && data.tokens.spacing ) || {} ),
		},
		elements: Array.isArray( data.elements ) ? data.elements : [],
		themeTemplates: Array.isArray( data.themeTemplates ) ? data.themeTemplates : [],
		activeTemplateSlug: ( Array.isArray( data.themeTemplates ) && data.themeTemplates.length > 0 ) ? data.themeTemplates[ 0 ].slug : 'all',
		tplWithChrome: false,
		tplInspectOpen: false,
		rules: Array.isArray( data.rules ) ? data.rules : [],
		nuanceHash: data.nuanceHash || '',
		editing: null,
		dirtyTokens: false,
		dirtyStyle: false,
		siteLoaded: false,
		// Clean Design Tokens UI state
		tokenFilter: 'all',        // 'all' | 'colors' | 'values'
		tokenSearchOpen: false,
		tokenSearch: '',
		tokenRawMode: false,
		expandedToken: '',         // e.g. 'colors:--accent'
		collapsedGroups: {},
		addingToken: false,
	};

	function escHtml( str ) {
		return String( str || '' )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	function compileLiveCss() {
		var lines = [];
		[ 'colors', 'typography', 'spacing' ].forEach( function ( group ) {
			var map = state.tokens[ group ] || {};
			Object.keys( map ).forEach( function ( k ) {
				var cleanKey = k.indexOf( '--' ) === 0 ? k : '--' + k;
				if ( map[ k ] ) {
					lines.push( '  ' + cleanKey + ': ' + map[ k ] + ';' );
				}
			} );
		} );

		var css = lines.length ? ':root {\n' + lines.join( '\n' ) + '\n}\n' : '';
		var renderedSelectors = {};

		state.classes.forEach( function ( item ) {
			var active = state.editing && state.editing.selector === item.selector ? state.editing : item;
			if ( ! active.selector || ! active.css ) return;
			renderedSelectors[ active.selector ] = true;
			if ( active.css.indexOf( '{' ) !== -1 ) {
				css += active.css + '\n';
			} else {
				css += active.selector + ' { ' + active.css + ' }\n';
			}
		} );

		if ( state.editing && state.editing.selector && state.editing.css && ! renderedSelectors[ state.editing.selector ] ) {
			if ( state.editing.css.indexOf( '{' ) !== -1 ) {
				css += state.editing.css + '\n';
			} else {
				css += state.editing.selector + ' { ' + state.editing.css + ' }\n';
			}
		}

		return css;
	}

	function parseHexRgb( raw ) {
		var s = String( raw || '' ).trim();
		if ( s.charAt( 0 ) !== '#' ) return null;
		var hex = s.slice( 1 );
		if ( hex.length === 3 ) {
			hex = hex.charAt( 0 ) + hex.charAt( 0 ) + hex.charAt( 1 ) + hex.charAt( 1 ) + hex.charAt( 2 ) + hex.charAt( 2 );
		}
		if ( ! /^[0-9a-fA-F]{6}$/.test( hex ) ) return null;
		return [
			parseInt( hex.slice( 0, 2 ), 16 ),
			parseInt( hex.slice( 2, 4 ), 16 ),
			parseInt( hex.slice( 4, 6 ), 16 ),
		];
	}

	function relLuminance( rgb ) {
		var vals = rgb.map( function ( c ) {
			var v = c / 255;
			return v <= 0.03928 ? v / 12.92 : Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
		} );
		return 0.2126 * vals[ 0 ] + 0.7152 * vals[ 1 ] + 0.0722 * vals[ 2 ];
	}

	function hexContrastBadge( hex ) {
		var rgb = parseHexRgb( hex );
		if ( ! rgb ) return '';
		var lBg = relLuminance( rgb );
		var ratioWhite = ( 1.05 ) / ( lBg + 0.05 );
		var ratioDark = ( lBg + 0.05 ) / ( 0.068 );
		var best = Math.max( ratioWhite, ratioDark );
		var label = best >= 7 ? 'AAA' : ( best >= 4.5 ? 'AA' : 'Low' );
		var onLabel = ratioWhite >= ratioDark ? 'W' : 'D';
		var cls = best >= 7 ? 'sb-wcag--aaa' : ( best >= 4.5 ? 'sb-wcag--aa' : 'sb-wcag--low' );
		return '<span class="sb-wcag ' + cls + '" title="Contrast vs ' + ( onLabel === 'W' ? 'white' : 'dark' ) + ': ' + best.toFixed( 1 ) + ':1">' + label + ' ' + best.toFixed( 1 ) + '</span>';
	}

	function compileCanonicalFallbackCss() {
		var activeSelectors = {};
		state.classes.forEach( function ( item ) {
			if ( item && item.selector ) {
				activeSelectors[ item.selector ] = true;
			}
		} );
		if ( state.editing && state.editing.selector ) {
			activeSelectors[ state.editing.selector ] = true;
		}
		var out = [];
		Object.keys( state.canonicalStyles || {} ).forEach( function ( sel ) {
			if ( activeSelectors[ sel ] ) return;
			var rules = state.canonicalStyles[ sel ];
			if ( ! rules ) return;
			out.push( rules.indexOf( '{' ) !== -1 ? rules : sel + ' { ' + rules + ' }' );
		} );
		return out.join( '\n' );
	}

	function classChip( selector ) {
		return '<button type="button" class="sb-class-chip" data-edit-class="' + escHtml( selector ) + '">' + escHtml( selector ) + '</button>';
	}

	function tokenChip( group, key ) {
		return '<button type="button" class="sb-token-chip" data-token="' + escHtml( key ) + '" data-token-group="' + escHtml( group ) + '">' + escHtml( key ) + '</button>';
	}

	function buildDarkModeCss() {
		var duskVars = ( state.utilityBridge && state.utilityBridge.dusk && state.utilityBridge.dusk.vars ) || {};
		var defaults = {
			'--contrast': '#f9fafb',
			'--contrast-2': '#e5e7eb',
			'--contrast-3': '#9ca3af',
			'--base': '#1e2430',
			'--base-2': '#161b24',
			'--base-3': '#0f131a',
			'--border': '#2e3748',
			'--accent': '#60a5fa',
		};
		var merged = Object.assign( {}, defaults, duskVars );
		var lines = Object.keys( merged ).map( function ( k ) {
			return '  ' + k + ': ' + merged[ k ] + ';';
		} );
		return 'body.dark {\n' + lines.join( '\n' ) + '\n  color: var(--contrast, #f9fafb);\n  background: var(--base-3, #0f131a);\n}\n'
			+ 'body.dark .sb-jump{background:rgba(15,19,26,0.92);}\n'
			+ 'body.dark .sb-switch-track{background:#334155;}\n'
			+ 'body.dark .be-card,body.dark .be-card__head{background:var(--base-2,#161b24);border-color:var(--border,#2e3748);}\n'
			+ 'body.dark .be-card__title strong,body.dark .be-empty h2{color:var(--contrast,#f9fafb);}\n';
	}

	function buildBridgeHeadCss() {
		var parts = [];
		if ( state.utilityBridge && state.utilityBridge.glyph && state.utilityBridge.glyph.css ) {
			parts.push( state.utilityBridge.glyph.css );
		}
		if ( state.utilityBridge && state.utilityBridge.luster && Array.isArray( state.utilityBridge.luster.gradients ) && state.utilityBridge.luster.gradients.length ) {
			var gradLines = state.utilityBridge.luster.gradients.map( function ( g ) {
				return '  ' + g.cssVar + ': ' + g.value + ';';
			} );
			parts.push( ':root {\n' + gradLines.join( '\n' ) + '\n}' );
		}
		return parts.join( '\n' );
	}

	function applyDarkPreviewToAllFrames() {
		[ 'uf-wb-nuance-frame', 'uf-wb-template-frame', 'uf-wb-site-frame' ].forEach( function ( id ) {
			var frame = document.getElementById( id );
			if ( ! frame ) return;
			try {
				var doc = frame.contentDocument;
				if ( ! doc || ! doc.body ) return;
				doc.body.classList.toggle( 'dark', !! state.darkPreview );
				if ( doc.head && ! doc.getElementById( 'uf-wb-dark-css' ) ) {
					var s = doc.createElement( 'style' );
					s.id = 'uf-wb-dark-css';
					s.textContent = buildDarkModeCss();
					doc.head.appendChild( s );
				}
				var sw = doc.querySelector( '[data-toggle-dark]' );
				if ( sw ) {
					sw.classList.toggle( 'is-dark', !! state.darkPreview );
					sw.setAttribute( 'aria-pressed', state.darkPreview ? 'true' : 'false' );
				}
			} catch ( err ) {
				// Ignore cross-origin edge cases.
			}
		} );
		var subSw = document.getElementById( 'uf-wb-subbar-dark-toggle' );
		if ( subSw ) {
			subSw.classList.toggle( 'is-active', !! state.darkPreview );
			subSw.textContent = state.darkPreview ? 'Dark' : 'Light';
		}
	}

	function adaptiveInk( hex ) {
		var rgb = parseHexRgb( hex );
		if ( ! rgb ) return '#111827';
		return relLuminance( rgb ) > 0.42 ? '#111827' : '#ffffff';
	}

	function buildDesignSystemDoc() {
		var colors = state.tokens.colors || {};
		var colorKeys = Object.keys( colors );
		var bridge = state.utilityBridge || {};
		var chroma = bridge.chroma || { active: false, ramps: [] };
		var luster = bridge.luster || { active: false, gradients: [] };
		var cadence = bridge.cadence || { enabled: false };
		var dusk = bridge.dusk || { enabled: false };
		var glyph = bridge.glyph || { active: false, fonts: [] };

		// 1. Proportional Brand Block (Ref 2: gapless, primary dominant left)
		var primaryKey = colors[ '--accent' ] ? '--accent' : ( colorKeys[ 0 ] || '--accent' );
		var primaryVal = colors[ primaryKey ] || '#2563eb';
		var sideKeys = [ '--contrast', '--contrast-2', '--contrast-3', '--base', '--base-2', '--base-3' ].filter( function ( k ) {
			return !! colors[ k ] && k !== primaryKey;
		} );
		var brandBlockHtml = '<div class="sb-brand-block">'
			+ '<button type="button" class="sb-brand-tile sb-brand-tile--primary" style="background:' + escHtml( primaryVal ) + ';color:' + adaptiveInk( primaryVal ) + ';" data-token="' + escHtml( primaryKey ) + '" data-token-group="colors">'
			+   '<span class="sb-tile-badge">' + hexContrastBadge( primaryVal ) + '</span>'
			+   '<span class="sb-tile-meta"><strong>Primary</strong><span>' + escHtml( primaryKey ) + '</span><small>' + escHtml( primaryVal ) + '</small></span>'
			+ '</button>'
			+ '<div class="sb-brand-grid">'
			+ sideKeys.map( function ( k ) {
				var v = colors[ k ];
				return '<button type="button" class="sb-brand-tile" style="background:' + escHtml( v ) + ';color:' + adaptiveInk( v ) + ';" data-token="' + escHtml( k ) + '" data-token-group="colors">'
					+ '<span class="sb-tile-meta"><span>' + escHtml( k ) + '</span><small>' + escHtml( v ) + '</small></span>'
					+ '</button>';
			} ).join( '' )
			+ '</div></div>';

		// 2. Grouped Horizontal Color Strips (Coolors style)
		var usedInBrand = {};
		usedInBrand[ primaryKey ] = true;
		sideKeys.forEach( function ( k ) { usedInBrand[ k ] = true; } );
		var semanticKeys = colorKeys.filter( function ( k ) { return ! usedInBrand[ k ]; } );

		var stripsHtml = '';
		if ( semanticKeys.length ) {
			stripsHtml += '<div class="sb-strip-group"><div class="sb-strip-label">Extended &amp; Semantic Tokens (' + semanticKeys.length + ')</div>'
				+ '<div class="sb-strip">'
				+ semanticKeys.map( function ( k ) {
					var v = colors[ k ];
					return '<button type="button" class="sb-strip-tile" style="background:' + escHtml( v ) + ';color:' + adaptiveInk( v ) + ';" data-token="' + escHtml( k ) + '" data-token-group="colors">'
						+ '<span class="sb-strip-key">' + escHtml( k.replace( /^--/, '' ) ) + '</span>'
						+ '<span class="sb-strip-hex">' + escHtml( String( v ).toUpperCase() ) + '</span>'
						+ '</button>';
				} ).join( '' )
				+ '</div></div>';
		}

		// Chroma expanded ramps (10-90 + harmonies)
		if ( chroma.active && Array.isArray( chroma.ramps ) ) {
			chroma.ramps.forEach( function ( ramp ) {
				var shadeKeys = Object.keys( ramp.shades || {} );
				if ( shadeKeys.length ) {
					stripsHtml += '<div class="sb-strip-group"><div class="sb-strip-label">Chroma Ramp: ' + escHtml( ramp.name ) + ' (' + escHtml( ramp.slug ) + ')</div>'
						+ '<div class="sb-strip">'
						+ shadeKeys.map( function ( sk ) {
							var sv = ramp.shades[ sk ];
							var num = sk.split( '-' ).pop();
							return '<button type="button" class="sb-strip-tile" style="background:' + escHtml( sv ) + ';color:' + adaptiveInk( sv ) + ';" data-token="' + escHtml( sk ) + '" data-token-group="colors">'
								+ '<span class="sb-strip-key">' + escHtml( num ) + '</span>'
								+ '<span class="sb-strip-hex">' + escHtml( String( sv ).toUpperCase() ) + '</span>'
								+ '</button>';
						} ).join( '' )
						+ '</div></div>';
				}
				var harmKeys = Object.keys( ramp.harmonies || {} );
				if ( harmKeys.length ) {
					stripsHtml += '<div class="sb-strip-group"><div class="sb-strip-label">Chroma Harmonies: ' + escHtml( ramp.name ) + '</div>'
						+ '<div class="sb-strip">'
						+ harmKeys.map( function ( hk ) {
							var hv = ramp.harmonies[ hk ];
							return '<button type="button" class="sb-strip-tile" style="background:' + escHtml( hv ) + ';color:' + adaptiveInk( hv ) + ';" data-token="' + escHtml( hk ) + '" data-token-group="colors">'
								+ '<span class="sb-strip-key">' + escHtml( hk.replace( '--' + ramp.slug + '-', '' ) ) + '</span>'
								+ '<span class="sb-strip-hex">' + escHtml( String( hv ).toUpperCase() ) + '</span>'
								+ '</button>';
						} ).join( '' )
						+ '</div></div>';
				}
			} );
		}

		// Luster gradients strip
		var gradientsHtml = '';
		if ( luster.active && Array.isArray( luster.gradients ) && luster.gradients.length ) {
			gradientsHtml = '<div class="sb-strip-group"><div class="sb-strip-label">Luster Gradients (' + luster.gradients.length + ')</div>'
				+ '<div class="sb-grad-grid">'
				+ luster.gradients.map( function ( g ) {
					return '<div class="sb-grad-card">'
						+ '<div class="sb-grad-swatch" style="background:' + escHtml( g.value ) + ';"></div>'
						+ '<strong>' + escHtml( g.name ) + '</strong>'
						+ '<span>' + escHtml( g.cssVar ) + '</span>'
						+ '</div>';
				} ).join( '' )
				+ '</div></div>';
		}

		// Typeface Showcase (Ref 2)
		var activeFamily = ( glyph.active && glyph.fonts && glyph.fonts[ 0 ] )
			? glyph.fonts[ 0 ].family
			: ( ( state.tokens.typography && state.tokens.typography[ '--font-sans' ] ) || 'System Sans' ).split( ',' )[ 0 ].replace( /["']/g, '' );
		var typefaceHtml = '<div class="sb-typeface">'
			+ '<div class="sb-typeface__left">'
			+   '<span class="sb-typeface__name">' + escHtml( activeFamily ) + '</span>'
			+   '<div class="sb-typeface__aa"><span class="sb-aa-dot"></span>Aa</div>'
			+   '<span class="sb-typeface__src">' + ( glyph.active ? 'Glyph Local Font' : 'Theme Font Stack' ) + '</span>'
			+ '</div>'
			+ '<div class="sb-typeface__weights">'
			+   '<div class="sb-weight-row"><strong>Regular</strong><span style="font-weight:400;">Aa Bb Cc Dd Ee Ff Gg Hh Ii Jj Kk Ll Mm 0 1 2 3 4 5</span></div>'
			+   '<div class="sb-weight-row"><strong>Medium</strong><span style="font-weight:500;">Aa Bb Cc Dd Ee Ff Gg Hh Ii Jj Kk Ll Mm 0 1 2 3 4 5</span></div>'
			+   '<div class="sb-weight-row"><strong>Bold</strong><span style="font-weight:700;">Aa Bb Cc Dd Ee Ff Gg Hh Ii Jj Kk Ll Mm 0 1 2 3 4 5</span></div>'
			+ '</div></div>';

		// Modular Scale Table (Ref 1)
		var typeRows = [
			{ grp: 'HEADERS', key: '--fs-h1', tag: 'h1', label: 'H1', sample: 'Build structured sites' },
			{ grp: '', key: '--fs-h2', tag: 'h2', label: 'H2', sample: 'Build structured sites' },
			{ grp: '', key: '--fs-h3', tag: 'h3', label: 'H3', sample: 'Build structured sites' },
			{ grp: '', key: '--fs-h4', tag: 'h4', label: 'H4', sample: 'Build structured sites' },
			{ grp: '', key: '--fs-h5', tag: 'h5', label: 'H5', sample: 'Build structured sites' },
			{ grp: '', key: '--fs-h6', tag: 'h6', label: 'H6', sample: 'Build structured sites' },
			{ grp: 'BODY', key: '--fs-lead', tag: 'p', label: 'Lead', sample: 'Shared tokens keep every page consistent.' },
			{ grp: '', key: '--fs-body', tag: 'p', label: 'Body', sample: 'Shared tokens keep every page consistent.' },
			{ grp: '', key: '--fs-sm', tag: 'small', label: 'Small', sample: 'Metadata, captions, and subtle helper text.' },
		].map( function ( r ) {
			return '<div class="sb-scale-row">'
				+ '<span class="sb-scale-grp">' + escHtml( r.grp ) + '</span>'
				+ '<span class="sb-scale-tok">' + tokenChip( 'typography', r.key ) + '</span>'
				+ '<' + r.tag + ' class="sb-scale-sample" style="font-size:var(' + escHtml( r.key ) + ');font-family:' + ( r.tag.charAt( 0 ) === 'h' ? 'var(--font-heading,var(--font-sans,inherit))' : 'inherit' ) + ';">' + escHtml( r.sample ) + '</' + r.tag + '>'
				+ '</div>';
		} ).join( '' );

		// Icons row (Ref 1: 12 crisp 20px stroke icons)
		var iconPaths = [
			'<path d="M3 10.5L12 3l9 7.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/>',
			'<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
			'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
			'<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
			'<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
			'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
			'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
			'<circle cx="12" cy="12" r="9"/><path d="M12 8v4l3 2"/>',
			'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/>',
			'<path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01z"/>',
			'<path d="M20 6L9 17l-5-5"/>',
			'<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
		];
		var iconsHtml = '<div class="sb-icon-grid">'
			+ iconPaths.map( function ( p ) {
				return '<span class="sb-icon-tile"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg></span>';
			} ).join( '' )
			+ '</div>';

		// Spacing ticks + Anatomy card (Ref 1)
		var spaceTokens = [ '--space-xs', '--space-sm', '--space-md', '--space-lg', '--space-xl', '--section-pad-y', '--container-max' ].filter( function ( k ) {
			return state.tokens.spacing && state.tokens.spacing[ k ];
		} );
		var spaceRows = spaceTokens.map( function ( k ) {
			var isBar = k.indexOf( '--space-' ) === 0;
			return '<button type="button" class="sb-metric-row" data-token="' + escHtml( k ) + '" data-token-group="spacing">'
				+ '<span class="sb-metric-key">' + escHtml( k ) + '</span>'
				+ '<span class="sb-metric-val">' + escHtml( state.tokens.spacing[ k ] ) + '</span>'
				+ ( isBar ? '<span class="sb-space-track"><span class="sb-space-bar" style="width:var(' + escHtml( k ) + ');"></span></span>' : '<span class="sb-metric-note">Layout</span>' )
				+ '</button>';
		} ).join( '' );

		var radiusCards = [ '--radius-sm', '--radius-md', '--radius-lg', '--radius-pill' ].filter( function ( k ) {
			return state.tokens.spacing && state.tokens.spacing[ k ];
		} ).map( function ( k ) {
			return '<button type="button" class="sb-radius-card" data-token="' + escHtml( k ) + '" data-token-group="spacing">'
				+ '<span class="sb-radius-sample" style="border-radius:var(' + escHtml( k ) + ');"></span>'
				+ '<span class="sb-swatch__key">' + escHtml( k ) + '</span>'
				+ '<span class="sb-swatch__val">' + escHtml( state.tokens.spacing[ k ] ) + '</span>'
				+ '</button>';
		} ).join( '' );

		var shadowCards = [ '--shadow-sm', '--shadow-md' ].filter( function ( k ) {
			return state.tokens.spacing && state.tokens.spacing[ k ];
		} ).map( function ( k ) {
			return '<button type="button" class="sb-shadow-card" style="box-shadow:var(' + escHtml( k ) + ');" data-token="' + escHtml( k ) + '" data-token-group="spacing">'
				+ '<strong>' + escHtml( k ) + '</strong>'
				+ '<span>' + escHtml( state.tokens.spacing[ k ] ) + '</span>'
				+ '</button>';
		} ).join( '' );

		var activeBadges = [];
		if ( chroma.active ) activeBadges.push( 'Chroma' );
		if ( luster.active ) activeBadges.push( 'Luster' );
		if ( cadence.enabled ) activeBadges.push( 'Cadence' );
		if ( dusk.enabled ) activeBadges.push( 'Dusk' );
		if ( glyph.active ) activeBadges.push( 'Glyph' );

		var editIcon = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg>';

		return '<!doctype html><html><head><meta charset="utf-8">'
			+ '<style>' + buildBridgeHeadCss() + '</style>'
			+ '<style>'
			+ '*,*::before,*::after{box-sizing:border-box;}'
			+ 'html{scroll-behavior:smooth;}'
			+ 'body{margin:0;font-family:var(--font-sans,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif);color:var(--contrast,#111827);background:var(--base-3,#ffffff);line-height:1.55;transition:background-color 180ms ease,color 180ms ease;}'
			+ '.sb-jump{position:sticky;top:0;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 28px;background:rgba(255,255,255,0.92);backdrop-filter:blur(8px);border-bottom:1px solid var(--border,#e5e7eb);flex-wrap:wrap;}'
			+ '.sb-jump__links,.sb-jump__right{display:flex;align-items:center;gap:6px;flex-wrap:wrap;}'
			+ '.sb-jump__links a{font-size:12px;font-weight:500;color:var(--contrast-2,#374151);text-decoration:none;padding:5px 10px;border-radius:999px;}'
			+ '.sb-jump__links a:hover{background:var(--base-2,#f3f4f6);color:var(--contrast,#111827);}'
			+ '.sb-bridge-pill{font-size:10.5px;font-weight:600;padding:3px 8px;border-radius:999px;background:var(--base-2,#f3f4f6);color:var(--contrast-2,#374151);}'
			+ '.sb-dark-btn{display:inline-flex;align-items:center;gap:7px;border:0;background:transparent;cursor:pointer;font-family:inherit;font-size:12px;font-weight:500;color:var(--contrast-2,#374151);padding:4px 6px;}'
			+ '.sb-switch-track{position:relative;width:34px;height:18px;border-radius:999px;background:#cbd5e1;display:inline-block;transition:background 160ms ease;}'
			+ '.sb-switch-track::after{content:"";position:absolute;top:2px;left:2px;width:14px;height:14px;border-radius:999px;background:#fff;transition:transform 160ms ease;}'
			+ '.sb-dark-btn.is-dark .sb-switch-track{background:var(--accent,#2563eb);}'
			+ '.sb-dark-btn.is-dark .sb-switch-track::after{transform:translateX(16px);}'
			+ '.sb-wrap{padding:32px 32px 64px;max-width:1180px;margin:0 auto;}'
			+ '.sb-section{margin-bottom:52px;scroll-margin-top:58px;}'
			+ '.sb-section__head{display:flex;justify-content:space-between;align-items:center;padding-bottom:10px;border-bottom:1px solid var(--border,#e5e7eb);margin-bottom:24px;font-size:11px;font-weight:600;letter-spacing:0.6px;text-transform:uppercase;color:var(--contrast-3,#6b7280);}'
			+ '.sb-ed-row{display:grid;grid-template-columns:180px minmax(0,1fr);gap:24px;padding-bottom:32px;margin-bottom:32px;border-bottom:1px solid var(--border,#e5e7eb);align-items:start;}'
			+ '.sb-ed-row:last-child{border-bottom:0;margin-bottom:0;padding-bottom:0;}'
			+ '.sb-ed-meta h3{margin:0 0 6px;font-size:17px;font-weight:600;letter-spacing:-0.015em;color:var(--contrast,#111827);}'
			+ '.sb-ed-meta p{margin:0;font-size:12.5px;color:var(--contrast-3,#6b7280);line-height:1.5;}'
			+ '.sb-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px;}'
			+ '.sb-class-chip,.sb-token-chip{appearance:none;border:1px solid var(--border,#e5e7eb);background:var(--base,#f9fafb);color:var(--contrast-2,#374151);font-family:inherit;font-size:11px;font-weight:500;padding:2px 8px;border-radius:999px;cursor:pointer;line-height:1.4;}'
			+ '.sb-class-chip:hover,.sb-token-chip:hover{border-color:var(--accent,#2563eb);color:var(--accent,#2563eb);}'
			+ '.sb-base-list{border:1px solid var(--border,#e5e7eb);border-radius:10px;background:var(--base,#f9fafb);overflow:hidden;}'
			+ '.sb-base-row{width:100%;display:grid;grid-template-columns:120px 1fr 22px;align-items:center;padding:12px 16px;border:0;border-bottom:1px solid var(--border,#e5e7eb);background:transparent;text-align:left;cursor:pointer;font-family:inherit;color:var(--contrast,#111827);}'
			+ '.sb-base-row:last-child{border-bottom:0;}'
			+ '.sb-base-row:hover{background:var(--base-2,#f3f4f6);}'
			+ '.sb-base-row strong{font-size:13.5px;}'
			+ '.sb-base-row span{font-size:12.5px;color:var(--contrast-3,#6b7280);}'
			+ '.sb-base-row svg{color:var(--contrast-3,#6b7280);justify-self:end;}'
			+ '.sb-brand-block{display:grid;grid-template-columns:minmax(180px,1.25fr) 2fr;border-radius:12px;overflow:hidden;border:1px solid var(--border,#e5e7eb);min-height:170px;}'
			+ '.sb-brand-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));}'
			+ '.sb-brand-tile{border:0;padding:14px;text-align:left;cursor:pointer;font-family:inherit;display:flex;flex-direction:column;justify-content:flex-end;position:relative;min-height:85px;}'
			+ '.sb-brand-tile--primary{padding:18px;justify-content:space-between;}'
			+ '.sb-tile-badge{align-self:flex-end;}'
			+ '.sb-tile-meta{display:flex;flex-direction:column;gap:2px;font-size:11.5px;line-height:1.3;}'
			+ '.sb-tile-meta strong{font-size:15px;}'
			+ '.sb-tile-meta small{opacity:0.8;font-size:10.5px;}'
			+ '.sb-wcag{font-size:10px;font-weight:600;padding:2px 6px;border-radius:999px;background:rgba(255,255,255,0.92);color:#111827;}'
			+ '.sb-wcag--aaa{color:#15803d;}.sb-wcag--aa{color:#1d4ed8;}.sb-wcag--low{color:#b45309;}'
			+ '.sb-strip-group{margin-top:16px;}'
			+ '.sb-strip-label{font-size:11px;font-weight:600;color:var(--contrast-3,#6b7280);margin-bottom:6px;}'
			+ '.sb-strip{display:grid;grid-template-columns:repeat(auto-fit,minmax(58px,1fr));gap:4px;}'
			+ '.sb-strip-tile{border:1px solid rgba(0,0,0,0.06);border-radius:8px;min-height:66px;padding:8px 6px;cursor:pointer;font-family:inherit;display:flex;flex-direction:column;justify-content:space-between;align-items:center;text-align:center;}'
			+ '.sb-strip-key{font-size:10.5px;font-weight:600;}'
			+ '.sb-strip-hex{font-size:9.5px;opacity:0.86;}'
			+ '.sb-grad-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px;}'
			+ '.sb-grad-card{border:1px solid var(--border,#e5e7eb);border-radius:10px;overflow:hidden;background:var(--base-3,#fff);padding-bottom:8px;}'
			+ '.sb-grad-swatch{height:48px;margin-bottom:6px;}'
			+ '.sb-grad-card strong,.sb-grad-card span{display:block;padding:0 10px;font-size:11px;}'
			+ '.sb-grad-card span{color:var(--contrast-3,#6b7280);font-size:10px;}'
			+ '.sb-typeface{display:grid;grid-template-columns:190px minmax(0,1fr);gap:24px;align-items:center;padding:20px;border:1px solid var(--border,#e5e7eb);border-radius:12px;background:var(--base,#f9fafb);margin-bottom:20px;}'
			+ '.sb-typeface__name{display:block;font-size:15px;font-weight:600;color:var(--contrast,#111827);}'
			+ '.sb-typeface__aa{position:relative;display:inline-flex;align-items:baseline;font-size:68px;font-weight:600;line-height:1;letter-spacing:-0.04em;color:var(--contrast,#111827);margin:8px 0 4px;}'
			+ '.sb-aa-dot{position:absolute;left:-6px;bottom:8px;width:22px;height:22px;border-radius:999px;background:var(--accent,#2563eb);opacity:0.85;z-index:0;}'
			+ '.sb-typeface__aa{position:relative;z-index:1;}'
			+ '.sb-typeface__src{font-size:11px;color:var(--contrast-3,#6b7280);}'
			+ '.sb-weight-row{display:grid;grid-template-columns:72px 1fr;gap:12px;padding:7px 0;border-bottom:1px solid var(--border,#e5e7eb);font-size:13px;align-items:baseline;}'
			+ '.sb-weight-row:last-child{border-bottom:0;}'
			+ '.sb-weight-row strong{font-size:12px;color:var(--contrast-3,#6b7280);}'
			+ '.sb-scale-table{border-top:1px solid var(--border,#e5e7eb);}'
			+ '.sb-scale-row{display:grid;grid-template-columns:76px 110px minmax(0,1fr);gap:12px;align-items:baseline;padding:10px 0;border-bottom:1px solid var(--base-2,#f3f4f6);}'
			+ '.sb-scale-grp{font-size:10px;font-weight:700;letter-spacing:0.6px;color:var(--contrast-3,#6b7280);}'
			+ '.sb-scale-sample{margin:0;line-height:1.18;color:var(--contrast,#111827);}'
			+ '.sb-prose-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:18px;}'
			+ '.sb-quote{margin:0;padding:12px 16px;border-left:3px solid var(--accent,#2563eb);background:var(--base,#f9fafb);border-radius:0 8px 8px 0;color:var(--contrast-2,#374151);font-size:var(--fs-sm,0.9rem);}'
			+ '.sb-inline-code{padding:2px 6px;border-radius:5px;background:var(--base-2,#f3f4f6);border:1px solid var(--border,#e5e7eb);font-size:0.85em;}'
			+ '.sb-icon-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(44px,1fr));gap:8px;}'
			+ '.sb-icon-tile{height:44px;border-radius:9px;border:1px solid var(--border,#e5e7eb);background:var(--base,#f9fafb);display:flex;align-items:center;justify-content:center;color:var(--contrast-2,#374151);}'
			+ '.sb-space-wrap{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(220px,0.8fr);gap:16px;align-items:start;}'
			+ '.sb-metrics{border:1px solid var(--border,#e5e7eb);border-radius:10px;overflow:hidden;background:var(--base-3,#fff);}'
			+ '.sb-metric-row{width:100%;display:grid;grid-template-columns:120px 1fr 90px;align-items:center;gap:10px;padding:9px 12px;border:0;border-bottom:1px solid var(--base-2,#f3f4f6);background:transparent;text-align:left;cursor:pointer;font-family:inherit;color:var(--contrast,#111827);}'
			+ '.sb-metric-row:last-child{border-bottom:0;}'
			+ '.sb-metric-key{font-size:11.5px;font-weight:600;}'
			+ '.sb-metric-val{font-size:10.5px;color:var(--contrast-3,#6b7280);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}'
			+ '.sb-metric-note{font-size:10px;color:var(--contrast-3,#6b7280);text-align:right;}'
			+ '.sb-space-track{display:block;height:7px;border-radius:999px;background:var(--base-2,#f3f4f6);overflow:hidden;}'
			+ '.sb-space-bar{display:block;height:100%;max-width:100%;background:var(--accent,#2563eb);border-radius:999px;}'
			+ '.sb-anatomy{border:1px dashed var(--accent,#2563eb);border-radius:12px;padding:var(--space-md,1.5rem);background:color-mix(in srgb,var(--accent,#2563eb) 6%,var(--base-3,#fff));display:flex;flex-direction:column;gap:var(--space-xs,0.5rem);}'
			+ '.sb-anatomy__tag{font-size:10px;font-weight:600;color:var(--accent,#2563eb);text-transform:uppercase;letter-spacing:0.4px;}'
			+ '.sb-anatomy__box{border:1px solid var(--border,#e5e7eb);background:var(--base-3,#fff);border-radius:8px;padding:12px 14px;}'
			+ '.sb-radius-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:10px;margin-top:14px;}'
			+ '.sb-radius-card{border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:10px;background:var(--base-3,#fff);text-align:left;cursor:pointer;font-family:inherit;color:var(--contrast,#111827);}'
			+ '.sb-radius-sample{display:block;height:36px;background:var(--base-2,#f3f4f6);border:1.5px solid var(--accent,#2563eb);margin-bottom:6px;}'
			+ '.sb-swatch__key{display:block;font-size:11.5px;font-weight:600;}'
			+ '.sb-swatch__val{display:block;font-size:10.5px;color:var(--contrast-3,#6b7280);}'
			+ '.sb-shadow-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-top:12px;}'
			+ '.sb-shadow-card{border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:14px;background:var(--base-3,#fff);text-align:left;cursor:pointer;font-family:inherit;color:var(--contrast,#111827);display:flex;flex-direction:column;gap:3px;}'
			+ '.sb-shadow-card strong{font-size:12px;}.sb-shadow-card span{font-size:10.5px;color:var(--contrast-3,#6b7280);}'
			+ '.sb-matrix{width:100%;border-collapse:collapse;font-size:12px;}'
			+ '.sb-matrix th,.sb-matrix td{padding:10px 8px;border-bottom:1px solid var(--base-2,#f3f4f6);text-align:left;vertical-align:middle;}'
			+ '.sb-matrix th{font-size:10.5px;font-weight:600;text-transform:uppercase;color:var(--contrast-3,#6b7280);letter-spacing:0.4px;}'
			+ '.sb-btn-hover{filter:brightness(0.92);}.sb-btn-active{filter:brightness(0.84);transform:translateY(1px);}.sb-btn-dis{opacity:0.45;cursor:not-allowed;}'
			+ '.sb-row{display:flex;flex-wrap:wrap;gap:10px;align-items:center;}'
			+ '.sb-stack{display:flex;flex-direction:column;gap:10px;}'
			+ '.sb-dot-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;border:1px solid var(--border,#e5e7eb);font-size:12px;font-weight:500;color:var(--contrast,#111827);background:var(--base-3,#fff);}'
			+ '.sb-dot{width:7px;height:7px;border-radius:999px;background:var(--contrast-3,#6b7280);}.sb-dot--ok{background:var(--success,#15803d);}.sb-dot--warn{background:var(--warning,#b45309);}'
			+ '.sb-form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;}'
			+ '.sb-input-focus{border-color:var(--accent,#2563eb)!important;box-shadow:0 0 0 3px color-mix(in srgb,var(--accent,#2563eb) 18%,transparent);}'
			+ '.sb-input-error{border-color:var(--danger,#b91c1c)!important;}'
			+ '.sb-field-err{display:block;margin-top:4px;font-size:11.5px;color:var(--danger,#b91c1c);}'
			+ '.sb-choice-row{display:flex;flex-wrap:wrap;gap:18px;align-items:center;padding-top:10px;font-size:var(--fs-sm,0.875rem);}'
			+ '.sb-choice{display:inline-flex;align-items:center;gap:8px;cursor:pointer;}'
			+ '.sb-table-wrap{border:1px solid var(--border,#e5e7eb);border-radius:10px;overflow-x:auto;background:var(--base-3,#fff);}'
			+ '.wpids-table th,.wpids-table td{padding:11px 14px;border-bottom:1px solid var(--border,#e5e7eb);}'
			+ '.wpids-table th{font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.4px;color:var(--contrast-3,#6b7280);background:var(--base,#f9fafb);}'
			+ '.wpids-table tr:last-child td{border-bottom:0;}'
			+ '.sb-nav-links{display:flex;gap:18px;font-size:var(--fs-sm,0.875rem);flex-wrap:wrap;}'
			+ '.sb-nav-links a{color:var(--contrast-2,#374151);text-decoration:none;font-weight:500;}'
			+ '.sb-hero-box{border:1px solid var(--border,#e5e7eb);border-radius:12px;background:var(--base,#f9fafb);padding:0 24px;}'
			+ '.wpids-accordion summary{list-style:none;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:12px;font-weight:600;font-size:var(--fs-sm,0.9rem);color:var(--contrast,#111827);}'
			+ '.wpids-accordion summary::-webkit-details-marker{display:none;}'
			+ '.wpids-accordion summary::after{content:"";width:16px;height:16px;flex-shrink:0;background-color:currentColor;opacity:0.65;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'black\' stroke-width=\'1.75\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpath d=\'M6 9l6 6 6-6\'/%3E%3C/svg%3E") center / 16px 16px no-repeat;mask:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'black\' stroke-width=\'1.75\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpath d=\'M6 9l6 6 6-6\'/%3E%3C/svg%3E") center / 16px 16px no-repeat;transition:transform 160ms ease;}'
			+ '.wpids-accordion[open] summary::after{transform:rotate(180deg);}'
			+ '.wpids-accordion p{margin:10px 0 0;font-size:var(--fs-sm,0.875rem);color:var(--contrast-2,#374151);}'
			+ '@media(max-width:760px){.sb-ed-row,.sb-brand-block,.sb-typeface,.sb-space-wrap{grid-template-columns:1fr;}.sb-wrap{padding:20px 18px 48px;}.sb-scale-row{grid-template-columns:56px 1fr;}.sb-scale-sample{grid-column:1 / -1;}}'
			+ '</style>'
			+ '<style id="uf-wb-canonical-fallback">' + compileCanonicalFallbackCss() + '</style>'
			+ '<style id="uf-wb-live-css">' + compileLiveCss() + '</style>'
			+ '<style id="uf-wb-dark-css">' + buildDarkModeCss() + '</style>'
			+ '</head><body class="' + ( state.darkPreview ? 'dark' : '' ) + '">'
			+ '<nav class="sb-jump" aria-label="Style book sections">'
			+   '<div class="sb-jump__links">'
			+     '<a href="#sb-foundations">Foundations</a>'
			+     '<a href="#sb-primitives">Primitives</a>'
			+     '<a href="#sb-forms">Forms &amp; Data</a>'
			+     '<a href="#sb-components">Components</a>'
			+   '</div>'
			+   '<div class="sb-jump__right">'
			+     ( activeBadges.length ? '<span class="sb-bridge-pill">' + escHtml( activeBadges.join( ' · ' ) ) + '</span>' : '' )
			+     '<button type="button" class="sb-dark-btn' + ( state.darkPreview ? ' is-dark' : '' ) + '" data-toggle-dark aria-pressed="' + ( state.darkPreview ? 'true' : 'false' ) + '">'
			+       '<span>Light</span><span class="sb-switch-track"></span><span>Dark</span>'
			+     '</button>'
			+   '</div>'
			+ '</nav>'
			+ '<div class="sb-wrap">'

			// ── 01. FOUNDATIONS ──
			+ '<section id="sb-foundations" class="sb-section">'
			+   '<div class="sb-section__head"><span>01. Foundations</span><span>Design Language</span></div>'

			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Base</h3><p>Core HTML defaults shared across Lexicon and GeneratePress.</p></div>'
			+     '<div class="sb-base-list">'
			+       '<button type="button" class="sb-base-row" data-base="body"><strong>Body</strong><span>Background, font, size and text color</span>' + editIcon + '</button>'
			+       '<button type="button" class="sb-base-row" data-base="a"><strong>Links</strong><span>Link color, underline and hover</span>' + editIcon + '</button>'
			+       '<button type="button" class="sb-base-row" data-base="h1, h2, h3, h4, h5, h6"><strong>Headings</strong><span>Shared family and weight for H1-H6</span>' + editIcon + '</button>'
			+     '</div>'
			+   '</div>'

			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Colors</h3><p>Proportional brand hierarchy synced with GP Customizer' + ( chroma.active ? ' and Chroma ramps.' : '.' ) + '</p></div>'
			+     '<div>' + brandBlockHtml + stripsHtml + gradientsHtml + '</div>'
			+   '</div>'

			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Typography</h3><p>' + ( cadence.enabled ? 'Synced to Cadence (' + escHtml( cadence.ratio_name ) + ').' : 'Modular fluid clamp() scale.' ) + '</p><div class="sb-chips">' + tokenChip( 'typography', '--font-sans' ) + tokenChip( 'typography', '--font-heading' ) + '</div></div>'
			+     '<div>'
			+       typefaceHtml
			+       '<div class="sb-scale-table">' + typeRows + '</div>'
			+       '<div class="sb-prose-grid">'
			+         '<blockquote class="sb-quote">Good design systems stay quiet, predictable, and easy for teams and AI builders to reuse.</blockquote>'
			+         '<div style="font-size:var(--fs-sm);"><p style="margin:0 0 8px;">Inline code: <code class="sb-inline-code">var(--accent)</code></p><ul style="margin:0;padding-left:18px;"><li>Semantic markup</li><li>Zero-specificity Cadence defaults</li></ul></div>'
			+       '</div>'
			+     '</div>'
			+   '</div>'

			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Icons</h3><p>Crisp 20px stroke icons inheriting current text color.</p></div>'
			+     iconsHtml
			+   '</div>'

			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Spacing &amp; Radii</h3><p>Consistent padding, gaps, corner radii, and soft elevation.</p></div>'
			+     '<div>'
			+       '<div class="sb-space-wrap">'
			+         '<div class="sb-metrics">' + spaceRows + '</div>'
			+         '<div class="sb-anatomy"><span class="sb-anatomy__tag">Padding: --space-md · Gap: --space-xs</span><div class="sb-anatomy__box"><strong>Card Heading</strong></div><div class="sb-anatomy__box" style="font-size:12px;color:var(--contrast-2);">Supporting copy inherits spacing rhythm.</div></div>'
			+       '</div>'
			+       '<div class="sb-radius-grid">' + radiusCards + '</div>'
			+       '<div class="sb-shadow-grid">' + shadowCards + '</div>'
			+     '</div>'
			+   '</div>'
			+ '</section>'

			// ── 02. PRIMITIVES ──
			+ '<section id="sb-primitives" class="sb-section">'
			+   '<div class="sb-section__head"><span>02. Interactive Primitives</span><span>States &amp; Feedback</span></div>'
			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Buttons</h3><p>Interactive matrix across all canonical button variants.</p><div class="sb-chips">' + classChip( '.wpids-btn-primary' ) + classChip( '.wpids-btn-secondary' ) + classChip( '.wpids-btn-ghost' ) + classChip( '.wpids-btn-link' ) + '</div></div>'
			+     '<div style="overflow-x:auto;">'
			+       '<table class="sb-matrix">'
			+         '<thead><tr><th>Variant</th><th>Default</th><th>Hover</th><th>Active</th><th>Disabled</th></tr></thead>'
			+         '<tbody>'
			+           '<tr><td><strong>Primary</strong></td><td><button type="button" class="wpids-btn-primary wpids-btn-sm">Action</button></td><td><button type="button" class="wpids-btn-primary wpids-btn-sm sb-btn-hover">Action</button></td><td><button type="button" class="wpids-btn-primary wpids-btn-sm sb-btn-active">Action</button></td><td><button type="button" class="wpids-btn-primary wpids-btn-sm sb-btn-dis" disabled>Action</button></td></tr>'
			+           '<tr><td><strong>Secondary</strong></td><td><button type="button" class="wpids-btn-secondary wpids-btn-sm">Action</button></td><td><button type="button" class="wpids-btn-secondary wpids-btn-sm sb-btn-hover">Action</button></td><td><button type="button" class="wpids-btn-secondary wpids-btn-sm sb-btn-active">Action</button></td><td><button type="button" class="wpids-btn-secondary wpids-btn-sm sb-btn-dis" disabled>Action</button></td></tr>'
			+           '<tr><td><strong>Ghost</strong></td><td><button type="button" class="wpids-btn-ghost wpids-btn-sm">Action</button></td><td><button type="button" class="wpids-btn-ghost wpids-btn-sm sb-btn-hover">Action</button></td><td><button type="button" class="wpids-btn-ghost wpids-btn-sm sb-btn-active">Action</button></td><td><button type="button" class="wpids-btn-ghost wpids-btn-sm sb-btn-dis" disabled>Action</button></td></tr>'
			+           '<tr><td><strong>Link</strong></td><td><a href="#sb-primitives" class="wpids-btn-link">Action</a></td><td><a href="#sb-primitives" class="wpids-btn-link sb-btn-hover">Action</a></td><td><a href="#sb-primitives" class="wpids-btn-link sb-btn-active">Action</a></td><td><span class="wpids-btn-link sb-btn-dis">Action</span></td></tr>'
			+         '</tbody>'
			+       '</table>'
			+       '<div class="sb-row" style="margin-top:14px;"><button type="button" class="wpids-btn-primary wpids-btn-sm">Small</button><button type="button" class="wpids-btn-primary">Default</button><button type="button" class="wpids-btn-primary wpids-btn-lg">Large</button></div>'
			+     '</div>'
			+   '</div>'
			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Badges &amp; Alerts</h3><p>Semantic status pills and feedback callouts.</p><div class="sb-chips">' + classChip( '.wpids-badge' ) + classChip( '.wpids-badge-accent' ) + classChip( '.wpids-alert' ) + '</div></div>'
			+     '<div class="sb-stack">'
			+       '<div class="sb-row"><span class="wpids-badge">Neutral</span><span class="wpids-badge-accent">Accent Pill</span><span class="sb-dot-pill"><span class="sb-dot sb-dot--ok"></span>Active</span><span class="sb-dot-pill"><span class="sb-dot"></span>Draft</span><span class="sb-dot-pill"><span class="sb-dot sb-dot--warn"></span>Review</span></div>'
			+       '<div class="wpids-alert"><strong>Info:</strong> Tokens compile across frontend and editor canvas.</div>'
			+       '<div class="wpids-alert wpids-alert-success"><strong>Success:</strong> Synced with GeneratePress Global Colors.</div>'
			+       '<div class="wpids-alert wpids-alert-warning"><strong>Warning:</strong> Check contrast before publishing dark variants.</div>'
			+       '<div class="wpids-alert wpids-alert-danger"><strong>Error:</strong> Unable to save invalid CSS declaration.</div>'
			+     '</div>'
			+   '</div>'
			+ '</section>'

			// ── 03. FORMS & DATA ──
			+ '<section id="sb-forms" class="sb-section">'
			+   '<div class="sb-section__head"><span>03. Forms &amp; Data</span><span>Controls &amp; Tables</span></div>'
			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Form Controls</h3><p>Consistent field geometry across default, focus, and error states.</p><div class="sb-chips">' + classChip( '.wpids-input' ) + classChip( '.wpids-textarea' ) + '</div></div>'
			+     '<div>'
			+       '<div class="sb-form-grid">'
			+         '<div><label class="wpids-field-label" for="sb-inp-def">Default</label><input id="sb-inp-def" type="text" class="wpids-input" placeholder="Project name" /></div>'
			+         '<div><label class="wpids-field-label" for="sb-inp-foc">Focus</label><input id="sb-inp-foc" type="text" class="wpids-input sb-input-focus" value="Focused input" /></div>'
			+         '<div><label class="wpids-field-label" for="sb-inp-err">Error</label><input id="sb-inp-err" type="email" class="wpids-input sb-input-error" value="invalid-email" /><span class="sb-field-err">Enter a valid email.</span></div>'
			+         '<div><label class="wpids-field-label" for="sb-sel">Select</label><select id="sb-sel" class="wpids-input"><option>Landing Page</option><option>Company Profile</option></select></div>'
			+       '</div>'
			+       '<div style="margin-top:12px;"><label class="wpids-field-label" for="sb-ta">Textarea</label><textarea id="sb-ta" class="wpids-textarea" placeholder="Brief summary of page goals..."></textarea></div>'
			+       '<div class="sb-choice-row"><label class="sb-choice"><input type="checkbox" checked /> Updates</label><label class="sb-choice"><input type="radio" name="sb-r" checked /> Standard</label><label class="sb-choice"><input type="radio" name="sb-r" /> Wide</label></div>'
			+     '</div>'
			+   '</div>'
			+   '<div class="sb-ed-row">'
			+     '<div class="sb-ed-meta"><h3>Data Table</h3><p>Clean hairline rows with tabular numbers.</p><div class="sb-chips">' + classChip( '.wpids-table' ) + '</div></div>'
			+     '<div class="sb-table-wrap"><table class="wpids-table"><thead><tr><th>Template</th><th>Source</th><th>Status</th><th>Action</th></tr></thead><tbody>'
			+       '<tr><td><strong>Site Header</strong></td><td>GeneratePress</td><td><span class="sb-dot-pill"><span class="sb-dot sb-dot--ok"></span>Active</span></td><td><a href="#sb-components" class="wpids-btn-link">Inspect</a></td></tr>'
			+       '<tr><td><strong>Landing Hero</strong></td><td>Blocks Element</td><td><span class="sb-dot-pill"><span class="sb-dot"></span>Draft</span></td><td><a href="#sb-components" class="wpids-btn-link">Edit</a></td></tr>'
			+     '</tbody></table></div>'
			+   '</div>'
			+ '</section>'

			// ── 04. COMPONENTS ──
			+ '<section id="sb-components" class="sb-section">'
			+   '<div class="sb-section__head"><span>04. Layout &amp; Surface Components</span><span>Canonical Sections</span></div>'
			+   '<div class="sb-stack" style="gap:20px;">'
			+     '<div class="wpids-nav"><strong style="font-size:15px;">Brand Mark</strong><div class="sb-nav-links"><a href="#sb-foundations">Foundations</a><a href="#sb-primitives">Primitives</a><a href="#sb-forms">Forms</a></div><a href="#sb-components" class="wpids-btn-primary wpids-btn-sm">Get Started</a></div>'
			+     '<div class="sb-hero-box"><div class="section"><div class="container"><span class="wpids-badge-accent">Canonical Template</span><h2 style="font-size:var(--fs-h2);margin:12px 0 10px;line-height:1.15;">Start every project from a locked design contract</h2><p style="font-size:var(--fs-lead);margin:0 0 20px;max-width:56ch;color:var(--contrast-2,#374151);">Tokens and Global Styles stay aligned across Nuance, Lexicon, Customizer, and the Block Editor.</p><div class="sb-row"><a href="#sb-components" class="wpids-btn-primary">Primary Action</a><a href="#sb-components" class="wpids-btn-ghost">Secondary Action</a></div></div></div></div>'
			+     '<div class="wpids-grid-3">'
			+       '<div class="wpids-card"><h4 style="margin:0 0 6px;">Consistent Tokens</h4><p style="margin:0;font-size:var(--fs-sm);color:var(--contrast-2);">Color, type, and spacing update everywhere in real time.</p></div>'
			+       '<div class="wpids-card"><h4 style="margin:0 0 6px;">GB v2 Ready</h4><p style="margin:0;font-size:var(--fs-sm);color:var(--contrast-2);">Blocks Elements compile cleanly with 0% Block Recovery.</p></div>'
			+       '<div class="wpids-card"><h4 style="margin:0 0 6px;">Dusk Dark Mode</h4><p style="margin:0;font-size:var(--fs-sm);color:var(--contrast-2);">Flip the top-right switch to verify dark surface contrast.</p></div>'
			+     '</div>'
			+     '<div class="sb-stack"><details class="wpids-accordion" open><summary>How does Cadence avoid conflicts with GenerateBlocks?</summary><p>Cadence applies modular fluid scale defaults using :where() with zero specificity and no !important.</p></details></div>'
			+     '<footer class="wpids-footer"><div class="wpids-grid-3"><div><strong>Brand Name</strong><p style="margin:6px 0 0;font-size:var(--fs-sm);">Built with GeneratePress and Utilfoge Foundry.</p></div><div><strong>Links</strong><p style="margin:6px 0 0;font-size:var(--fs-sm);"><a href="#sb-foundations" style="color:inherit;text-decoration:none;">Foundations</a></p></div><div><strong>Contact</strong><p style="margin:6px 0 0;font-size:var(--fs-sm);">hello@example.com</p></div></div></footer>'
			+   '</div>'
			+ '</section>'
			+ '</div>'
			+ '<script>'
			+ 'document.addEventListener("click", function(e){'
			+ '  var darkBtn = e.target.closest("[data-toggle-dark]");'
			+ '  if (darkBtn) { window.parent.postMessage({ type: "uf_wb_toggle_dark" }, "*"); return; }'
			+ '  var jumpLink = e.target.closest("a[href^=\\"#\\"]");'
			+ '  if (jumpLink) {'
			+ '    e.preventDefault();'
			+ '    var targetId = (jumpLink.getAttribute("href") || "").slice(1);'
			+ '    if (targetId) { var targetEl = document.getElementById(targetId); if (targetEl) { targetEl.scrollIntoView({ behavior: "smooth", block: "start" }); } }'
			+ '    return;'
			+ '  }'
			+ '  var baseBtn = e.target.closest("[data-base]");'
			+ '  if (baseBtn) { window.parent.postMessage({ type: "uf_wb_edit_base", selector: baseBtn.getAttribute("data-base") }, "*"); return; }'
			+ '  var clsBtn = e.target.closest("[data-edit-class]");'
			+ '  if (clsBtn) { window.parent.postMessage({ type: "uf_wb_edit_class", selector: clsBtn.getAttribute("data-edit-class") }, "*"); return; }'
			+ '  var tokBtn = e.target.closest("[data-token]");'
			+ '  if (tokBtn) { window.parent.postMessage({ type: "uf_wb_focus_token", token: tokBtn.getAttribute("data-token"), group: tokBtn.getAttribute("data-token-group") || "colors" }, "*"); }'
			+ '});'
			+ '</script>'
			+ '</body></html>';
	}

	function buildBlocksElementsDoc() {
		var baseStyle = '*,*::before,*::after{box-sizing:border-box;}'
			+ 'body{margin:0;font-family:var(--font-sans,system-ui,-apple-system,sans-serif);color:var(--contrast,#111827);background:#ffffff;line-height:1.55;}'
			+ '.be-empty{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:48px 24px;text-align:center;}'
			+ '.be-empty__inner{max-width:440px;}'
			+ '.be-empty__icon{width:56px;height:56px;margin:0 auto 18px;border-radius:14px;background:#f3f4f6;border:1px solid #e5e7eb;display:flex;align-items:center;justify-content:center;color:#3858e9;}'
			+ '.be-empty h2{margin:0 0 8px;font-size:20px;font-weight:700;color:#111827;}'
			+ '.be-empty p{margin:0 0 22px;font-size:14px;color:#6b7280;line-height:1.6;}'
			+ '.be-empty__actions{display:flex;flex-wrap:wrap;gap:10px;justify-content:center;}'
			+ '.be-btn-primary{border:0;background:#3858e9;color:#fff;font-size:13px;font-weight:600;padding:10px 20px;border-radius:999px;cursor:pointer;font-family:inherit;}'
			+ '.be-btn-primary:hover{filter:brightness(0.92);}'
			+ '.be-btn-ghost{border:1px solid #d1d5db;background:#fff;color:#374151;font-size:13px;font-weight:500;padding:10px 18px;border-radius:999px;cursor:pointer;font-family:inherit;}'
			+ '.be-btn-ghost:hover{background:#f9fafb;color:#111827;}'
			+ '.be-stage-grid{padding:24px 32px 64px;display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:28px 24px;align-items:start;}'
			+ '.be-item{display:flex;flex-direction:column;gap:12px;min-width:0;padding-bottom:24px;border-bottom:1px solid var(--border,#e5e7eb);}'
			+ '.be-item--full{grid-column:1 / -1;}'
			+ '.be-item__bar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;}'
			+ '.be-item__title{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}'
			+ '.be-item__title strong{font-size:13px;font-weight:600;color:var(--contrast,#111827);}'
			+ '.be-pill{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:10.5px;font-weight:600;}'
			+ '.be-pill--unsynced{background:#eff6ff;color:#1d4ed8;}'
			+ '.be-pill--cat{background:var(--base-2,#f3f4f6);color:var(--contrast-2,#4b5563);}'
			+ '.be-pill--gb{background:#ecfdf5;color:#047857;}'
			+ '.be-item__actions{display:flex;gap:12px;flex-wrap:wrap;}'
			+ '.be-link-btn{border:0;background:transparent;padding:0;font-size:12px;font-weight:500;color:var(--contrast-3,#6b7280);cursor:pointer;font-family:inherit;}'
			+ '.be-link-btn:hover{color:var(--contrast,#111827);text-decoration:underline;text-underline-offset:3px;}'
			+ '.be-link-btn--primary{color:var(--accent,#2563eb);}'
			+ '.be-link-btn--danger:hover{color:#dc2626;}'
			+ '.be-item__canvas{width:100%;min-width:0;}'
			+ '.be-item__canvas--intrinsic{width:fit-content;max-width:100%;}';

		if ( state.elements.length === 0 ) {
			return '<!doctype html><html><head><meta charset="utf-8">'
				+ '<style>' + baseStyle + '</style>'
				+ '<style id="uf-wb-live-css">' + compileLiveCss() + '</style>'
				+ '</head><body>'
				+ '<div class="be-empty"><div class="be-empty__inner">'
				+   '<div class="be-empty__icon"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 17.5h7M17.5 14v7"/></svg></div>'
				+   '<h2>No Blocks Elements yet</h2>'
				+   '<p>Blocks Elements are unsynced reusable components built in the Block Editor. Each insert detaches cleanly so per-page edits stay isolated.</p>'
				+   '<div class="be-empty__actions">'
				+     '<button type="button" class="be-btn-primary" data-action="add">+ Add Blocks Elements</button>'
				+     '<button type="button" class="be-btn-ghost" data-action="starters">Load Starter Elements</button>'
				+   '</div>'
				+ '</div></div>'
				+ '<script>'
				+ 'document.addEventListener("click", function(e){'
				+ '  var btn = e.target.closest("[data-action]");'
				+ '  if (!btn) return;'
				+ '  var act = btn.getAttribute("data-action");'
				+ '  if (act === "add") window.parent.postMessage({ type: "uf_wb_add_element" }, "*");'
				+ '  if (act === "starters") window.parent.postMessage({ type: "uf_wb_load_starters" }, "*");'
				+ '});'
				+ '</script>'
				+ '</body></html>';
		}

		var items = state.elements.map( function ( el ) {
			var raw = String( el.blocks || '' );
			var isGbV2 = raw.indexOf( 'wp:generateblocks/' ) !== -1;
			var cat = String( el.category || 'Element' ).toLowerCase();
			var isFull = cat === 'layout' || cat === 'section' || raw.indexOf( '"section"' ) !== -1 || raw.indexOf( 'wpids-nav' ) !== -1 || raw.indexOf( 'wpids-footer' ) !== -1;
			return '<div class="be-item' + ( isFull ? ' be-item--full' : '' ) + '">'
				+ '<div class="be-item__bar">'
				+   '<div class="be-item__title">'
				+     '<strong>' + escHtml( el.label ) + '</strong>'
				+     ( isGbV2 ? '<span class="be-pill be-pill--gb">GB v2</span>' : '' )
				+     '<span class="be-pill be-pill--unsynced">Unsynced</span>'
				+     '<span class="be-pill be-pill--cat">' + escHtml( el.category || 'Element' ) + '</span>'
				+   '</div>'
				+   '<div class="be-item__actions">'
				+     '<button type="button" class="be-link-btn be-link-btn--primary" data-el-action="edit" data-el-id="' + escHtml( el.id ) + '">Edit</button>'
				+     '<button type="button" class="be-link-btn" data-el-action="copy" data-el-id="' + escHtml( el.id ) + '">Copy</button>'
				+     '<button type="button" class="be-link-btn be-link-btn--danger" data-el-action="delete" data-el-id="' + escHtml( el.id ) + '">Delete</button>'
				+   '</div>'
				+ '</div>'
				+ '<div class="be-item__canvas' + ( isFull ? '' : ' be-item__canvas--intrinsic' ) + '">' + ( el.rendered || el.blocks || '' ) + '</div>'
				+ '</div>';
		} ).join( '' );

		return '<!doctype html><html><head><meta charset="utf-8">'
			+ '<style>' + buildBridgeHeadCss() + '</style>'
			+ '<style>' + baseStyle + '</style>'
			+ '<style id="uf-wb-canonical-fallback">' + compileCanonicalFallbackCss() + '</style>'
			+ '<style id="uf-wb-live-css">' + compileLiveCss() + '</style>'
			+ '<style id="uf-wb-dark-css">' + buildDarkModeCss() + '</style>'
			+ '</head><body class="' + ( state.darkPreview ? 'dark' : '' ) + '">'
			+ '<div class="be-stage-grid">' + items + '</div>'
			+ '<script>'
			+ 'document.addEventListener("click", function(e){'
			+ '  var btn = e.target.closest("[data-el-action]");'
			+ '  if (!btn) return;'
			+ '  window.parent.postMessage({ type: "uf_wb_element_action", action: btn.getAttribute("data-el-action"), id: Number(btn.getAttribute("data-el-id")) }, "*");'
			+ '});'
			+ '</script>'
			+ '</body></html>';
	}

	function pushLiveCssToFrames() {
		var css = compileLiveCss();
		[ 'uf-wb-nuance-frame', 'uf-wb-template-frame', 'uf-wb-site-frame' ].forEach( function ( id ) {
			var frame = document.getElementById( id );
			if ( ! frame ) return;
			try {
				var doc = frame.contentDocument;
				if ( ! doc || ! doc.head ) return;
				var tag = doc.getElementById( 'uf-wb-live-css' );
				if ( ! tag ) {
					tag = doc.createElement( 'style' );
					tag.id = 'uf-wb-live-css';
					doc.head.appendChild( tag );
				}
				tag.textContent = css;
			} catch ( err ) {
				// Ignore cross-origin edge cases.
			}
		} );
	}

	function getActiveTemplate() {
		for ( var i = 0; i < state.themeTemplates.length; i++ ) {
			if ( state.themeTemplates[ i ].slug === state.activeTemplateSlug ) {
				return state.themeTemplates[ i ];
			}
		}
		return state.themeTemplates[ 0 ] || null;
	}

	function buildTemplatePreviewUrl( tpl ) {
		if ( ! tpl || ! tpl.preview_url ) return '';
		var url = tpl.preview_url;
		if ( state.tplWithChrome && tpl.is_content_template ) {
			url += ( url.indexOf( '?' ) !== -1 ? '&' : '?' ) + 'ctx=1';
		}
		return url;
	}

	function removeTemplateOverlays() {
		var oldBanner = document.getElementById( 'uf-tpl-override-banner' );
		if ( oldBanner ) oldBanner.remove();
		var oldDrawer = document.getElementById( 'uf-tpl-inspector-drawer' );
		if ( oldDrawer ) oldDrawer.remove();
	}

	function renderTemplateOverlays( activeTpl, tplFrame ) {
		removeTemplateOverlays();
		if ( ! activeTpl || ! tplFrame || ! tplFrame.parentElement ) return;
		var framesWrap = tplFrame.parentElement;

		if ( activeTpl.source === 'inlay' && activeTpl.inlay_edit_url ) {
			var banner = document.createElement( 'div' );
			banner.id = 'uf-tpl-override-banner';
			banner.className = 'uf-tpl-override-banner';
			banner.innerHTML = '<span>This template is overridden by Inlay Element: <strong>' + escHtml( activeTpl.inlay_title || 'Inlay' ) + '</strong></span>'
				+ '<a class="uf-tpl-override-link" href="' + escHtml( activeTpl.inlay_edit_url ) + '" target="_blank" rel="noopener">Edit Inlay</a>';
			framesWrap.parentElement.insertBefore( banner, framesWrap );
		}

		if ( state.tplInspectOpen ) {
			var drawer = document.createElement( 'div' );
			drawer.id = 'uf-tpl-inspector-drawer';
			drawer.className = 'uf-tpl-inspector';
			var scaffoldBtn = activeTpl.has_child_file
				? '<span class="uf-wb-status-pill is-active">Active in Child Theme</span>'
				: ( activeTpl.can_scaffold
					? '<button type="button" class="components-button is-primary" id="uf-tpl-scaffold-btn">Scaffold to Child Theme</button>'
					: '<span class="uf-tpl-readonly-note">' + ( data.isReadOnly ? 'Read-only server (DISALLOW_FILE_MODS). Copy PHP to deploy via Git/SFTP.' : 'Activate a GeneratePress child theme to scaffold this file.' ) + '</span>' );
			drawer.innerHTML = ''
				+ '<div class="uf-tpl-inspector__head">'
				+   '<div><strong>' + escHtml( activeTpl.child_file_rel || '' ) + '</strong><span>' + escHtml( activeTpl.has_child_file ? 'Loaded from Child Theme' : 'Starter Blueprint (read-only)' ) + '</span></div>'
				+   '<div class="uf-tpl-inspector__actions">'
				+     '<button type="button" class="components-button is-secondary" id="uf-tpl-copy-php">Copy PHP</button>'
				+     scaffoldBtn
				+     '<button type="button" class="components-button is-secondary" id="uf-tpl-close-inspect">Close</button>'
				+   '</div>'
				+ '</div>'
				+ '<pre class="uf-tpl-inspector__code">' + escHtml( activeTpl.source_code || '' ) + '</pre>';
			framesWrap.parentElement.insertBefore( drawer, framesWrap.nextSibling );

			var closeBtn = document.getElementById( 'uf-tpl-close-inspect' );
			if ( closeBtn ) {
				closeBtn.addEventListener( 'click', function () {
					state.tplInspectOpen = false;
					renderCanvasLens();
				} );
			}
			var copyBtn = document.getElementById( 'uf-tpl-copy-php' );
			if ( copyBtn ) {
				copyBtn.addEventListener( 'click', function () {
					if ( navigator.clipboard ) navigator.clipboard.writeText( activeTpl.source_code || '' );
					showToast( 'Copied ' + ( activeTpl.child_file_rel || 'template' ) + ' PHP.' );
				} );
			}
			var scafBtn = document.getElementById( 'uf-tpl-scaffold-btn' );
			if ( scafBtn ) {
				scafBtn.addEventListener( 'click', function () {
					scafBtn.disabled = true;
					apiPost( data.scaffoldTemplatePath, { slug: activeTpl.slug } ).then( function ( res ) {
						scafBtn.disabled = false;
						if ( res && res.success && Array.isArray( res.themeTemplates ) ) {
							state.themeTemplates = res.themeTemplates;
							renderCanvasLens();
							showToast( 'Created ' + activeTpl.child_file_rel + ' in child theme.' );
						} else {
							showToast( ( res && res.message ) ? res.message : 'Could not scaffold template file.', true );
						}
					} );
				} );
			}
		}
	}

	function renderCanvasLens() {
		var nuanceFrame = document.getElementById( 'uf-wb-nuance-frame' );
		var tplFrame = document.getElementById( 'uf-wb-template-frame' );
		var siteFrame = document.getElementById( 'uf-wb-site-frame' );
		var subbar = document.getElementById( 'uf-wb-subbar' );
		var urlBar = document.getElementById( 'uf-wb-browser-url' );
		var modeNuance = document.getElementById( 'uf-wb-mode-nuance' );
		var modeSite = document.getElementById( 'uf-wb-mode-site' );

		if ( modeNuance ) modeNuance.classList.toggle( 'is-active', state.canvasMode === 'nuance' );
		if ( modeSite ) modeSite.classList.toggle( 'is-active', state.canvasMode === 'site' );

		document.querySelectorAll( '[data-wb-lens]' ).forEach( function ( link ) {
			link.classList.toggle( 'is-active', link.getAttribute( 'data-wb-lens' ) === state.lens );
		} );

		if ( state.canvasMode === 'site' ) {
			removeTemplateOverlays();
			if ( nuanceFrame ) nuanceFrame.hidden = true;
			if ( tplFrame ) tplFrame.hidden = true;
			if ( subbar ) subbar.hidden = true;
			if ( siteFrame ) {
				siteFrame.hidden = false;
				if ( ! state.siteLoaded ) {
					state.siteLoaded = true;
					siteFrame.src = data.sitePreviewUrl;
				}
			}
			if ( urlBar ) urlBar.textContent = data.siteDisplayUrl;
			return;
		}

		if ( siteFrame ) siteFrame.hidden = true;

		if ( state.lens === 'theme_templates' ) {
			if ( nuanceFrame ) nuanceFrame.hidden = true;
			if ( tplFrame ) tplFrame.hidden = false;
			renderThemeTemplatesSubbar( subbar );
			var activeTpl = getActiveTemplate();
			if ( activeTpl && tplFrame ) {
				var targetUrl = buildTemplatePreviewUrl( activeTpl );
				if ( tplFrame.getAttribute( 'data-loaded-url' ) !== targetUrl ) {
					tplFrame.setAttribute( 'data-loaded-url', targetUrl );
					tplFrame.src = targetUrl;
				}
				if ( urlBar ) urlBar.textContent = activeTpl.display_url || ( data.siteDisplayUrl + ' (' + activeTpl.label + ')' );
				renderTemplateOverlays( activeTpl, tplFrame );
			}
			return;
		}

		removeTemplateOverlays();
		if ( tplFrame ) tplFrame.hidden = true;
		if ( nuanceFrame ) nuanceFrame.hidden = false;

		if ( state.lens === 'blocks_elements' ) {
			if ( subbar ) {
				subbar.hidden = false;
				var countLabel = state.elements.length > 0
					? state.elements.length + ( state.elements.length === 1 ? ' unsynced element' : ' unsynced elements' )
					: 'Blocks Elements (GB v2)';
				subbar.innerHTML = ''
					+ '<div class="uf-wb-subbar__chips"><span class="uf-wb-subbar__count">' + escHtml( countLabel ) + '</span></div>'
					+ '<div class="uf-wb-subbar__actions">'
					+   '<button type="button" class="uf-wb-tpl-chip' + ( state.darkPreview ? ' is-active' : '' ) + '" id="uf-wb-subbar-dark-toggle">' + ( state.darkPreview ? 'Dark' : 'Light' ) + '</button>'
					+   '<a class="components-button is-primary" href="' + escHtml( data.addElementUrl ) + '">Add element</a>'
					+ '</div>';
				var beDark = document.getElementById( 'uf-wb-subbar-dark-toggle' );
				if ( beDark ) {
					beDark.addEventListener( 'click', function () {
						state.darkPreview = ! state.darkPreview;
						applyDarkPreviewToAllFrames();
					} );
				}
			}
			if ( nuanceFrame ) nuanceFrame.srcdoc = buildBlocksElementsDoc();
			if ( urlBar ) urlBar.textContent = data.siteDisplayUrl + ' (Blocks Elements)';
			return;
		}

		// Default: Design System lens
		if ( subbar ) subbar.hidden = true;
		if ( nuanceFrame ) nuanceFrame.srcdoc = buildDesignSystemDoc();
		if ( urlBar ) urlBar.textContent = data.siteDisplayUrl + ' (Nuance)';
	}

	function renderThemeTemplatesSubbar( subbar ) {
		if ( ! subbar ) return;
		var activeTpl = getActiveTemplate();
		var isAll = ! activeTpl || activeTpl.slug === 'all';
		var optionsHtml = state.themeTemplates.map( function ( tpl ) {
			var suffix = tpl.source === 'inlay' ? ' (Inlay)' : ( tpl.source === 'child_theme' ? ' (Child PHP)' : '' );
			var sel = activeTpl && tpl.slug === activeTpl.slug ? ' selected' : '';
			return '<option value="' + escHtml( tpl.slug ) + '"' + sel + '>' + escHtml( tpl.label + suffix ) + '</option>';
		} ).join( '' );

		var rightHtml = '';
		if ( isAll ) {
			var count = Math.max( 0, state.themeTemplates.length - 1 );
			rightHtml = '<span class="uf-wb-subbar__count">' + escHtml( count + ' templates' ) + '</span>'
				+ '<button type="button" class="uf-wb-tpl-chip' + ( state.darkPreview ? ' is-active' : '' ) + '" id="uf-wb-subbar-dark-toggle">' + ( state.darkPreview ? 'Dark' : 'Light' ) + '</button>';
		} else {
			var statusLabel = 'GP Default';
			var statusCls = 'is-muted';
			if ( activeTpl.source === 'inlay' ) {
				statusLabel = 'Inlay Override';
				statusCls = 'is-warn';
			} else if ( activeTpl.source === 'child_theme' ) {
				statusLabel = 'Child Theme PHP';
				statusCls = 'is-active';
			}
			var chromeBtn = activeTpl.is_content_template
				? '<button type="button" class="uf-wb-tpl-chip' + ( state.tplWithChrome ? ' is-active' : '' ) + '" id="uf-tpl-chrome-toggle">Header/Footer</button>'
				: '';
			rightHtml = '<span class="uf-wb-status-pill ' + statusCls + '">' + escHtml( statusLabel ) + '</span>'
				+ '<button type="button" class="uf-wb-tpl-chip' + ( state.darkPreview ? ' is-active' : '' ) + '" id="uf-wb-subbar-dark-toggle">' + ( state.darkPreview ? 'Dark' : 'Light' ) + '</button>'
				+ chromeBtn
				+ '<button type="button" class="components-button is-secondary" id="uf-tpl-inspect-toggle">' + ( state.tplInspectOpen ? 'Hide PHP' : 'Inspect PHP' ) + '</button>'
				+ '<a class="components-button is-secondary" href="' + escHtml( activeTpl.customize_url ) + '" target="_blank" rel="noopener">' + ( activeTpl.has_inlay ? 'Edit Inlay' : 'Override with Inlay' ) + '</a>';
		}

		subbar.hidden = false;
		subbar.innerHTML = ''
			+ '<div class="uf-wb-subbar__chips">'
			+   '<select id="uf-tpl-select" class="uf-editor-select uf-tpl-select" aria-label="Select template">' + optionsHtml + '</select>'
			+ '</div>'
			+ '<div class="uf-wb-subbar__actions">' + rightHtml + '</div>';

		var tplSelect = document.getElementById( 'uf-tpl-select' );
		if ( tplSelect ) {
			tplSelect.addEventListener( 'change', function () {
				state.activeTemplateSlug = tplSelect.value;
				if ( state.activeTemplateSlug === 'all' ) {
					state.tplInspectOpen = false;
				}
				renderCanvasLens();
			} );
		}
		var tplDark = document.getElementById( 'uf-wb-subbar-dark-toggle' );
		if ( tplDark ) {
			tplDark.addEventListener( 'click', function () {
				state.darkPreview = ! state.darkPreview;
				applyDarkPreviewToAllFrames();
			} );
		}
		var chromeToggle = document.getElementById( 'uf-tpl-chrome-toggle' );
		if ( chromeToggle ) {
			chromeToggle.addEventListener( 'click', function () {
				state.tplWithChrome = ! state.tplWithChrome;
				renderCanvasLens();
			} );
		}
		var inspectToggle = document.getElementById( 'uf-tpl-inspect-toggle' );
		if ( inspectToggle ) {
			inspectToggle.addEventListener( 'click', function () {
				state.tplInspectOpen = ! state.tplInspectOpen;
				renderCanvasLens();
			} );
		}
	}

	function refreshStyleBookFrame() {
		if ( state.canvasMode === 'nuance' && state.lens === 'design_system' ) {
			renderCanvasLens();
		} else {
			pushLiveCssToFrames();
		}
	}

	function showToast( msg, isError ) {
		var box = document.getElementById( 'uf-wb-toast' );
		if ( ! box ) return;
		box.textContent = msg;
		box.className = 'uf-wb-toast' + ( isError ? ' is-error' : '' );
		box.hidden = false;
		clearTimeout( showToast._t );
		showToast._t = setTimeout( function () { box.hidden = true; }, 2600 );
	}

	function updateSaveBtn() {
		var btn = document.getElementById( 'uf-wb-top-save' );
		if ( ! btn ) return;
		var dirty = state.dirtyStyle || state.dirtyTokens;
		btn.classList.toggle( 'is-dirty', dirty );
	}

	function apiPost( path, payload ) {
		return fetch( data.restRoot + path.replace( /^\//, '' ), {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': data.restNonce,
			},
			body: JSON.stringify( payload ),
		} ).then( function ( r ) { return r.json(); } );
	}

	function appendCssDecl( existing, prop, val ) {
		var cleanVal = ( val || '' ).trim();
		if ( ! cleanVal ) return existing || '';
		var lines = ( existing || '' )
			.split( /\r?\n/ )
			.map( function ( l ) { return l.trim(); } )
			.filter( Boolean );
		var prefix = prop.toLowerCase() + ':';
		var replaced = false;
		lines = lines.map( function ( l ) {
			if ( l.toLowerCase().indexOf( prefix ) === 0 ) {
				replaced = true;
				return prop + ': ' + cleanVal + ';';
			}
			return l;
		} );
		if ( ! replaced ) {
			lines.push( prop + ': ' + cleanVal + ';' );
		}
		return lines.join( '\n' );
	}

	function getCssProp( cssText, prop ) {
		var re = new RegExp( '(?:^|[;\\n])\\s*' + prop.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '\\s*:\\s*([^;\\n]+)', 'i' );
		var m = ( cssText || '' ).match( re );
		return m ? m[ 1 ].trim() : '';
	}

	function findBySelector( sel ) {
		for ( var i = 0; i < state.classes.length; i++ ) {
			if ( state.classes[ i ].selector === sel ) {
				return state.classes[ i ];
			}
		}
		return null;
	}

	function openStyleEditor( entry ) {
		state.sidebarTab = 'styles';
		state.editing = Object.assign( {
			selector: '.uf-new-style',
			name: 'uf-new-style',
			label: 'New Style',
			category: 'General',
			source: 'lexicon',
			css: '',
			description: '',
		}, entry || {} );
		state.dirtyStyle = false;
		renderSidebar();
		updateSaveBtn();
	}

	function saveActiveStyle() {
		if ( ! state.editing || ! state.editing.selector.trim() ) {
			showToast( 'Selector is required.', true );
			return Promise.resolve();
		}
		var prevEntry = findBySelector( state.editing.selector.trim() );
		var cssChanged = ! prevEntry || ( String( prevEntry.css || '' ).trim() !== String( state.editing.css || '' ).trim() );
		return apiPost( data.saveStylePath, {
			action: 'upsert',
			selector: state.editing.selector.trim(),
			name: state.editing.name || state.editing.selector.trim().replace( /^\.+/, '' ),
			label: state.editing.label || state.editing.selector.trim(),
			category: state.editing.category || 'General',
			data: cssChanged ? {} : ( state.editing.data || {} ),
			css: state.editing.css || '',
			targets: state.editing.targets || [],
			description: state.editing.description || '',
		} ).then( function ( res ) {
			if ( res && res.success ) {
				state.classes = res.classes || state.classes;
				state.dirtyStyle = false;
				pushLiveCssToFrames();
				renderSidebar();
				updateSaveBtn();
				showToast( 'Style saved.' );
			} else {
				showToast( ( res && res.message ) || 'Could not save style.', true );
			}
		} );
	}

	function deleteActiveStyle() {
		if ( ! state.editing || ! state.editing.name ) return;
		if ( ! window.confirm( 'Delete ' + state.editing.selector + '?' ) ) return;
		apiPost( data.saveStylePath, {
			action: 'delete',
			name: state.editing.name,
			selector: state.editing.selector,
		} ).then( function ( res ) {
			if ( res && res.success ) {
				state.classes = res.classes || [];
				state.editing = null;
				state.dirtyStyle = false;
				pushLiveCssToFrames();
				renderSidebar();
				updateSaveBtn();
				showToast( 'Style deleted.' );
			}
		} );
	}

	function saveAllTokens() {
		return apiPost( data.saveTokensPath, {
			colors: state.tokens.colors,
			typography: state.tokens.typography,
			spacing: state.tokens.spacing,
		} ).then( function ( res ) {
			if ( res && res.success ) {
				if ( res.nuance_hash ) state.nuanceHash = res.nuance_hash;
				state.dirtyTokens = false;
				refreshStyleBookFrame();
				pushLiveCssToFrames();
				updateSaveBtn();
				showToast( 'Design Tokens saved.' );
			} else {
				showToast( 'Could not save tokens.', true );
			}
		} );
	}

	function renderSidebar() {
		var body = document.getElementById( 'uf-wb-sidebar-body' );
		var tabStyles = document.getElementById( 'uf-wb-tab-styles' );
		var tabTokens = document.getElementById( 'uf-wb-tab-tokens' );
		if ( ! body ) return;

		if ( tabStyles ) tabStyles.classList.toggle( 'is-active', state.sidebarTab === 'styles' );
		if ( tabTokens ) tabTokens.classList.toggle( 'is-active', state.sidebarTab === 'tokens' );

		if ( state.sidebarTab === 'tokens' ) {
			renderTokensSidebar( body );
			return;
		}

		if ( state.editing ) {
			renderStyleEditor( body );
			return;
		}

		renderStylesList( body );
	}

	function renderStylesList( body ) {
		var cats = {};
		var lexCount = 0;
		var nuaCount = 0;
		state.classes.forEach( function ( c ) {
			if ( c.category ) cats[ c.category ] = true;
			if ( c.source === 'nuance' ) nuaCount++; else lexCount++;
		} );

		var filtered = state.classes.filter( function ( c ) {
			if ( state.category && c.category !== state.category ) return false;
			if ( state.search ) {
				var q = state.search.toLowerCase();
				return ( c.selector || '' ).toLowerCase().indexOf( q ) !== -1
					|| ( c.label || '' ).toLowerCase().indexOf( q ) !== -1;
			}
			return true;
		} );

		var catOpts = '<option value="">All categories</option>' + Object.keys( cats ).sort().map( function ( cat ) {
			return '<option value="' + escHtml( cat ) + '"' + ( state.category === cat ? ' selected' : '' ) + '>' + escHtml( cat ) + '</option>';
		} ).join( '' );

		var rows = filtered.map( function ( item ) {
			var icon = ( item.selector || '' ).indexOf( '.' ) === 0 ? '.' : 'T';
			return '<button type="button" class="uf-wb-style-item" data-sel="' + escHtml( item.selector ) + '">'
				+ '<span class="uf-wb-style-item__left">'
				+   '<span class="uf-wb-dot-icon">' + icon + '</span>'
				+   '<span class="uf-wb-style-item__name">' + escHtml( item.selector ) + '</span>'
				+ '</span>'
				+ '<span class="uf-wb-style-item__badge">' + escHtml( item.source || 'lexicon' ) + '</span>'
				+ '</button>';
		} ).join( '' );

		body.innerHTML = ''
			+ '<div class="uf-wb-search-row">'
			+   '<input type="text" id="uf-wb-style-search" placeholder="Search styles..." value="' + escHtml( state.search ) + '" />'
			+   '<select id="uf-wb-style-cat">' + catOpts + '</select>'
			+ '</div>'
			+ '<div class="uf-wb-counts">'
			+   '<span>All <strong>' + state.classes.length + '</strong></span>'
			+   '<span>Lexicon <strong>' + lexCount + '</strong></span>'
			+   '<span>Nuance <strong>' + nuaCount + '</strong></span>'
			+ '</div>'
			+ '<div class="uf-wb-new-row uf-wb-new-row--single">'
			+   '<button type="button" class="components-button is-primary uf-wb-pill-btn" id="uf-wb-new-style">New style</button>'
			+ '</div>'
			+ '<div class="uf-wb-style-list">'
			+   ( rows || '<p class="description">No matching styles.</p>' )
			+ '</div>';

		var searchEl = document.getElementById( 'uf-wb-style-search' );
		if ( searchEl ) {
			searchEl.addEventListener( 'input', function ( e ) {
				state.search = e.target.value;
				renderStylesList( body );
				var refocused = document.getElementById( 'uf-wb-style-search' );
				if ( refocused ) {
					refocused.focus();
					refocused.setSelectionRange( refocused.value.length, refocused.value.length );
				}
			} );
		}

		var catEl = document.getElementById( 'uf-wb-style-cat' );
		if ( catEl ) {
			catEl.addEventListener( 'change', function ( e ) {
				state.category = e.target.value;
				renderStylesList( body );
			} );
		}

		var newBtn = document.getElementById( 'uf-wb-new-style' );
		if ( newBtn ) {
			newBtn.addEventListener( 'click', function () {
				openStyleEditor( { selector: '.uf-new-style', name: '', label: 'New Style', category: 'General', css: '' } );
			} );
		}

		body.querySelectorAll( '.uf-wb-style-item' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var found = findBySelector( btn.getAttribute( 'data-sel' ) );
				if ( found ) openStyleEditor( found );
			} );
		} );
	}

	function renderStyleEditor( body ) {
		var ed = state.editing;
		var allTokenKeys = []
			.concat( Object.keys( state.tokens.colors ) )
			.concat( Object.keys( state.tokens.typography ) )
			.concat( Object.keys( state.tokens.spacing ) );

		var chips = allTokenKeys.slice( 0, 16 ).map( function ( tk ) {
			return '<button type="button" data-chip="' + escHtml( tk ) + '">' + escHtml( tk ) + '</button>';
		} ).join( '' );

		body.innerHTML = ''
			+ '<div class="uf-wb-editor-header">'
			+   '<button type="button" class="uf-wb-back-btn" id="uf-wb-ed-back">&larr; All Styles</button>'
			+   '<span class="uf-wb-style-item__badge">' + escHtml( ed.source || 'lexicon' ) + '</span>'
			+ '</div>'
			+ '<div class="uf-wb-field"><label>Selector</label><input type="text" id="uf-wb-ed-selector" value="' + escHtml( ed.selector ) + '" /></div>'
			+ '<div class="uf-wb-visual-grid">'
			+   '<div class="uf-wb-field"><label>Label</label><input type="text" id="uf-wb-ed-label" value="' + escHtml( ed.label ) + '" /></div>'
			+   '<div class="uf-wb-field"><label>Category</label><input type="text" id="uf-wb-ed-cat" value="' + escHtml( ed.category ) + '" /></div>'
			+ '</div>'
			+ '<div class="uf-wb-field">'
			+   '<label>CSS Mode</label>'
			+   '<textarea id="uf-wb-ed-css" style="min-height:210px;" placeholder="padding: 1.5rem;\nbackground: var(--base-3);">' + escHtml( ed.css ) + '</textarea>'
			+   '<div class="uf-wb-token-chips">' + chips + '</div>'
			+   '<p class="description" style="margin:8px 0 0;font-size:11px;">Full GenerateBlocks visual controls and live CSS Mode sync automatically in the Block Editor Lexicon sidebar.</p>'
			+ '</div>'
			+ '<div class="uf-wb-editor-actions">'
			+   '<button type="button" class="components-button is-primary" id="uf-wb-ed-save">Save Style</button>'
			+   '<button type="button" class="components-button is-secondary" id="uf-wb-ed-delete">Delete</button>'
			+ '</div>';

		document.getElementById( 'uf-wb-ed-back' ).addEventListener( 'click', function () {
			state.editing = null;
			state.dirtyStyle = false;
			renderSidebar();
			updateSaveBtn();
		} );

		document.getElementById( 'uf-wb-ed-selector' ).addEventListener( 'input', function ( e ) {
			state.editing.selector = e.target.value;
			state.dirtyStyle = true;
			pushLiveCssToFrames();
			updateSaveBtn();
		} );
		document.getElementById( 'uf-wb-ed-label' ).addEventListener( 'input', function ( e ) {
			state.editing.label = e.target.value;
			state.dirtyStyle = true;
			updateSaveBtn();
		} );
		document.getElementById( 'uf-wb-ed-cat' ).addEventListener( 'input', function ( e ) {
			state.editing.category = e.target.value;
			state.dirtyStyle = true;
			updateSaveBtn();
		} );

		var cssTa = document.getElementById( 'uf-wb-ed-css' );
		if ( cssTa ) {
			cssTa.addEventListener( 'input', function ( e ) {
				state.editing.css = e.target.value;
				state.dirtyStyle = true;
				pushLiveCssToFrames();
				updateSaveBtn();
			} );
		}

		body.querySelectorAll( '[data-chip]' ).forEach( function ( chip ) {
			chip.addEventListener( 'click', function () {
				var tk = chip.getAttribute( 'data-chip' );
				state.editing.css = ( state.editing.css ? state.editing.css + ' ' : '' ) + 'var(' + tk + ')';
				state.dirtyStyle = true;
				if ( cssTa ) cssTa.value = state.editing.css;
				pushLiveCssToFrames();
				updateSaveBtn();
			} );
		} );

		document.getElementById( 'uf-wb-ed-save' ).addEventListener( 'click', saveActiveStyle );
		document.getElementById( 'uf-wb-ed-delete' ).addEventListener( 'click', deleteActiveStyle );
	}

	function parseNumericUnit( val ) {
		var m = String( val || '' ).trim().match( /^(-?\d+(?:\.\d+)?)(px|rem|em|%|vw|vh|ch)$/ );
		return m ? { num: m[ 1 ], unit: m[ 2 ] } : null;
	}

	function renderTokensSidebar( body ) {
		var groups = [
			{ id: 'colors', label: 'Colors', isColor: true },
			{ id: 'typography', label: 'Typography', isColor: false },
			{ id: 'spacing', label: 'Spacing & Radius', isColor: false },
		];

		var visibleGroups = groups.filter( function ( g ) {
			if ( state.tokenFilter === 'colors' ) return g.isColor;
			if ( state.tokenFilter === 'values' ) return ! g.isColor;
			return true;
		} );

		var allCollapsed = visibleGroups.every( function ( g ) { return !!state.collapsedGroups[ g.id ]; } );

		var toolbarHtml = ''
			+ '<div class="uf-tok-toolbar">'
			+   '<div class="uf-tok-toolbar__icons">'
			+     '<button type="button" class="uf-tok-icon-btn" id="uf-tok-toggle-all" title="' + ( allCollapsed ? 'Expand all' : 'Collapse all' ) + '">'
			+       '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="' + ( allCollapsed ? '6 9 12 15 18 9' : '18 15 12 9 6 15' ) + '"/></svg>'
			+     '</button>'
			+     '<button type="button" class="uf-tok-icon-btn' + ( state.tokenSearchOpen ? ' is-active' : '' ) + '" id="uf-tok-toggle-search" title="Search tokens">'
			+       '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>'
			+     '</button>'
			+     '<button type="button" class="uf-tok-root-btn' + ( state.tokenRawMode ? ' is-active' : '' ) + '" id="uf-tok-toggle-raw" title="View compiled :root CSS">:root</button>'
			+   '</div>'
			+   '<div class="uf-tok-filter-pills">'
			+     '<button type="button" data-tok-filter="all" class="' + ( state.tokenFilter === 'all' ? 'is-active' : '' ) + '">All</button>'
			+     '<button type="button" data-tok-filter="colors" class="' + ( state.tokenFilter === 'colors' ? 'is-active' : '' ) + '">Colors</button>'
			+     '<button type="button" data-tok-filter="values" class="' + ( state.tokenFilter === 'values' ? 'is-active' : '' ) + '">Values</button>'
			+   '</div>'
			+ '</div>';

		var searchHtml = state.tokenSearchOpen
			? '<div class="uf-tok-search-box"><input type="text" id="uf-tok-search-inp" placeholder="Filter tokens..." value="' + escHtml( state.tokenSearch ) + '" /></div>'
			: '';

		var ctaHtml = ''
			+ '<div class="uf-wb-new-row">'
			+   '<button type="button" class="components-button is-primary uf-wb-pill-btn" id="uf-tok-new-btn">New token</button>'
			+   '<button type="button" class="uf-wb-ghost-link" id="uf-tok-save-inline">Save tokens</button>'
			+ '</div>';

		var newDrawerHtml = '';
		if ( state.addingToken ) {
			newDrawerHtml = ''
				+ '<div class="uf-tok-item is-open" style="margin-bottom:14px;">'
				+   '<div class="uf-tok-drawer" style="border-top:0;">'
				+     '<div><label>Group</label><select id="uf-new-tok-group"><option value="colors">Colors</option><option value="typography">Typography</option><option value="spacing">Spacing &amp; Radius</option></select></div>'
				+     '<div><label>Token Name</label><input type="text" id="uf-new-tok-name" placeholder="--brand-primary" /></div>'
				+     '<div><label>Value</label><input type="text" id="uf-new-tok-val" placeholder="#3858e9 or 1.5rem" /></div>'
				+     '<div class="uf-tok-drawer__foot">'
				+       '<button type="button" class="components-button is-primary" id="uf-new-tok-confirm">Add Token</button>'
				+       '<button type="button" class="uf-tok-copy-btn" id="uf-new-tok-cancel">Cancel</button>'
				+     '</div>'
				+   '</div>'
				+ '</div>';
		}

		if ( state.tokenRawMode ) {
			var rootLines = [];
			groups.forEach( function ( g ) {
				var map = state.tokens[ g.id ] || {};
				Object.keys( map ).forEach( function ( k ) {
					rootLines.push( '  ' + k + ': ' + map[ k ] + ';' );
				} );
			} );
			body.innerHTML = toolbarHtml + ctaHtml
				+ '<div class="uf-tok-raw-box"><textarea readonly>:root {\n' + escHtml( rootLines.join( '\n' ) ) + '\n}</textarea></div>';
			bindTokenToolbar( body, visibleGroups, allCollapsed );
			return;
		}

		var q = ( state.tokenSearch || '' ).toLowerCase();
		var groupsHtml = visibleGroups.map( function ( g ) {
			var map = state.tokens[ g.id ] || {};
			var keys = Object.keys( map ).filter( function ( k ) {
				if ( ! q ) return true;
				return k.toLowerCase().indexOf( q ) !== -1 || String( map[ k ] ).toLowerCase().indexOf( q ) !== -1;
			} );

			var itemsHtml = keys.map( function ( k ) {
				var val = map[ k ];
				var uid = g.id + ':' + k;
				var isOpen = state.expandedToken === uid;
				var displayName = k.replace( /^--/, '' );
				var rightHtml = '';

				if ( g.isColor ) {
					var hex = /^#[0-9a-fA-F]{6}$/.test( val ) ? val : '#2563eb';
					rightHtml = '<span class="uf-tok-swatch-wrap" style="background:' + escHtml( val ) + ';" title="' + escHtml( val ) + '">'
						+ '<input type="color" value="' + escHtml( hex ) + '" class="uf-tok-swatch-input" data-group="' + g.id + '" data-key="' + escHtml( k ) + '" />'
						+ '</span>';
				} else {
					var parsed = parseNumericUnit( val );
					if ( parsed ) {
						rightHtml = '<span class="uf-tok-unit-pill" onclick="event.stopPropagation();">'
							+ '<input type="text" value="' + escHtml( parsed.num ) + '" class="uf-tok-num-input" data-group="' + g.id + '" data-key="' + escHtml( k ) + '" data-unit="' + escHtml( parsed.unit ) + '" />'
							+ '<span>' + escHtml( parsed.unit ) + '</span>'
							+ '</span>';
					} else {
						rightHtml = '<span class="uf-tok-preview-text" title="' + escHtml( val ) + '">' + escHtml( val ) + '</span>';
					}
				}

				var drawerHtml = '';
				if ( isOpen ) {
					drawerHtml = ''
						+ '<div class="uf-tok-drawer">'
						+   '<div><label>CSS Variable</label><input type="text" class="uf-tok-edit-key" data-group="' + g.id + '" data-orig="' + escHtml( k ) + '" value="' + escHtml( k ) + '" /></div>'
						+   '<div><label>Value</label><input type="text" class="uf-tok-edit-val" data-group="' + g.id + '" data-key="' + escHtml( k ) + '" value="' + escHtml( val ) + '" /></div>'
						+   '<div class="uf-tok-drawer__foot">'
						+     '<button type="button" class="uf-tok-copy-btn" data-copy-var="var(' + escHtml( k ) + ')">Copy var()</button>'
						+     '<button type="button" class="uf-tok-del-link" data-del-group="' + g.id + '" data-del-key="' + escHtml( k ) + '">Delete</button>'
						+   '</div>'
						+ '</div>';
				}

				return '<div class="uf-tok-item' + ( isOpen ? ' is-open' : '' ) + '" data-uid="' + escHtml( uid ) + '">'
					+ '<div class="uf-tok-row" data-toggle-uid="' + escHtml( uid ) + '">'
					+   '<span class="uf-tok-name">' + escHtml( displayName ) + '</span>'
					+   '<span class="uf-tok-right">' + rightHtml + '</span>'
					+ '</div>'
					+ drawerHtml
					+ '</div>';
			} ).join( '' );

			var collapsedCls = state.collapsedGroups[ g.id ] ? ' is-collapsed' : '';
			return '<div class="uf-tok-group' + collapsedCls + '" data-group-wrap="' + g.id + '">'
				+ '<button type="button" class="uf-tok-group__toggle" data-group-toggle="' + g.id + '">'
				+   '<span class="uf-tok-group__title">'
				+     '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>'
				+     escHtml( g.label )
				+   '</span>'
				+ '</button>'
				+ '<div class="uf-tok-list">' + ( itemsHtml || '<p class="description" style="padding:4px 8px;margin:0;font-size:12px;">No tokens.</p>' ) + '</div>'
				+ '</div>';
		} ).join( '' );

		body.innerHTML = toolbarHtml + searchHtml + ctaHtml + newDrawerHtml + groupsHtml;
		bindTokenToolbar( body, visibleGroups, allCollapsed );

		// Bind group collapse toggles
		body.querySelectorAll( '[data-group-toggle]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var gid = btn.getAttribute( 'data-group-toggle' );
				state.collapsedGroups[ gid ] = ! state.collapsedGroups[ gid ];
				renderTokensSidebar( body );
			} );
		} );

		// Bind click-to-expand token rows
		body.querySelectorAll( '[data-toggle-uid]' ).forEach( function ( row ) {
			row.addEventListener( 'click', function ( e ) {
				if ( e.target.closest( '.uf-tok-swatch-wrap' ) || e.target.closest( '.uf-tok-unit-pill' ) ) return;
				var uid = row.getAttribute( 'data-toggle-uid' );
				state.expandedToken = ( state.expandedToken === uid ) ? '' : uid;
				renderTokensSidebar( body );
			} );
		} );

		// Bind circular color swatches (instant live update)
		body.querySelectorAll( '.uf-tok-swatch-input' ).forEach( function ( inp ) {
			inp.addEventListener( 'click', function ( e ) { e.stopPropagation(); } );
			inp.addEventListener( 'input', function () {
				var g = inp.getAttribute( 'data-group' );
				var k = inp.getAttribute( 'data-key' );
				state.tokens[ g ][ k ] = inp.value;
				inp.parentElement.style.background = inp.value;
				var item = inp.closest( '.uf-tok-item' );
				var drawerVal = item ? item.querySelector( '.uf-tok-edit-val' ) : null;
				if ( drawerVal ) drawerVal.value = inp.value;
				state.dirtyTokens = true;
				pushLiveCssToFrames();
				updateSaveBtn();
			} );
		} );

		// Bind inline numeric+unit split inputs (instant live update)
		body.querySelectorAll( '.uf-tok-num-input' ).forEach( function ( inp ) {
			inp.addEventListener( 'input', function () {
				var g = inp.getAttribute( 'data-group' );
				var k = inp.getAttribute( 'data-key' );
				var unit = inp.getAttribute( 'data-unit' );
				var nextVal = inp.value.trim() ? ( inp.value.trim() + unit ) : '';
				if ( nextVal ) {
					state.tokens[ g ][ k ] = nextVal;
					state.dirtyTokens = true;
					pushLiveCssToFrames();
					updateSaveBtn();
				}
			} );
		} );

		// Bind expanded drawer value/key editing, copy & delete
		body.querySelectorAll( '.uf-tok-edit-val' ).forEach( function ( inp ) {
			inp.addEventListener( 'input', function () {
				var g = inp.getAttribute( 'data-group' );
				var k = inp.getAttribute( 'data-key' );
				state.tokens[ g ][ k ] = inp.value.trim();
				var item = inp.closest( '.uf-tok-item' );
				var swatch = item ? item.querySelector( '.uf-tok-swatch-wrap' ) : null;
				if ( swatch ) swatch.style.background = inp.value.trim();
				var preview = item ? item.querySelector( '.uf-tok-preview-text' ) : null;
				if ( preview ) preview.textContent = inp.value.trim();
				state.dirtyTokens = true;
				pushLiveCssToFrames();
				updateSaveBtn();
			} );
		} );

		body.querySelectorAll( '.uf-tok-edit-key' ).forEach( function ( inp ) {
			inp.addEventListener( 'change', function () {
				var g = inp.getAttribute( 'data-group' );
				var orig = inp.getAttribute( 'data-orig' );
				var raw = inp.value.trim();
				if ( ! raw ) return;
				var nextKey = raw.indexOf( '--' ) === 0 ? raw : '--' + raw;
				if ( nextKey === orig ) return;
				var nextMap = {};
				Object.keys( state.tokens[ g ] ).forEach( function ( k ) {
					nextMap[ k === orig ? nextKey : k ] = state.tokens[ g ][ k ];
				} );
				state.tokens[ g ] = nextMap;
				state.expandedToken = g + ':' + nextKey;
				state.dirtyTokens = true;
				pushLiveCssToFrames();
				updateSaveBtn();
				renderTokensSidebar( body );
			} );
		} );

		body.querySelectorAll( '[data-copy-var]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var text = btn.getAttribute( 'data-copy-var' );
				if ( navigator.clipboard ) navigator.clipboard.writeText( text );
				showToast( 'Copied ' + text );
			} );
		} );

		body.querySelectorAll( '[data-del-key]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var g = btn.getAttribute( 'data-del-group' );
				var k = btn.getAttribute( 'data-del-key' );
				delete state.tokens[ g ][ k ];
				state.expandedToken = '';
				state.dirtyTokens = true;
				pushLiveCssToFrames();
				updateSaveBtn();
				renderTokensSidebar( body );
			} );
		} );
	}

	function bindTokenToolbar( body, visibleGroups, allCollapsed ) {
		var toggleAll = document.getElementById( 'uf-tok-toggle-all' );
		if ( toggleAll ) {
			toggleAll.addEventListener( 'click', function () {
				visibleGroups.forEach( function ( g ) {
					state.collapsedGroups[ g.id ] = ! allCollapsed;
				} );
				renderTokensSidebar( body );
			} );
		}

		var toggleSearch = document.getElementById( 'uf-tok-toggle-search' );
		if ( toggleSearch ) {
			toggleSearch.addEventListener( 'click', function () {
				state.tokenSearchOpen = ! state.tokenSearchOpen;
				if ( ! state.tokenSearchOpen ) state.tokenSearch = '';
				renderTokensSidebar( body );
				var inp = document.getElementById( 'uf-tok-search-inp' );
				if ( inp ) inp.focus();
			} );
		}

		var searchInp = document.getElementById( 'uf-tok-search-inp' );
		if ( searchInp ) {
			searchInp.addEventListener( 'input', function ( e ) {
				state.tokenSearch = e.target.value;
				renderTokensSidebar( body );
				var re = document.getElementById( 'uf-tok-search-inp' );
				if ( re ) {
					re.focus();
					re.setSelectionRange( re.value.length, re.value.length );
				}
			} );
		}

		var toggleRaw = document.getElementById( 'uf-tok-toggle-raw' );
		if ( toggleRaw ) {
			toggleRaw.addEventListener( 'click', function () {
				state.tokenRawMode = ! state.tokenRawMode;
				renderTokensSidebar( body );
			} );
		}

		body.querySelectorAll( '[data-tok-filter]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				state.tokenFilter = btn.getAttribute( 'data-tok-filter' );
				state.tokenRawMode = false;
				renderTokensSidebar( body );
			} );
		} );

		var newBtn = document.getElementById( 'uf-tok-new-btn' );
		if ( newBtn ) {
			newBtn.addEventListener( 'click', function () {
				state.tokenRawMode = false;
				state.addingToken = ! state.addingToken;
				renderTokensSidebar( body );
				var nameInp = document.getElementById( 'uf-new-tok-name' );
				if ( nameInp ) nameInp.focus();
			} );
		}

		var saveInline = document.getElementById( 'uf-tok-save-inline' );
		if ( saveInline ) saveInline.addEventListener( 'click', saveAllTokens );

		var confirmAdd = document.getElementById( 'uf-new-tok-confirm' );
		var cancelAdd = document.getElementById( 'uf-new-tok-cancel' );
		if ( cancelAdd ) {
			cancelAdd.addEventListener( 'click', function () {
				state.addingToken = false;
				renderTokensSidebar( body );
			} );
		}
		if ( confirmAdd ) {
			confirmAdd.addEventListener( 'click', function () {
				var g = document.getElementById( 'uf-new-tok-group' ).value;
				var rawName = ( document.getElementById( 'uf-new-tok-name' ).value || '' ).trim();
				var rawVal = ( document.getElementById( 'uf-new-tok-val' ).value || '' ).trim();
				if ( ! rawName || ! rawVal ) {
					showToast( 'Enter both token name and value.', true );
					return;
				}
				var key = rawName.indexOf( '--' ) === 0 ? rawName : '--' + rawName.replace( /[^a-zA-Z0-9_-]/g, '-' ).toLowerCase();
				state.tokens[ g ][ key ] = rawVal;
				state.addingToken = false;
				state.expandedToken = g + ':' + key;
				state.collapsedGroups[ g ] = false;
				state.dirtyTokens = true;
				pushLiveCssToFrames();
				updateSaveBtn();
				renderTokensSidebar( body );
			} );
		}
	}

	function bindTopBar() {
		var modeNuance = document.getElementById( 'uf-wb-mode-nuance' );
		var modeSite = document.getElementById( 'uf-wb-mode-site' );
		var tplFrame = document.getElementById( 'uf-wb-template-frame' );
		var siteFrame = document.getElementById( 'uf-wb-site-frame' );
		var browser = document.getElementById( 'uf-wb-browser' );

		document.querySelectorAll( '[data-wb-lens]' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				state.lens = link.getAttribute( 'data-wb-lens' );
				state.canvasMode = 'nuance';
				if ( window.history && window.history.replaceState ) {
					window.history.replaceState( {}, '', link.getAttribute( 'href' ) );
				}
				renderCanvasLens();
			} );
		} );

		if ( modeNuance ) {
			modeNuance.addEventListener( 'click', function () {
				state.canvasMode = 'nuance';
				renderCanvasLens();
			} );
		}
		if ( modeSite ) {
			modeSite.addEventListener( 'click', function () {
				state.canvasMode = 'site';
				renderCanvasLens();
			} );
		}

		if ( tplFrame ) {
			tplFrame.addEventListener( 'load', function () {
				pushLiveCssToFrames();
			} );
		}
		if ( siteFrame ) {
			siteFrame.addEventListener( 'load', function () {
				pushLiveCssToFrames();
			} );
		}

		document.querySelectorAll( '[data-viewport]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var vp = btn.getAttribute( 'data-viewport' );
				state.viewport = vp;
				document.querySelectorAll( '[data-viewport]' ).forEach( function ( b ) {
					b.classList.toggle( 'is-active', b === btn );
				} );
				if ( browser ) {
					browser.classList.remove( 'is-tablet', 'is-mobile' );
					if ( vp === 'tablet' ) browser.classList.add( 'is-tablet' );
					if ( vp === 'mobile' ) browser.classList.add( 'is-mobile' );
				}
			} );
		} );

		var tabStyles = document.getElementById( 'uf-wb-tab-styles' );
		var tabTokens = document.getElementById( 'uf-wb-tab-tokens' );
		if ( tabStyles ) {
			tabStyles.addEventListener( 'click', function () {
				state.sidebarTab = 'styles';
				renderSidebar();
			} );
		}
		if ( tabTokens ) {
			tabTokens.addEventListener( 'click', function () {
				state.sidebarTab = 'tokens';
				renderSidebar();
			} );
		}

		var topSave = document.getElementById( 'uf-wb-top-save' );
		if ( topSave ) {
			topSave.addEventListener( 'click', function () {
				var tasks = [];
				if ( state.editing && state.dirtyStyle ) tasks.push( saveActiveStyle() );
				if ( state.dirtyTokens ) tasks.push( saveAllTokens() );
				if ( tasks.length === 0 ) {
					if ( state.editing ) saveActiveStyle();
					else saveAllTokens();
				}
			} );
		}

		window.addEventListener( 'message', function ( e ) {
			if ( ! e.data || typeof e.data !== 'object' ) return;
			if ( e.data.type === 'uf_wb_toggle_dark' ) {
				state.darkPreview = ! state.darkPreview;
				applyDarkPreviewToAllFrames();
			} else if ( e.data.type === 'uf_wb_edit_base' && e.data.selector ) {
				var existing = findBySelector( e.data.selector );
				if ( existing ) {
					openStyleEditor( existing );
				} else {
					var labelMap = { body: 'Body', a: 'Links', 'h1, h2, h3, h4, h5, h6': 'Headings' };
					openStyleEditor( {
						selector: e.data.selector,
						name: '',
						label: labelMap[ e.data.selector ] || e.data.selector,
						category: 'Base',
						css: '',
					} );
				}
			} else if ( e.data.type === 'uf_wb_edit_class' && e.data.selector ) {
				var sel = String( e.data.selector );
				var foundClass = findBySelector( sel );
				if ( foundClass ) {
					openStyleEditor( foundClass );
				} else {
					openStyleEditor( {
						selector: sel,
						name: sel.replace( /^\./, '' ),
						label: sel.replace( /^\./, '' ),
						category: 'Nuance',
						css: ( state.canonicalStyles && state.canonicalStyles[ sel ] ) ? state.canonicalStyles[ sel ] : '',
					} );
				}
			} else if ( e.data.type === 'uf_wb_focus_token' && e.data.token ) {
				var tokGroup = e.data.group || 'colors';
				state.sidebarTab = 'tokens';
				state.tokenFilter = tokGroup === 'colors' ? 'all' : 'values';
				state.tokenRawMode = false;
				state.collapsedGroups[ tokGroup ] = false;
				state.expandedToken = tokGroup + ':' + e.data.token;
				renderSidebar();
				var inp = document.querySelector( '.uf-tok-edit-val[data-key="' + e.data.token.replace( /"/g, '' ) + '"]' );
				if ( inp ) {
					inp.focus();
					inp.select();
				}
			} else if ( e.data.type === 'uf_wb_add_element' ) {
				window.location.href = data.addElementUrl;
			} else if ( e.data.type === 'uf_wb_load_starters' ) {
				apiPost( data.loadStartersPath, {} ).then( function ( res ) {
					if ( res && res.success ) {
						state.elements = res.elements || [];
						renderCanvasLens();
						showToast( 'Starter Blocks Elements created (unsynced).' );
					} else {
						showToast( 'Could not load starter elements.', true );
					}
				} );
			} else if ( e.data.type === 'uf_wb_element_action' ) {
				var targetEl = null;
				for ( var i = 0; i < state.elements.length; i++ ) {
					if ( Number( state.elements[ i ].id ) === Number( e.data.id ) ) {
						targetEl = state.elements[ i ];
						break;
					}
				}
				if ( ! targetEl ) return;
				if ( e.data.action === 'edit' ) {
					window.location.href = targetEl.edit_url;
				} else if ( e.data.action === 'copy' ) {
					if ( navigator.clipboard ) navigator.clipboard.writeText( targetEl.blocks || '' );
					showToast( 'Copied ' + targetEl.label + ' block markup.' );
				} else if ( e.data.action === 'delete' ) {
					if ( ! window.confirm( 'Move "' + targetEl.label + '" to Trash?' ) ) return;
					apiPost( data.deleteElementPath, { id: targetEl.id } ).then( function ( res ) {
						if ( res && res.success ) {
							state.elements = res.elements || [];
							renderCanvasLens();
							showToast( 'Blocks Element moved to Trash.' );
						} else {
							showToast( 'Could not delete element.', true );
						}
					} );
				}
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.body.classList.add( 'uf-workbench-mode' );
		bindTopBar();
		renderSidebar();
		renderCanvasLens();
	} );
} )();
