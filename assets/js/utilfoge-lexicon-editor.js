( function ( wp ) {
	if ( ! wp || ! wp.hooks || ! wp.compose || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var config = window.utilfogeLexiconData || {};
	var enableAttrs = !!config.enableCustomAttrs;
	var enableAutocomplete = !!config.enableClassAutocomplete;
	var classList = Array.isArray( config.classes ) ? config.classes : [];

	var addFilter = wp.hooks.addFilter;
	var createHigherOrderComponent = wp.compose.createHigherOrderComponent;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var Button = wp.components.Button;

	function isTargetBlock( name ) {
		return typeof name === 'string' && name.indexOf( 'generateblocks/' ) === 0;
	}

	function parseClasses( str ) {
		return ( str || '' )
			.split( /\s+/ )
			.map( function ( c ) { return c.trim(); } )
			.filter( Boolean );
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

	var withLexiconControls = createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			if ( ! isTargetBlock( props.name ) ) {
				return el( BlockEdit, props );
			}

			var _useStateQuery = useState( '' );
			var query = _useStateQuery[ 0 ];
			var setQuery = _useStateQuery[ 1 ];

			var attrs = props.attributes || {};
			var currentClasses = parseClasses( attrs.className );
			var customAttrs = Array.isArray( attrs.utilfogeCustomAttrs ) ? attrs.utilfogeCustomAttrs : [];

			function toggleClass( clsName ) {
				var next;
				if ( currentClasses.indexOf( clsName ) !== -1 ) {
					next = currentClasses.filter( function ( c ) { return c !== clsName; } );
				} else {
					next = currentClasses.concat( [ clsName ] );
				}
				props.setAttributes( { className: next.join( ' ' ) } );
			}

			function updateAttrRow( idx, field, val ) {
				var next = customAttrs.map( function ( row, i ) {
					if ( i !== idx ) {
						return row;
					}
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

			var filteredClasses = classList.filter( function ( item ) {
				if ( ! query ) {
					return true;
				}
				var q = query.toLowerCase();
				return (
					( item.name && item.name.toLowerCase().indexOf( q ) !== -1 ) ||
					( item.label && item.label.toLowerCase().indexOf( q ) !== -1 )
				);
			} ).slice( 0, 20 );

			return el(
				Fragment,
				null,
				el( BlockEdit, props ),
				el(
					InspectorControls,
					null,
					enableAutocomplete && el(
						PanelBody,
						{ title: 'Lexicon — Class Picker', initialOpen: false },
						el( TextControl, {
							label: 'Search Classes (Nuance / Lexicon / CSS Mode)',
							value: query,
							onChange: setQuery,
							placeholder: 'e.g. wpids-btn-primary',
						} ),
						filteredClasses.length === 0
							? el( 'p', { style: { fontSize: '12px', color: '#6b7280' } }, 'No matching classes found. Sync or add classes in Foundry → Lexicon.' )
							: el(
								'div',
								{ style: { display: 'flex', flexWrap: 'wrap', gap: '6px', marginTop: '6px' } },
								filteredClasses.map( function ( item ) {
									var active = currentClasses.indexOf( item.name ) !== -1;
									return el(
										Button,
										{
											key: item.name,
											isSmall: true,
											variant: active ? 'primary' : 'secondary',
											onClick: function () { toggleClass( item.name ); },
											title: ( item.source || 'lexicon' ) + ( item.description ? ' — ' + item.description : '' ),
										},
										item.name
									);
								} )
							)
					),
					enableAttrs && el(
						PanelBody,
						{ title: 'Lexicon — Custom Attributes', initialOpen: false },
						customAttrs.map( function ( row, idx ) {
							return el(
								'div',
								{
									key: idx,
									style: {
										display: 'grid',
										gridTemplateColumns: '1fr 1fr auto',
										gap: '6px',
										alignItems: 'center',
										marginBottom: '8px',
									},
								},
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
							{ style: { fontSize: '11px', color: '#6b7280', marginTop: '8px' } },
							'Supports safe data-*, aria-*, role, rel, target, id, tabindex, loading, title. Inline on* handlers are blocked.'
						)
					)
				)
			);
		};
	}, 'withLexiconControls' );

	addFilter( 'editor.BlockEdit', 'utilfoge-lexicon/inspector-controls', withLexiconControls );
} )( window.wp );
