( function ( wp ) {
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
	var componentsList = Array.isArray( config.components ) ? config.components : [];
	var themeTemplates = Array.isArray( config.themeTemplates ) ? config.themeTemplates : [];

	var addFilter = wp.hooks.addFilter;
	var createHigherOrderComponent = wp.compose.createHigherOrderComponent;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var InspectorAdvancedControls = wp.blockEditor.InspectorAdvancedControls;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var Button = wp.components.Button;
	var PanelBody = wp.components.PanelBody;

	// Lightweight pub/sub store so sidebar edits immediately update pill autocomplete & editor canvas iframe.
	var listeners = [];
	var storeState = {
		classes: initialClasses.slice(),
		tokens: {
			colors: Object.assign( {}, initialTokens.colors || {} ),
			typography: Object.assign( {}, initialTokens.typography || {} ),
			spacing: Object.assign( {}, initialTokens.spacing || {} ),
		},
		css: config.combinedCss || '',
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

	// Inject live CSS directly into WP 6.7+/7.2 editor-canvas iframe head (and outer document fallback).
	function injectLiveCss( cssText ) {
		var styleId = 'utilfoge-lexicon-live';
		var iframe = document.querySelector( 'iframe[name="editor-canvas"]' );
		var targetDocs = [ document ];
		if ( iframe && iframe.contentDocument && iframe.contentDocument.head ) {
			targetDocs.push( iframe.contentDocument );
		}
		targetDocs.forEach( function ( doc ) {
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
		injectLiveCss( storeState.css );
		var timer = setInterval( function () {
			var iframe = document.querySelector( 'iframe[name="editor-canvas"]' );
			if ( iframe && iframe.contentDocument && iframe.contentDocument.head ) {
				injectLiveCss( storeState.css );
				clearInterval( timer );
			}
		}, 600 );
		setTimeout( function () { clearInterval( timer ); }, 12000 );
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

	function isTargetBlock( name ) {
		return typeof name === 'string' && name.indexOf( 'generateblocks/' ) === 0;
	}

	function parseClasses( str ) {
		return ( str || '' )
			.split( /\s+/ )
			.map( function ( c ) { return c.trim(); } )
			.filter( Boolean );
	}

	function findEntry( clsName ) {
		for ( var i = 0; i < storeState.classes.length; i++ ) {
			if ( storeState.classes[ i ].name === clsName ) {
				return storeState.classes[ i ];
			}
		}
		return null;
	}

	function sourceBadge( src ) {
		if ( src === 'gb_pro' || src === 'css_mode' ) return 'GS';
		if ( src === 'nuance' ) return 'Nuance';
		return 'Lexicon';
	}

	function hasInlineOverrides( attrs ) {
		if ( ! attrs ) return false;
		if ( attrs.styles && typeof attrs.styles === 'object' && Object.keys( attrs.styles ).length > 0 ) {
			return true;
		}
		return false;
	}

	// Flatten inline GenerateBlocks v2 `attributes.styles` object into CSS declarations (one-way Extract).
	function extractInlineStylesToCss( attrs ) {
		if ( ! attrs || ! attrs.styles || typeof attrs.styles !== 'object' ) {
			return '';
		}
		var lines = [];
		Object.keys( attrs.styles ).forEach( function ( prop ) {
			var val = attrs.styles[ prop ];
			if ( typeof val === 'string' || typeof val === 'number' ) {
				var kebab = prop.replace( /([a-z0-9])([A-Z])/g, '$1-$2' ).toLowerCase();
				lines.push( kebab + ': ' + val + ';' );
			}
		} );
		return lines.join( '\n' );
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

		// 1. Reliably hide the native plain-text Additional CSS Class(es) control in WP 6.7-7.2 / GB v2.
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
			// Walk up to the highest single-field wrapper inside panel without swallowing HTML ID / ARIA Label.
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

		// 2. React-safe visual ordering: float Pill UI to top of Advanced (right below panel title, above HTML ID).
		var htmlIdLabel = null;
		panel.querySelectorAll( 'label' ).forEach( function ( lbl ) {
			var txt = ( lbl.textContent || '' ).trim().toLowerCase();
			if ( txt === 'html id' || txt === 'html anchor' || txt === 'aria label' ) {
				if ( ! htmlIdLabel ) htmlIdLabel = lbl;
			}
		} );

		var container = panel;
		if ( htmlIdLabel ) {
			// Find lowest common ancestor of htmlIdLabel and fieldEl inside panel.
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

	// Higher-order component: Single unified Pill + Autocomplete at top of Advanced + clean Custom Attributes.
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
			var currentClasses = parseClasses( attrs.className );
			var customAttrs = Array.isArray( attrs.utilfogeCustomAttrs ) ? attrs.utilfogeCustomAttrs : [];
			var inlineWarn = hasInlineOverrides( attrs );

			// Observe DOM changes in the inspector so expanding Advanced immediately hides native input & orders Pill UI first.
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

			function setClasses( nextArr, toggledName, added ) {
				var unique = [];
				nextArr.forEach( function ( c ) {
					var clean = ( c || '' ).trim().replace( /^\.+/, '' );
					if ( clean && unique.indexOf( clean ) === -1 ) {
						unique.push( clean );
					}
				} );

				var update = { className: unique.join( ' ' ) };

				if ( toggledName && Array.isArray( attrs.globalClasses ) ) {
					var entry = findEntry( toggledName );
					if ( entry && ( entry.source === 'gb_pro' || entry.source === 'css_mode' ) ) {
						var gc = attrs.globalClasses.slice();
						var idx = gc.indexOf( toggledName );
						if ( added && idx === -1 ) {
							gc.push( toggledName );
						} else if ( ! added && idx !== -1 ) {
							gc.splice( idx, 1 );
						}
						update.globalClasses = gc;
					}
				}

				props.setAttributes( update );
			}

			function addClass( clsName ) {
				var clean = ( clsName || '' ).trim().replace( /^\.+/, '' );
				if ( ! clean ) return;
				setClasses( currentClasses.concat( [ clean ] ), clean, true );
				setQuery( '' );
			}

			function removeClass( clsName ) {
				setClasses( currentClasses.filter( function ( c ) { return c !== clsName; } ), clsName, false );
			}

			function handleKeyDown( e ) {
				if ( ( e.key === 'Enter' || e.key === ',' || e.key === ' ' ) && query.trim() ) {
					e.preventDefault();
					addClass( query.replace( /,$/, '' ) );
				} else if ( e.key === 'Backspace' && ! query && currentClasses.length > 0 ) {
					removeClass( currentClasses[ currentClasses.length - 1 ] );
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

			var suggestions = storeState.classes.filter( function ( item ) {
				if ( currentClasses.indexOf( item.name ) !== -1 ) {
					return false;
				}
				if ( ! query ) {
					return true;
				}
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
							currentClasses.map( function ( cls ) {
								var entry = findEntry( cls );
								var warn = inlineWarn && !!entry;
								return el(
									'span',
									{
										key: cls,
										className: 'utilfoge-lexicon-pill' + ( warn ? ' is-warn' : '' ),
										title: warn ? 'Inline block styles detected; they may override .' + cls : cls,
									},
									el( 'span', null, cls ),
									warn && el( 'span', { className: 'utilfoge-pill-warn-dot' }, '!' ),
									el(
										'button',
										{
											type: 'button',
											'aria-label': 'Remove ' + cls,
											onClick: function ( ev ) {
												ev.stopPropagation();
												removeClass( cls );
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
								placeholder: currentClasses.length ? 'Add class...' : 'Search or type class...',
								onFocus: function () { setOpen( true ); },
								onBlur: function () { setTimeout( function () { setOpen( false ); }, 160 ); },
								onChange: function ( e ) { setQuery( e.target.value ); setOpen( true ); },
								onKeyDown: handleKeyDown,
							} )
						),
						inlineWarn && currentClasses.some( function ( c ) { return !!findEntry( c ); } ) && el(
							'p',
							{ className: 'utilfoge-override-note' },
							'Inline block styles are set and may override your global class. Use Lexicon > Extract to move them into one source of truth.'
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
											addClass( item.name );
										},
									},
									el( 'code', null, item.selector || ( '.' + item.name ) ),
									el( 'span', { className: 'utilfoge-lexicon-badge' }, sourceBadge( item.source ) )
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

	// Dual-Tab WP Editor PluginSidebar: [Nuance] | [Lexicon]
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

		function FoundrySidebarApp() {
			var _tab = useState( 'nuance' );
			var activeTab = _tab[ 0 ];
			var setActiveTab = _tab[ 1 ];

			var _editorMode = useState( 'visual' );
			var editorMode = _editorMode[ 0 ];
			var setEditorMode = _editorMode[ 1 ];

			var _editing = useState( null );
			var editing = _editing[ 0 ];
			var setEditing = _editing[ 1 ];

			var _notice = useState( '' );
			var notice = _notice[ 0 ];
			var setNotice = _notice[ 1 ];

			var _tick = useState( 0 );
			var setTick = _tick[ 1 ];

			useEffect( function () {
				return subscribe( function () {
					setTick( function ( t ) { return t + 1; } );
				} );
			}, [] );

			function flash( msg ) {
				setNotice( msg );
				setTimeout( function () { setNotice( '' ); }, 2200 );
			}

			function insertComponent( comp ) {
				if ( ! wp.blocks || ! wp.blocks.parse || ! wp.data ) return;
				var parsed = wp.blocks.parse( comp.blocks || '' );
				if ( parsed && parsed.length ) {
					wp.data.dispatch( 'core/block-editor' ).insertBlocks( parsed );
					flash( 'Inserted ' + comp.label );
				}
			}

			function applyClassToSelected( clsName ) {
				if ( ! wp.data ) return;
				var sel = wp.data.select( 'core/block-editor' ).getSelectedBlock();
				if ( ! sel ) {
					flash( 'Select a block first.' );
					return;
				}
				var existing = parseClasses( sel.attributes && sel.attributes.className );
				if ( existing.indexOf( clsName ) === -1 ) {
					existing.push( clsName );
					wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( sel.clientId, {
						className: existing.join( ' ' ),
					} );
					flash( 'Applied .' + clsName );
				}
			}

			function extractFromSelectedBlock() {
				if ( ! wp.data || ! editing ) return;
				var sel = wp.data.select( 'core/block-editor' ).getSelectedBlock();
				if ( ! sel ) {
					flash( 'Select a block first.' );
					return;
				}
				var extracted = extractInlineStylesToCss( sel.attributes );
				if ( ! extracted ) {
					flash( 'No inline GB styles found on selected block.' );
					return;
				}
				var mergedCss = editing.css ? ( editing.css + '\n' + extracted ) : extracted;
				setEditing( Object.assign( {}, editing, { css: mergedCss } ) );
				// Clear inline styles on the block so Lexicon stays the single source of truth.
				wp.data.dispatch( 'core/block-editor' ).updateBlockAttributes( sel.clientId, { styles: {} } );
				flash( 'Extracted inline styles (click Save Style).' );
			}

			function saveStyle() {
				if ( ! editing || ! editing.selector ) {
					flash( 'Selector is required.' );
					return;
				}
				apiPost( config.saveStyleUrl, {
					action: 'upsert',
					selector: editing.selector,
					name: editing.name || editing.selector.replace( /^\.+/, '' ),
					label: editing.label || editing.selector,
					category: editing.category || 'General',
					css: editing.css || '',
					description: editing.description || '',
				} ).then( function ( res ) {
					if ( res && res.success ) {
						storeState.classes = res.classes || storeState.classes;
						storeState.css = res.css || storeState.css;
						injectLiveCss( storeState.css );
						notify();
						setEditing( null );
						flash( 'Style saved & live-previewed!' );
					} else {
						flash( 'Could not save style.' );
					}
				} );
			}

			function saveColors() {
				apiPost( config.saveTokensUrl, { colors: storeState.tokens.colors } ).then( function ( res ) {
					if ( res && res.success ) {
						storeState.css = res.css || storeState.css;
						injectLiveCss( storeState.css );
						notify();
						flash( 'Tokens saved & updated!' );
					}
				} );
			}

			var colorKeys = Object.keys( storeState.tokens.colors );
			var allTokenKeys = []
				.concat( Object.keys( storeState.tokens.colors ) )
				.concat( Object.keys( storeState.tokens.typography ) )
				.concat( Object.keys( storeState.tokens.spacing ) );

			return el(
				PluginSidebar,
				{ name: 'utilfoge-foundry-sidebar', title: 'Foundry', icon: brandIcon },
				el(
					'div',
					{ className: 'utilfoge-sidebar-tabs' },
					el(
						'button',
						{
							type: 'button',
							className: 'utilfoge-sidebar-tab' + ( activeTab === 'nuance' ? ' is-active' : '' ),
							onClick: function () { setActiveTab( 'nuance' ); },
						},
						'Nuance'
					),
					el(
						'button',
						{
							type: 'button',
							className: 'utilfoge-sidebar-tab' + ( activeTab === 'lexicon' ? ' is-active' : '' ),
							onClick: function () { setActiveTab( 'lexicon' ); },
						},
						'Lexicon'
					)
				),
				notice && el( 'div', { className: 'utilfoge-sidebar-toast' }, notice ),

				activeTab === 'nuance' && el(
					Fragment,
					null,
					el(
						PanelBody,
						{ title: 'Style Guide Tokens', initialOpen: true },
						colorKeys.length === 0
							? el( 'p', { style: { fontSize: '12px', color: '#646970' } }, 'No color tokens defined.' )
							: el(
								'div',
								{ className: 'utilfoge-sidebar-swatches' },
								colorKeys.map( function ( k ) {
									return el(
										'button',
										{
											type: 'button',
											key: k,
											className: 'utilfoge-sidebar-swatch',
											title: 'Copy var(' + k + ')',
											onClick: function () {
												if ( navigator.clipboard ) navigator.clipboard.writeText( 'var(' + k + ')' );
												flash( 'Copied var(' + k + ')' );
											},
										},
										el( 'div', { className: 'utilfoge-sidebar-swatch__color', style: { background: storeState.tokens.colors[ k ] } } ),
										el( 'div', null, k.replace( /^--/, '' ) )
									);
								} )
							)
					),
					el(
						PanelBody,
						{ title: 'Blocks Elements', initialOpen: true },
						componentsList.length === 0
							? el(
								'div',
								null,
								el( 'p', { style: { fontSize: '12px', color: '#646970', marginTop: 0 } }, 'No unsynced Blocks Elements yet.' ),
								el(
									Button,
									{ variant: 'primary', isSmall: true, href: config.addElementUrl, target: '_blank' },
									'+ Add Blocks Elements'
								)
							)
							: componentsList.map( function ( comp ) {
								return el(
									'div',
									{ key: comp.slug, className: 'utilfoge-sidebar-item' },
									el(
										'div',
										null,
										el( 'strong', null, comp.label ),
										el( 'span', { className: 'utilfoge-sidebar-meta' }, comp.category )
									),
									el(
										Button,
										{ variant: 'secondary', isSmall: true, onClick: function () { insertComponent( comp ); } },
										'Insert'
									)
								);
							} ),
						el( 'p', { style: { marginTop: '10px', marginBottom: 0 } },
							el( Button, { variant: 'link', isSmall: true, href: config.nuanceUrl, target: '_blank' }, 'Open Nuance Workbench' )
						)
					),
					el(
						PanelBody,
						{ title: 'Theme Templates', initialOpen: false },
						themeTemplates.map( function ( tpl ) {
							return el(
								'div',
								{ key: tpl.slug, className: 'utilfoge-sidebar-item' },
								el(
									'div',
									null,
									el( 'strong', null, tpl.label ),
									el( 'code', { style: { display: 'block', fontSize: '10px' } }, tpl.hook )
								)
							);
						} )
					)
				),

				activeTab === 'lexicon' && el(
					Fragment,
					null,
					editing ? el(
						PanelBody,
						{ title: 'Edit: ' + ( editing.selector || 'New Class' ), initialOpen: true },
						el( TextControl, {
							label: 'Selector',
							value: editing.selector,
							placeholder: '.wpids-custom-card',
							onChange: function ( v ) { setEditing( Object.assign( {}, editing, { selector: v } ) ); },
						} ),
						el(
							'div',
							{ className: 'utilfoge-sidebar-subtabs' },
							el(
								'button',
								{
									type: 'button',
									className: editorMode === 'visual' ? 'is-active' : '',
									onClick: function () { setEditorMode( 'visual' ); },
								},
								'Visual'
							),
							el(
								'button',
								{
									type: 'button',
									className: editorMode === 'css' ? 'is-active' : '',
									onClick: function () { setEditorMode( 'css' ); },
								},
								'CSS Mode'
							)
						),
						editorMode === 'visual' ? el(
							'div',
							{ className: 'utilfoge-visual-controls' },
							el( TextControl, {
								label: 'Color',
								placeholder: 'var(--contrast)',
								onChange: function ( v ) { setEditing( Object.assign( {}, editing, { css: appendCssDecl( editing.css, 'color', v ) } ) ); },
							} ),
							el( TextControl, {
								label: 'Background',
								placeholder: 'var(--base-3)',
								onChange: function ( v ) { setEditing( Object.assign( {}, editing, { css: appendCssDecl( editing.css, 'background', v ) } ) ); },
							} ),
							el( TextControl, {
								label: 'Padding',
								placeholder: '1.5rem',
								onChange: function ( v ) { setEditing( Object.assign( {}, editing, { css: appendCssDecl( editing.css, 'padding', v ) } ) ); },
							} ),
							el( TextControl, {
								label: 'Border Radius',
								placeholder: 'var(--radius-md)',
								onChange: function ( v ) { setEditing( Object.assign( {}, editing, { css: appendCssDecl( editing.css, 'border-radius', v ) } ) ); },
							} ),
							el( TextControl, {
								label: 'Display / Gap',
								placeholder: 'flex / 1rem',
								onChange: function ( v ) {
									var parts = v.split( '/' );
									var nextCss = appendCssDecl( editing.css, 'display', parts[ 0 ] || '' );
									if ( parts[ 1 ] ) nextCss = appendCssDecl( nextCss, 'gap', parts[ 1 ] );
									setEditing( Object.assign( {}, editing, { css: nextCss } ) );
								},
							} )
						) : el(
							Fragment,
							null,
							el( TextareaControl, {
								label: 'CSS Declarations',
								rows: 6,
								value: editing.css,
								placeholder: 'padding: 1.5rem;\nbackground: var(--base-3);',
								onChange: function ( v ) { setEditing( Object.assign( {}, editing, { css: v } ) ); },
							} ),
							allTokenKeys.length > 0 && el(
								'div',
								{ className: 'utilfoge-token-chips' },
								allTokenKeys.slice( 0, 12 ).map( function ( tk ) {
									return el(
										'button',
										{
											type: 'button',
											key: tk,
											onClick: function () {
												var sep = editing.css ? ' ' : '';
												setEditing( Object.assign( {}, editing, { css: editing.css + sep + 'var(' + tk + ')' } ) );
											},
										},
										tk
									);
								} )
							)
						),
						el(
							'div',
							{ style: { display: 'flex', flexWrap: 'wrap', gap: '6px', marginTop: '10px' } },
							el( Button, { variant: 'primary', isSmall: true, onClick: saveStyle }, 'Save Style' ),
							el( Button, { variant: 'secondary', isSmall: true, onClick: extractFromSelectedBlock }, 'Extract Block' ),
							el( Button, { variant: 'tertiary', isSmall: true, onClick: function () { setEditing( null ); } }, 'Cancel' )
						)
					) : el(
						Fragment,
						null,
						el(
							PanelBody,
							{ title: 'Design Tokens', initialOpen: false },
							colorKeys.map( function ( k ) {
								return el(
									'div',
									{ key: k, className: 'utilfoge-sidebar-token-row' },
									el( 'code', null, k ),
									el( 'input', {
										type: 'color',
										value: /^#[0-9a-fA-F]{6}$/.test( storeState.tokens.colors[ k ] ) ? storeState.tokens.colors[ k ] : '#2563eb',
										onChange: function ( e ) {
											storeState.tokens.colors[ k ] = e.target.value;
											notify();
										},
									} )
								);
							} ),
							el( 'p', { style: { marginTop: '10px', marginBottom: 0 } },
								el( Button, { variant: 'primary', isSmall: true, onClick: saveColors }, 'Save Tokens' )
							)
						),
						el(
							PanelBody,
							{ title: 'Global Styles', initialOpen: true },
							el(
								Button,
								{
									variant: 'primary',
									isSmall: true,
									style: { marginBottom: '10px' },
									onClick: function () {
										setEditorMode( 'css' );
										setEditing( { selector: '.uf-new-class', name: 'uf-new-class', label: 'New Class', category: 'General', css: '' } );
									},
								},
								'+ New Class'
							),
							storeState.classes.length === 0
								? el( 'p', { style: { fontSize: '12px', color: '#646970' } }, 'No classes saved yet.' )
								: storeState.classes.map( function ( item ) {
									return el(
										'div',
										{ key: item.name, className: 'utilfoge-sidebar-item' },
										el(
											'button',
											{
												type: 'button',
												className: 'utilfoge-sidebar-class-btn',
												title: 'Apply .' + item.name + ' to selected block',
												onClick: function () { applyClassToSelected( item.name ); },
											},
											el( 'code', null, item.selector || ( '.' + item.name ) )
										),
										el(
											'div',
											{ style: { display: 'flex', gap: '4px', alignItems: 'center' } },
											el( 'span', { className: 'utilfoge-lexicon-badge' }, sourceBadge( item.source ) ),
											el(
												Button,
												{
													variant: 'tertiary',
													isSmall: true,
													onClick: function () {
														setEditorMode( 'css' );
														setEditing( Object.assign( {}, item ) );
													},
												},
												'Edit'
											)
										)
									);
								} ),
							el( 'p', { style: { marginTop: '10px', marginBottom: 0 } },
								el( Button, { variant: 'link', isSmall: true, href: config.lexiconUrl, target: '_blank' }, 'Manage in Lexicon' )
							)
						)
					)
				)
			);
		}

		wp.plugins.registerPlugin( 'utilfoge-foundry-sidebar', {
			icon: brandIcon,
			render: FoundrySidebarApp,
		} );
	}
} )( window.wp );
