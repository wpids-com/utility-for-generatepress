( function () {
	'use strict';

	function closeAllMenus( except ) {
		document.querySelectorAll( '[data-uf-menu-root]' ).forEach( function ( root ) {
			if ( root === except ) {
				return;
			}
			var panel = root.querySelector( '[data-uf-menu-panel]' );
			var toggle = root.querySelector( '[data-uf-menu-toggle]' );
			if ( panel ) {
				panel.hidden = true;
			}
			if ( toggle ) {
				toggle.setAttribute( 'aria-expanded', 'false' );
			}
		} );
	}

	function positionFloatingMenu( toggle, panel ) {
		panel.style.position = 'fixed';
		panel.style.right = 'auto';
		panel.style.bottom = 'auto';
		panel.style.margin = '0';
		panel.style.zIndex = '100050';
		var rect = toggle.getBoundingClientRect();
		var pw = panel.offsetWidth || 220;
		var ph = panel.offsetHeight || 140;
		var left = Math.max( 12, Math.min( rect.right - pw, window.innerWidth - pw - 12 ) );
		var top = rect.bottom + 6;
		if ( top + ph > window.innerHeight - 12 && rect.top - ph - 6 > 12 ) {
			top = rect.top - ph - 6;
		}
		panel.style.left = Math.round( left ) + 'px';
		panel.style.top = Math.round( top ) + 'px';
	}

	function initMenus() {
		document.addEventListener( 'click', function ( e ) {
			var toggle = e.target.closest( '[data-uf-menu-toggle]' );
			if ( toggle ) {
				e.preventDefault();
				e.stopPropagation();
				var root = toggle.closest( '[data-uf-menu-root]' );
				var panel = root ? root.querySelector( '[data-uf-menu-panel]' ) : null;
				if ( ! panel ) {
					return;
				}
				var isOpen = ! panel.hidden;
				closeAllMenus( root );
				panel.hidden = isOpen;
				toggle.setAttribute( 'aria-expanded', isOpen ? 'false' : 'true' );
				if ( ! isOpen ) {
					positionFloatingMenu( toggle, panel );
				}
				return;
			}

			if ( e.target.closest( '[data-uf-menu-panel]' ) ) {
				var clickedAction = e.target.closest( 'a, button' );
				if ( clickedAction && ! clickedAction.disabled ) {
					setTimeout( function () { closeAllMenus( null ); }, 20 );
				}
				return;
			}

			closeAllMenus( null );
		} );

		window.addEventListener( 'resize', function () { closeAllMenus( null ); } );
		window.addEventListener( 'scroll', function () { closeAllMenus( null ); }, true );
	}

	function openModal( id ) {
		var modal = typeof id === 'string' ? document.getElementById( id ) : id;
		if ( ! modal ) {
			return;
		}
		modal.hidden = false;
		var firstInput = modal.querySelector( 'input:not([type="hidden"]), textarea, select, button' );
		if ( firstInput ) {
			setTimeout( function () { firstInput.focus(); }, 30 );
		}
	}

	function closeModal( modal ) {
		if ( modal ) {
			modal.hidden = true;
		}
	}

	window.utilfogeUI = window.utilfogeUI || {};
	window.utilfogeUI.openModal = openModal;
	window.utilfogeUI.closeModal = closeModal;

	function initModals() {
		document.addEventListener( 'click', function ( e ) {
			var opener = e.target.closest( '[data-uf-open-modal]' );
			if ( opener ) {
				e.preventDefault();
				openModal( opener.getAttribute( 'data-uf-open-modal' ) );
				return;
			}
			var closer = e.target.closest( '[data-uf-modal-close]' );
			if ( closer ) {
				e.preventDefault();
				closeModal( closer.closest( '[data-uf-modal], [role="dialog"], .uf-dialog-backdrop' ) );
				return;
			}
			if ( e.target.matches( '[data-uf-modal], .uf-dialog-backdrop' ) ) {
				closeModal( e.target );
			}
		} );

		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key !== 'Escape' ) {
				return;
			}
			closeAllMenus( null );
			document.querySelectorAll( '[data-uf-modal]:not([hidden])' ).forEach( function ( m ) {
				closeModal( m );
			} );
		} );
	}

	function initTableFilters() {
		document.querySelectorAll( '[data-uf-filter-table]' ).forEach( function ( container ) {
			var rows = Array.prototype.slice.call( container.querySelectorAll( '[data-uf-row]' ) );
			var tabs = Array.prototype.slice.call( container.querySelectorAll( '[data-uf-filter-tab]' ) );
			var selects = Array.prototype.slice.call( container.querySelectorAll( '[data-uf-filter-select]' ) );
			var searchInput = container.querySelector( '[data-uf-search]' );
			var emptyState = container.querySelector( '[data-uf-empty]' );
			var activeTab = 'all';

			function apply() {
				var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
				var activeFilters = selects.map( function ( sel ) {
					return {
						attr: sel.getAttribute( 'data-uf-filter-select' ),
						val: ( sel.value || '' ).toLowerCase(),
					};
				} );

				var visible = 0;
				rows.forEach( function ( row ) {
					var show = true;

					if ( activeTab && activeTab !== 'all' ) {
						var tabTokens = ( row.getAttribute( 'data-uf-tabs' ) || '' ).toLowerCase().split( /\s+/ );
						if ( tabTokens.indexOf( activeTab ) === -1 ) {
							show = false;
						}
					}

					activeFilters.forEach( function ( f ) {
						if ( ! show || ! f.val ) {
							return;
						}
						var rowVal = ( row.getAttribute( 'data-uf-' + f.attr ) || '' ).toLowerCase();
						if ( rowVal !== f.val ) {
							show = false;
						}
					} );

					if ( show && q ) {
						var haystack = ( row.getAttribute( 'data-uf-search-text' ) || row.textContent || '' ).toLowerCase();
						if ( haystack.indexOf( q ) === -1 ) {
							show = false;
						}
					}

					row.style.display = show ? '' : 'none';
					row.classList.toggle( 'gp-table-row--first', show && visible === 0 );
					if ( show ) {
						visible++;
					}
				} );

				if ( emptyState ) {
					emptyState.hidden = visible > 0;
				}
			}

			tabs.forEach( function ( tab ) {
				tab.addEventListener( 'click', function () {
					activeTab = ( tab.getAttribute( 'data-uf-filter-tab' ) || 'all' ).toLowerCase();
					tabs.forEach( function ( t ) {
						t.classList.toggle( 'is-active', t === tab );
						t.setAttribute( 'aria-selected', t === tab ? 'true' : 'false' );
					} );
					apply();
				} );
			} );

			selects.forEach( function ( sel ) {
				sel.addEventListener( 'change', apply );
			} );

			if ( searchInput ) {
				searchInput.addEventListener( 'input', apply );
			}

			apply();
		} );
	}

	function initSwitches() {
		document.addEventListener( 'click', function ( e ) {
			var sw = e.target.closest( '[data-uf-switch]' );
			if ( ! sw || sw.disabled ) {
				return;
			}
			var targetId = sw.getAttribute( 'data-uf-switch' );
			var input = targetId ? document.getElementById( targetId ) : sw.parentNode.querySelector( 'input[type="checkbox"]' );
			var next = sw.getAttribute( 'aria-checked' ) !== 'true';
			sw.setAttribute( 'aria-checked', next ? 'true' : 'false' );
			sw.classList.toggle( 'is-checked', next );
			if ( input ) {
				input.checked = next;
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		} );
	}

	function initCopyButtons() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( '[data-uf-copy]' );
			if ( ! btn || ! navigator.clipboard ) {
				return;
			}
			var text = btn.getAttribute( 'data-uf-copy' ) || '';
			navigator.clipboard.writeText( text ).then( function () {
				var labelEl = btn.querySelector( '.uf-popover-item__label' ) || btn;
				var prev = labelEl.textContent;
				labelEl.textContent = 'Copied';
				setTimeout( function () { labelEl.textContent = prev; }, 1200 );
			} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initMenus();
		initModals();
		initTableFilters();
		initSwitches();
		initCopyButtons();
	} );
} )();
