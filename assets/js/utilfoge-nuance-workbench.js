( function () {
	'use strict';

	var data = window.utilfogeNuanceWorkbenchData;
	if ( ! data ) {
		return;
	}

	var state = {
		canvasMode: 'stylebook', // 'stylebook' | 'site'
		viewport: 'desktop',     // 'desktop' | 'tablet' | 'mobile'
		sidebarTab: 'styles',    // 'styles' | 'tokens'
		editorMode: 'css',       // 'visual' | 'css'
		search: '',
		category: '',
		classes: Array.isArray( data.classes ) ? data.classes.slice() : [],
		tokens: {
			colors: Object.assign( {}, ( data.tokens && data.tokens.colors ) || {} ),
			typography: Object.assign( {}, ( data.tokens && data.tokens.typography ) || {} ),
			spacing: Object.assign( {}, ( data.tokens && data.tokens.spacing ) || {} ),
		},
		components: Array.isArray( data.components ) ? data.components : [],
		rules: Array.isArray( data.rules ) ? data.rules : [],
		nuanceHash: data.nuanceHash || '',
		editing: null,
		dirtyTokens: false,
		dirtyStyle: false,
		siteLoaded: false,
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

	function buildStyleBookDoc() {
		var colorSwatches = Object.keys( state.tokens.colors ).map( function ( k ) {
			var v = state.tokens.colors[ k ];
			return '<button type="button" class="sb-swatch" data-token="' + escHtml( k ) + '">'
				+ '<span class="sb-swatch__box" style="background:' + escHtml( v ) + ';"></span>'
				+ '<span class="sb-swatch__key">' + escHtml( k ) + '</span>'
				+ '<span class="sb-swatch__val">' + escHtml( v ) + '</span>'
				+ '</button>';
		} ).join( '' );

		var componentsHtml = state.components.slice( 0, 6 ).map( function ( comp ) {
			return '<div class="sb-comp-card">'
				+ '<div class="sb-comp-card__meta"><strong>' + escHtml( comp.label ) + '</strong><span>' + escHtml( comp.category ) + '</span></div>'
				+ '<div class="sb-comp-card__stage">' + ( comp.blocks || '' ) + '</div>'
				+ '</div>';
		} ).join( '' );

		var rulesList = state.rules.map( function ( r ) {
			return '<li>' + escHtml( r ) + '</li>';
		} ).join( '' );

		return '<!doctype html><html><head><meta charset="utf-8">'
			+ '<style>'
			+ '*,*::before,*::after{box-sizing:border-box;}'
			+ 'body{margin:0;padding:32px 36px 56px;font-family:var(--font-sans,system-ui,-apple-system,sans-serif);color:var(--contrast,#111827);background:var(--base-3,#ffffff);line-height:1.55;}'
			+ '.sb-section{margin-bottom:42px;}'
			+ '.sb-section__head{display:flex;justify-content:space-between;align-items:center;padding-bottom:10px;border-bottom:1px solid #e5e7eb;margin-bottom:18px;font-size:11px;font-weight:700;letter-spacing:0.7px;text-transform:uppercase;color:#6b7280;}'
			+ '.sb-hint{font-size:13px;color:#6b7280;margin:0 0 14px;}'
			+ '.sb-base-list{border:1px solid #f3f4f6;border-radius:8px;background:#fafafa;overflow:hidden;}'
			+ '.sb-base-row{width:100%;display:grid;grid-template-columns:150px 1fr 24px;align-items:center;padding:14px 18px;border:0;border-bottom:1px solid #f0f0f1;background:transparent;text-align:left;cursor:pointer;font-family:inherit;}'
			+ '.sb-base-row:last-child{border-bottom:0;}'
			+ '.sb-base-row:hover{background:#f0f6fc;}'
			+ '.sb-base-row strong{font-size:14px;color:#111827;}'
			+ '.sb-base-row span{font-size:13px;color:#6b7280;}'
			+ '.sb-base-row svg{color:#9ca3af;justify-self:end;}'
			+ '.sb-base-row:hover svg{color:#2563eb;}'
			+ '.sb-type-row{padding:14px 0;border-bottom:1px solid #f3f4f6;}'
			+ '.sb-type-row:last-child{border-bottom:0;}'
			+ '.sb-type-tag{font-size:11px;font-weight:600;color:#9ca3af;text-transform:uppercase;margin-bottom:4px;font-family:monospace;}'
			+ '.sb-swatches{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:12px;}'
			+ '.sb-swatch{border:1px solid #e5e7eb;border-radius:8px;padding:8px;background:#fff;text-align:left;cursor:pointer;font-family:inherit;}'
			+ '.sb-swatch:hover{border-color:#2563eb;}'
			+ '.sb-swatch__box{display:block;height:44px;border-radius:6px;border:1px solid rgba(0,0,0,0.06);margin-bottom:6px;}'
			+ '.sb-swatch__key{display:block;font-size:12px;font-family:monospace;color:#111827;font-weight:600;}'
			+ '.sb-swatch__val{display:block;font-size:11px;color:#6b7280;font-family:monospace;}'
			+ '.sb-btn-row{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-bottom:20px;}'
			+ '.sb-comp-card{border:1px solid #e5e7eb;border-radius:8px;margin-bottom:16px;overflow:hidden;background:#fff;}'
			+ '.sb-comp-card__meta{display:flex;justify-content:space-between;padding:10px 14px;background:#f9fafb;border-bottom:1px solid #e5e7eb;font-size:12px;}'
			+ '.sb-comp-card__meta span{color:#6b7280;font-size:11px;}'
			+ '.sb-comp-card__stage{padding:18px;}'
			+ '.sb-rules summary{cursor:pointer;font-weight:600;font-size:13px;color:#374151;}'
			+ '.sb-rules ol{margin:10px 0 0;padding-left:20px;font-size:13px;color:#4b5563;line-height:1.65;}'
			+ '</style>'
			+ '<style id="uf-wb-live-css">' + compileLiveCss() + '</style>'
			+ '</head><body>'
			+ '<div class="sb-section">'
			+   '<div class="sb-section__head"><span>BASE</span><span>3 STYLES</span></div>'
			+   '<p class="sb-hint">Your site foundations. Click any row to edit it in Lexicon on the right.</p>'
			+   '<div class="sb-base-list">'
			+     '<button type="button" class="sb-base-row" data-base="body"><strong>Body</strong><span>Background, font, size and text color</span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg></button>'
			+     '<button type="button" class="sb-base-row" data-base="a"><strong>Links</strong><span>Link color, underline and hover</span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg></button>'
			+     '<button type="button" class="sb-base-row" data-base="h1, h2, h3, h4, h5, h6"><strong>Headings</strong><span>Shared family and weight for H1-H6</span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg></button>'
			+   '</div>'
			+ '</div>'
			+ '<div class="sb-section">'
			+   '<div class="sb-section__head"><span>HEADINGS &amp; TYPOGRAPHY</span><span>FLUID CLAMP()</span></div>'
			+   '<div class="sb-type-row"><div class="sb-type-tag">H1 (--fs-h1)</div><h1 style="font-size:var(--fs-h1);margin:0;line-height:1.12;">The quick brown fox jumps over the lazy dog</h1></div>'
			+   '<div class="sb-type-row"><div class="sb-type-tag">H2 (--fs-h2)</div><h2 style="font-size:var(--fs-h2);margin:0;line-height:1.2;">The quick brown fox jumps over the lazy dog</h2></div>'
			+   '<div class="sb-type-row"><div class="sb-type-tag">H3 (--fs-h3)</div><h3 style="font-size:var(--fs-h3);margin:0;line-height:1.3;">The quick brown fox jumps over the lazy dog</h3></div>'
			+   '<div class="sb-type-row"><div class="sb-type-tag">Body (--fs-body)</div><p style="font-size:var(--fs-body);margin:0;max-width:62ch;">The quick brown fox jumps over the lazy dog. Design tokens and global classes stay synchronized between Nuance, Lexicon, and the Block Editor canvas.</p></div>'
			+ '</div>'
			+ '<div class="sb-section">'
			+   '<div class="sb-section__head"><span>COLORS</span><span>CLICK TO EDIT TOKEN</span></div>'
			+   '<div class="sb-swatches">' + colorSwatches + '</div>'
			+ '</div>'
			+ '<div class="sb-section">'
			+   '<div class="sb-section__head"><span>COMPONENTS &amp; ELEMENTS</span><span>LIVE CLASSES</span></div>'
			+   '<div class="sb-btn-row">'
			+     '<a href="#primary" class="wpids-btn-primary" onclick="return false;">Primary Button</a>'
			+     '<a href="#ghost" class="wpids-btn-ghost" onclick="return false;">Ghost Button</a>'
			+     '<span class="wpids-badge">Badge Pill</span>'
			+   '</div>'
			+   '<div class="wpids-grid-3" style="margin-bottom:24px;">'
			+     '<div class="wpids-card"><h3 style="margin-top:0;">Surface Card</h3><p style="margin-bottom:0;">Styled by .wpids-card using shared radius and surface tokens.</p></div>'
			+     '<div class="wpids-card"><h3 style="margin-top:0;">Token Sync</h3><p style="margin-bottom:0;">Edits in Lexicon update Style Book and Site Preview instantly.</p></div>'
			+     '<div class="wpids-card"><h3 style="margin-top:0;">Zero Lock-in</h3><p style="margin-bottom:0;">Canonical schema compatible with GenerateBlocks Global Styles.</p></div>'
			+   '</div>'
			+   componentsHtml
			+ '</div>'
			+ '<div class="sb-section sb-rules">'
			+   '<details><summary>Anti-Slop Pipeline Rules (' + state.rules.length + ' rules, hash: ' + escHtml( state.nuanceHash.slice( 0, 18 ) ) + '...)</summary>'
			+   '<ol>' + rulesList + '</ol></details>'
			+ '</div>'
			+ '<script>'
			+ 'document.addEventListener("click", function(e){'
			+ '  var baseBtn = e.target.closest("[data-base]");'
			+ '  if (baseBtn) { window.parent.postMessage({ type: "uf_wb_edit_base", selector: baseBtn.getAttribute("data-base") }, "*"); }'
			+ '  var tokBtn = e.target.closest("[data-token]");'
			+ '  if (tokBtn) { window.parent.postMessage({ type: "uf_wb_focus_token", token: tokBtn.getAttribute("data-token") }, "*"); }'
			+ '});'
			+ '</script>'
			+ '</body></html>';
	}

	function pushLiveCssToFrames() {
		var css = compileLiveCss();
		[ 'uf-wb-stylebook-frame', 'uf-wb-site-frame' ].forEach( function ( id ) {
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

	function refreshStyleBookFrame() {
		var frame = document.getElementById( 'uf-wb-stylebook-frame' );
		if ( ! frame ) return;
		frame.srcdoc = buildStyleBookDoc();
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
		return apiPost( data.saveStylePath, {
			action: 'upsert',
			selector: state.editing.selector.trim(),
			name: state.editing.name || state.editing.selector.trim().replace( /^\.+/, '' ),
			label: state.editing.label || state.editing.selector.trim(),
			category: state.editing.category || 'General',
			css: state.editing.css || '',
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
			+ '<div class="uf-wb-new-row">'
			+   '<button type="button" class="components-button is-primary" id="uf-wb-new-style">New style</button>'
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

		var chips = allTokenKeys.slice( 0, 14 ).map( function ( tk ) {
			return '<button type="button" data-chip="' + escHtml( tk ) + '">' + escHtml( tk ) + '</button>';
		} ).join( '' );

		var visualHtml = ''
			+ '<div class="uf-wb-visual-grid">'
			+   '<div class="uf-wb-field"><label>Color</label><input type="text" data-cssprop="color" value="' + escHtml( getCssProp( ed.css, 'color' ) ) + '" placeholder="var(--contrast)" /></div>'
			+   '<div class="uf-wb-field"><label>Background</label><input type="text" data-cssprop="background" value="' + escHtml( getCssProp( ed.css, 'background' ) ) + '" placeholder="var(--base-3)" /></div>'
			+   '<div class="uf-wb-field"><label>Padding</label><input type="text" data-cssprop="padding" value="' + escHtml( getCssProp( ed.css, 'padding' ) ) + '" placeholder="1.5rem" /></div>'
			+   '<div class="uf-wb-field"><label>Border Radius</label><input type="text" data-cssprop="border-radius" value="' + escHtml( getCssProp( ed.css, 'border-radius' ) ) + '" placeholder="var(--radius-md)" /></div>'
			+   '<div class="uf-wb-field"><label>Font Size</label><input type="text" data-cssprop="font-size" value="' + escHtml( getCssProp( ed.css, 'font-size' ) ) + '" placeholder="var(--fs-body)" /></div>'
			+   '<div class="uf-wb-field"><label>Font Weight</label><input type="text" data-cssprop="font-weight" value="' + escHtml( getCssProp( ed.css, 'font-weight' ) ) + '" placeholder="600" /></div>'
			+   '<div class="uf-wb-field"><label>Display</label><input type="text" data-cssprop="display" value="' + escHtml( getCssProp( ed.css, 'display' ) ) + '" placeholder="flex" /></div>'
			+   '<div class="uf-wb-field"><label>Gap</label><input type="text" data-cssprop="gap" value="' + escHtml( getCssProp( ed.css, 'gap' ) ) + '" placeholder="1rem" /></div>'
			+ '</div>'
			+ '<div class="uf-wb-field"><label>Border</label><input type="text" data-cssprop="border" value="' + escHtml( getCssProp( ed.css, 'border' ) ) + '" placeholder="1px solid #e5e7eb" /></div>';

		var cssModeHtml = ''
			+ '<div class="uf-wb-field">'
			+   '<label>CSS Declarations</label>'
			+   '<textarea id="uf-wb-ed-css" placeholder="padding: 1.5rem;\nbackground: var(--base-3);">' + escHtml( ed.css ) + '</textarea>'
			+   '<div class="uf-wb-token-chips">' + chips + '</div>'
			+ '</div>';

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
			+ '<div class="uf-wb-subtabs">'
			+   '<button type="button" id="uf-wb-mode-visual" class="' + ( state.editorMode === 'visual' ? 'is-active' : '' ) + '">Visual</button>'
			+   '<button type="button" id="uf-wb-mode-css" class="' + ( state.editorMode === 'css' ? 'is-active' : '' ) + '">CSS Mode</button>'
			+ '</div>'
			+ ( state.editorMode === 'visual' ? visualHtml : cssModeHtml )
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
		document.getElementById( 'uf-wb-mode-visual' ).addEventListener( 'click', function () {
			state.editorMode = 'visual';
			renderStyleEditor( body );
		} );
		document.getElementById( 'uf-wb-mode-css' ).addEventListener( 'click', function () {
			state.editorMode = 'css';
			renderStyleEditor( body );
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

		body.querySelectorAll( '[data-cssprop]' ).forEach( function ( inp ) {
			inp.addEventListener( 'input', function ( e ) {
				var prop = inp.getAttribute( 'data-cssprop' );
				state.editing.css = appendCssDecl( state.editing.css, prop, e.target.value );
				state.dirtyStyle = true;
				pushLiveCssToFrames();
				updateSaveBtn();
			} );
		} );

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

	function renderTokensSidebar( body ) {
		var colorRows = Object.keys( state.tokens.colors ).map( function ( k ) {
			var v = state.tokens.colors[ k ];
			var hex = /^#[0-9a-fA-F]{6}$/.test( v ) ? v : '#2563eb';
			return '<div class="uf-wb-token-row" data-group="colors" data-key="' + escHtml( k ) + '">'
				+ '<input type="color" value="' + escHtml( hex ) + '" class="uf-tok-picker" />'
				+ '<input type="text" value="' + escHtml( k ) + '" class="uf-tok-key" />'
				+ '<input type="text" value="' + escHtml( v ) + '" class="uf-tok-val" />'
				+ '<button type="button" class="uf-wb-token-del" title="Remove">&times;</button>'
				+ '</div>';
		} ).join( '' );

		var typoRows = Object.keys( state.tokens.typography ).map( function ( k ) {
			return '<div class="uf-wb-token-row uf-wb-token-row--text" data-group="typography" data-key="' + escHtml( k ) + '">'
				+ '<input type="text" value="' + escHtml( k ) + '" class="uf-tok-key" />'
				+ '<input type="text" value="' + escHtml( state.tokens.typography[ k ] ) + '" class="uf-tok-val" />'
				+ '<button type="button" class="uf-wb-token-del" title="Remove">&times;</button>'
				+ '</div>';
		} ).join( '' );

		var spaceRows = Object.keys( state.tokens.spacing ).map( function ( k ) {
			return '<div class="uf-wb-token-row uf-wb-token-row--text" data-group="spacing" data-key="' + escHtml( k ) + '">'
				+ '<input type="text" value="' + escHtml( k ) + '" class="uf-tok-key" />'
				+ '<input type="text" value="' + escHtml( state.tokens.spacing[ k ] ) + '" class="uf-tok-val" />'
				+ '<button type="button" class="uf-wb-token-del" title="Remove">&times;</button>'
				+ '</div>';
		} ).join( '' );

		body.innerHTML = ''
			+ '<div class="uf-wb-token-group">'
			+   '<div class="uf-wb-token-group__head"><h3>Colors</h3><button type="button" class="components-button is-secondary" data-add-tok="colors">+ Add</button></div>'
			+   colorRows
			+ '</div>'
			+ '<div class="uf-wb-token-group">'
			+   '<div class="uf-wb-token-group__head"><h3>Typography</h3><button type="button" class="components-button is-secondary" data-add-tok="typography">+ Add</button></div>'
			+   typoRows
			+ '</div>'
			+ '<div class="uf-wb-token-group">'
			+   '<div class="uf-wb-token-group__head"><h3>Spacing &amp; Radius</h3><button type="button" class="components-button is-secondary" data-add-tok="spacing">+ Add</button></div>'
			+   spaceRows
			+ '</div>'
			+ '<div class="uf-wb-editor-actions">'
			+   '<button type="button" class="components-button is-primary" id="uf-wb-save-tokens" style="width:100%;">Save Design Tokens</button>'
			+ '</div>';

		function rebuildTokenGroup( group ) {
			var next = {};
			body.querySelectorAll( '.uf-wb-token-row[data-group="' + group + '"]' ).forEach( function ( row ) {
				var k = ( row.querySelector( '.uf-tok-key' ).value || '' ).trim();
				var v = ( row.querySelector( '.uf-tok-val' ).value || '' ).trim();
				if ( k && v ) {
					next[ k.indexOf( '--' ) === 0 ? k : '--' + k ] = v;
				}
			} );
			state.tokens[ group ] = next;
			state.dirtyTokens = true;
			pushLiveCssToFrames();
			updateSaveBtn();
		}

		body.querySelectorAll( '.uf-wb-token-row' ).forEach( function ( row ) {
			var group = row.getAttribute( 'data-group' );
			var picker = row.querySelector( '.uf-tok-picker' );
			var valInp = row.querySelector( '.uf-tok-val' );
			var keyInp = row.querySelector( '.uf-tok-key' );
			var delBtn = row.querySelector( '.uf-wb-token-del' );

			if ( picker && valInp ) {
				picker.addEventListener( 'input', function () {
					valInp.value = picker.value;
					rebuildTokenGroup( group );
				} );
			}
			if ( valInp ) {
				valInp.addEventListener( 'input', function () {
					if ( picker && /^#[0-9a-fA-F]{6}$/.test( valInp.value ) ) picker.value = valInp.value;
					rebuildTokenGroup( group );
				} );
			}
			if ( keyInp ) {
				keyInp.addEventListener( 'change', function () { rebuildTokenGroup( group ); } );
			}
			if ( delBtn ) {
				delBtn.addEventListener( 'click', function () {
					row.remove();
					rebuildTokenGroup( group );
				} );
			}
		} );

		body.querySelectorAll( '[data-add-tok]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var g = btn.getAttribute( 'data-add-tok' );
				var idx = Object.keys( state.tokens[ g ] ).length + 1;
				if ( g === 'colors' ) state.tokens.colors[ '--brand-' + idx ] = '#3858e9';
				else if ( g === 'typography' ) state.tokens.typography[ '--fs-custom-' + idx ] = '1.125rem';
				else state.tokens.spacing[ '--space-' + idx ] = '2rem';
				state.dirtyTokens = true;
				renderTokensSidebar( body );
				pushLiveCssToFrames();
				updateSaveBtn();
			} );
		} );

		var saveBtn = document.getElementById( 'uf-wb-save-tokens' );
		if ( saveBtn ) saveBtn.addEventListener( 'click', saveAllTokens );
	}

	function bindTopBar() {
		var modeSb = document.getElementById( 'uf-wb-mode-stylebook' );
		var modeSite = document.getElementById( 'uf-wb-mode-site' );
		var sbFrame = document.getElementById( 'uf-wb-stylebook-frame' );
		var siteFrame = document.getElementById( 'uf-wb-site-frame' );
		var urlBar = document.getElementById( 'uf-wb-browser-url' );
		var browser = document.getElementById( 'uf-wb-browser' );

		function setCanvasMode( mode ) {
			state.canvasMode = mode;
			if ( modeSb ) modeSb.classList.toggle( 'is-active', mode === 'stylebook' );
			if ( modeSite ) modeSite.classList.toggle( 'is-active', mode === 'site' );
			if ( sbFrame ) sbFrame.hidden = ( mode !== 'stylebook' );
			if ( siteFrame ) {
				siteFrame.hidden = ( mode !== 'site' );
				if ( mode === 'site' && ! state.siteLoaded ) {
					state.siteLoaded = true;
					siteFrame.src = data.sitePreviewUrl;
				}
			}
			if ( urlBar ) {
				urlBar.textContent = mode === 'site' ? data.siteDisplayUrl : ( data.siteDisplayUrl + ' (Style Book)' );
			}
		}

		if ( modeSb ) modeSb.addEventListener( 'click', function () { setCanvasMode( 'stylebook' ); } );
		if ( modeSite ) modeSite.addEventListener( 'click', function () { setCanvasMode( 'site' ); } );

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
			if ( e.data.type === 'uf_wb_edit_base' && e.data.selector ) {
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
			} else if ( e.data.type === 'uf_wb_focus_token' && e.data.token ) {
				state.sidebarTab = 'tokens';
				renderSidebar();
				var row = document.querySelector( '.uf-wb-token-row[data-key="' + e.data.token.replace( /"/g, '' ) + '"] input.uf-tok-val' );
				if ( row ) {
					row.focus();
					row.select();
				}
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.body.classList.add( 'uf-workbench-mode' );
		bindTopBar();
		renderSidebar();
		refreshStyleBookFrame();
	} );
} )();
