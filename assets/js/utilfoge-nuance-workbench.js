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
		tokens: {
			colors: Object.assign( {}, ( data.tokens && data.tokens.colors ) || {} ),
			typography: Object.assign( {}, ( data.tokens && data.tokens.typography ) || {} ),
			spacing: Object.assign( {}, ( data.tokens && data.tokens.spacing ) || {} ),
		},
		elements: Array.isArray( data.elements ) ? data.elements : [],
		themeTemplates: Array.isArray( data.themeTemplates ) ? data.themeTemplates : [],
		activeTemplateSlug: ( Array.isArray( data.themeTemplates ) && data.themeTemplates.length > 0 ) ? data.themeTemplates[ 0 ].slug : 'front-page',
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

	function buildDesignSystemDoc() {
		var colorSwatches = Object.keys( state.tokens.colors ).map( function ( k ) {
			var v = state.tokens.colors[ k ];
			return '<button type="button" class="sb-swatch" data-token="' + escHtml( k ) + '">'
				+ '<span class="sb-swatch__box" style="background:' + escHtml( v ) + ';"></span>'
				+ '<span class="sb-swatch__key">' + escHtml( k ) + '</span>'
				+ '<span class="sb-swatch__val">' + escHtml( v ) + '</span>'
				+ '</button>';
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
			+   '<div class="sb-section__head"><span>UI PRIMITIVES</span><span>LIVE CLASSES</span></div>'
			+   '<div class="sb-btn-row">'
			+     '<a href="#primary" class="wpids-btn-primary" onclick="return false;">Primary Button</a>'
			+     '<a href="#ghost" class="wpids-btn-ghost" onclick="return false;">Ghost Button</a>'
			+     '<span class="wpids-badge">Badge Pill</span>'
			+   '</div>'
			+   '<div class="wpids-grid-3">'
			+     '<div class="wpids-card"><h3 style="margin-top:0;">Surface Card</h3><p style="margin-bottom:0;">Styled by .wpids-card using shared radius and surface tokens.</p></div>'
			+     '<div class="wpids-card"><h3 style="margin-top:0;">Token Sync</h3><p style="margin-bottom:0;">Edits in Lexicon update Nuance and Site Preview instantly.</p></div>'
			+     '<div class="wpids-card"><h3 style="margin-top:0;">Zero Lock-in</h3><p style="margin-bottom:0;">Canonical schema compatible with GenerateBlocks Global Styles.</p></div>'
			+   '</div>'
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
			+ '.be-list{padding:28px 32px 56px;display:grid;gap:22px;}'
			+ '.be-card{border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;background:#fff;box-shadow:0 1px 4px rgba(15,23,42,0.04);}'
			+ '.be-card__head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;background:#f9fafb;border-bottom:1px solid #e5e7eb;flex-wrap:wrap;}'
			+ '.be-card__title{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}'
			+ '.be-card__title strong{font-size:14px;color:#111827;}'
			+ '.be-pill{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;}'
			+ '.be-pill--unsynced{background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;}'
			+ '.be-pill--cat{background:#f3f4f6;border:1px solid #e5e7eb;color:#4b5563;}'
			+ '.be-card__btns{display:flex;gap:6px;flex-wrap:wrap;}'
			+ '.be-sm-btn{border:1px solid #d1d5db;background:#fff;color:#374151;font-size:12px;font-weight:500;padding:5px 10px;border-radius:5px;cursor:pointer;font-family:inherit;}'
			+ '.be-sm-btn:hover{border-color:#9ca3af;background:#f9fafb;}'
			+ '.be-sm-btn--primary{border-color:#3858e9;color:#3858e9;}'
			+ '.be-sm-btn--danger{color:#dc2626;}'
			+ '.be-card__stage{padding:22px;}';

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

		var cards = state.elements.map( function ( el ) {
			return '<div class="be-card">'
				+ '<div class="be-card__head">'
				+   '<div class="be-card__title">'
				+     '<strong>' + escHtml( el.label ) + '</strong>'
				+     '<span class="be-pill be-pill--unsynced">Unsynced</span>'
				+     '<span class="be-pill be-pill--cat">' + escHtml( el.category || 'Element' ) + '</span>'
				+   '</div>'
				+   '<div class="be-card__btns">'
				+     '<button type="button" class="be-sm-btn be-sm-btn--primary" data-el-action="edit" data-el-id="' + escHtml( el.id ) + '">Edit in Editor</button>'
				+     '<button type="button" class="be-sm-btn" data-el-action="copy" data-el-id="' + escHtml( el.id ) + '">Copy Markup</button>'
				+     '<button type="button" class="be-sm-btn be-sm-btn--danger" data-el-action="delete" data-el-id="' + escHtml( el.id ) + '">Delete</button>'
				+   '</div>'
				+ '</div>'
				+ '<div class="be-card__stage">' + ( el.rendered || el.blocks || '' ) + '</div>'
				+ '</div>';
		} ).join( '' );

		return '<!doctype html><html><head><meta charset="utf-8">'
			+ '<style>' + baseStyle + '</style>'
			+ '<style id="uf-wb-live-css">' + compileLiveCss() + '</style>'
			+ '</head><body>'
			+ '<div class="be-list">' + cards + '</div>'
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
				if ( tplFrame.getAttribute( 'data-loaded-url' ) !== activeTpl.preview_url ) {
					tplFrame.setAttribute( 'data-loaded-url', activeTpl.preview_url );
					tplFrame.src = activeTpl.preview_url;
				}
				if ( urlBar ) urlBar.textContent = activeTpl.display_url + ' (' + activeTpl.label + ')';
			}
			return;
		}

		if ( tplFrame ) tplFrame.hidden = true;
		if ( nuanceFrame ) nuanceFrame.hidden = false;

		if ( state.lens === 'blocks_elements' ) {
			if ( subbar ) {
				if ( state.elements.length > 0 ) {
					subbar.hidden = false;
					var countLabel = state.elements.length + ( state.elements.length === 1 ? ' unsynced element' : ' unsynced elements' );
					subbar.innerHTML = ''
						+ '<div class="uf-wb-subbar__chips"><span class="uf-wb-status-pill is-active">' + escHtml( countLabel ) + '</span></div>'
						+ '<div class="uf-wb-subbar__actions">'
						+   '<a class="components-button is-primary" href="' + escHtml( data.addElementUrl ) + '">+ Add Blocks Elements</a>'
						+ '</div>';
				} else {
					subbar.hidden = true;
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
		var chips = state.themeTemplates.map( function ( tpl ) {
			var cls = 'uf-wb-tpl-chip' + ( activeTpl && tpl.slug === activeTpl.slug ? ' is-active' : '' );
			return '<button type="button" class="' + cls + '" data-tpl-slug="' + escHtml( tpl.slug ) + '">' + escHtml( tpl.label ) + '</button>';
		} ).join( '' );

		var statusHtml = activeTpl
			? '<span class="uf-wb-status-pill ' + ( activeTpl.has_inlay ? 'is-active' : 'is-muted' ) + '">' + ( activeTpl.has_inlay ? 'Inlay Active' : 'GP Default' ) + '</span>'
				+ '<a class="components-button is-secondary" href="' + escHtml( activeTpl.customize_url ) + '" target="_blank" rel="noopener">Customize with Inlay</a>'
			: '';

		subbar.hidden = false;
		subbar.innerHTML = ''
			+ '<div class="uf-wb-subbar__chips">' + chips + '</div>'
			+ '<div class="uf-wb-subbar__actions">' + statusHtml + '</div>';

		subbar.querySelectorAll( '[data-tpl-slug]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				state.activeTemplateSlug = btn.getAttribute( 'data-tpl-slug' );
				renderCanvasLens();
			} );
		} );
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
			+     '<button type="button" class="uf-tok-icon-btn' + ( state.tokenRawMode ? ' is-active' : '' ) + '" id="uf-tok-toggle-raw" title="Toggle CSS :root preview">'
			+       '<span style="font-family:monospace;font-size:12px;font-weight:700;">{}</span>'
			+     '</button>'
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
				state.tokenFilter = 'all';
				state.tokenRawMode = false;
				state.collapsedGroups.colors = false;
				state.expandedToken = 'colors:' + e.data.token;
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
