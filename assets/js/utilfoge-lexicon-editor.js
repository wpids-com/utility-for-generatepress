( function ( wp ) {
	if ( ! wp || ! wp.hooks || ! wp.compose || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var config = window.utilfogeLexiconData || {};
	var enableAttrs = !!config.enableCustomAttrs;
	var enableAutocomplete = !!config.enableClassAutocomplete;
	var classList = Array.isArray( config.classes ) ? config.classes : [];
	var nuanceColors = config.nuanceColors && typeof config.nuanceColors === 'object' ? config.nuanceColors : {};

	var addFilter = wp.hooks.addFilter;
	var createHigherOrderComponent = wp.compose.createHigherOrderComponent;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var InspectorAdvancedControls = wp.blockEditor.InspectorAdvancedControls;
	var TextControl = wp.components.TextControl;
	var Button = wp.components.Button;
	var PanelBody = wp.components.PanelBody;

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
		for ( var i = 0; i < classList.length; i++ ) {
			if ( classList[ i ].name === clsName ) {
				return classList[ i ];
			}
		}
		return null;
	}

	function sourceBadge( src ) {
		if ( src === 'gb_pro' || src === 'css_mode' ) return 'GS/CSS';
		if ( src === 'nuance' ) return 'Nuance';
		return 'Lexicon';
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

			var fieldRef = useRef( null );

			var attrs = props.attributes || {};
			var currentClasses = parseClasses( attrs.className );
			var customAttrs = Array.isArray( attrs.utilfogeCustomAttrs ) ? attrs.utilfogeCustomAttrs : [];

			// Gently hide the native plain text "Additional CSS class(es)" field so the Pill picker replaces it seamlessly.
			useEffect( function () {
				if ( ! enableAutocomplete || ! fieldRef.current ) {
					return;
				}
				var advPanel = fieldRef.current.closest( '.block-editor-block-inspector__advanced' );
				if ( ! advPanel ) {
					return;
				}
				var labels = advPanel.querySelectorAll( 'label' );
				labels.forEach( function ( label ) {
					var text = ( label.textContent || '' ).toLowerCase();
					if ( text.indexOf( 'additional css class' ) !== -1 ) {
						var wrapper = label.closest( '.components-base-control' );
						if ( wrapper && ! wrapper.contains( fieldRef.current ) ) {
							wrapper.classList.add( 'utilfoge-lexicon-hide-native' );
						}
					}
				} );
			} );

			function setClasses( nextArr, toggledName, added ) {
				var unique = [];
				nextArr.forEach( function ( c ) {
					var clean = ( c || '' ).trim().replace( /^\.+/, '' );
					if ( clean && unique.indexOf( clean ) === -1 ) {
						unique.push( clean );
					}
				} );

				var update = { className: unique.join( ' ' ) };

				// Keep GenerateBlocks globalClasses synced when toggling a Global Style / CSS Mode class.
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

			var suggestions = classList.filter( function ( item ) {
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
				InspectorAdvancedControls && el(
					InspectorAdvancedControls,
					null,
					enableAutocomplete && el(
						'div',
						{ className: 'utilfoge-lexicon-field', ref: fieldRef },
						el( 'label', { className: 'utilfoge-lexicon-label' }, 'Additional CSS Class(es)' ),
						el(
							'div',
							{
								className: 'utilfoge-lexicon-pillbox',
								onClick: function () { setOpen( true ); },
							},
							currentClasses.map( function ( cls ) {
								return el(
									'span',
									{ key: cls, className: 'utilfoge-lexicon-pill' },
									el( 'span', null, cls ),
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
					),
					enableAttrs && el(
						'div',
						{ className: 'utilfoge-custom-attrs' },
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

	// Register lightweight Nuance / Lexicon sidebar (GB Pro-style live switching inside WP Editor).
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

		wp.plugins.registerPlugin( 'utilfoge-foundry-sidebar', {
			icon: brandIcon,
			render: function () {
				var colorKeys = Object.keys( nuanceColors );
				return el(
					PluginSidebar,
					{ name: 'utilfoge-foundry-sidebar', title: 'Nuance & Lexicon', icon: brandIcon },
					el(
						PanelBody,
						{ title: 'Color Tokens', initialOpen: true },
						colorKeys.length === 0
							? el( 'p', { style: { fontSize: '12px', color: '#646970' } }, 'No Nuance tokens defined yet.' )
							: el(
								'div',
								{ className: 'utilfoge-sidebar-swatches' },
								colorKeys.map( function ( k ) {
									return el(
										'div',
										{ key: k, className: 'utilfoge-sidebar-swatch', title: k + ': ' + nuanceColors[ k ] },
										el( 'div', { className: 'utilfoge-sidebar-swatch__color', style: { background: nuanceColors[ k ] } } ),
										el( 'div', null, k.replace( /^--/, '' ) )
									);
								} )
							),
						el( 'p', { style: { marginTop: '10px', marginBottom: 0 } },
							el( Button, { variant: 'secondary', isSmall: true, href: config.nuanceUrl, target: '_blank' }, 'Open Nuance' )
						)
					),
					el(
						PanelBody,
						{ title: 'Global Styles & Classes', initialOpen: true },
						classList.length === 0
							? el( 'p', { style: { fontSize: '12px', color: '#646970' } }, 'No classes synced yet.' )
							: classList.slice( 0, 30 ).map( function ( item ) {
								return el(
									'div',
									{
										key: item.name,
										style: {
											display: 'flex',
											justifyContent: 'space-between',
											alignItems: 'center',
											padding: '4px 0',
											borderBottom: '1px solid #f0f0f1',
											fontSize: '12px',
										},
									},
									el( 'code', null, item.selector || ( '.' + item.name ) ),
									el( 'span', { className: 'utilfoge-lexicon-badge' }, sourceBadge( item.source ) )
								);
							} ),
						el( 'p', { style: { marginTop: '10px', marginBottom: 0 } },
							el( Button, { variant: 'secondary', isSmall: true, href: config.lexiconUrl, target: '_blank' }, 'Manage Lexicon' )
						)
					)
				);
			},
		} );
	}
} )( window.wp );
