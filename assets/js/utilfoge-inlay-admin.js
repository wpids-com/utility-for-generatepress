( function () {
	'use strict';

	// 1. Pre-editor "Choose Inlay Type" Modal trigger on list/edit screens.
	function initTypeModal() {
		var modal = document.getElementById( 'uf-inlay-type-modal' );
		if ( ! modal ) {
			return;
		}
		var closeBtn = document.getElementById( 'uf-inlay-modal-close' );
		var cancelBtn = document.getElementById( 'uf-inlay-modal-cancel' );
		var autoOpen = modal.getAttribute( 'data-auto-open' ) === '1';

		function openModal() {
			modal.hidden = false;
		}
		function closeModal() {
			modal.hidden = true;
		}

		document.querySelectorAll( '.page-title-action' ).forEach( function ( btn ) {
			var href = btn.getAttribute( 'href' ) || '';
			if ( href.indexOf( 'post_type=utilfoge_hook' ) !== -1 || href.indexOf( 'post-new.php' ) !== -1 ) {
				btn.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					openModal();
				} );
			}
		} );

		if ( closeBtn ) closeBtn.addEventListener( 'click', closeModal );
		if ( cancelBtn ) cancelBtn.addEventListener( 'click', closeModal );
		modal.addEventListener( 'click', function ( e ) {
			if ( e.target === modal && ! autoOpen ) {
				closeModal();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' && ! modal.hidden && ! autoOpen ) {
				closeModal();
			}
		} );

		if ( autoOpen ) {
			openModal();
		}
	}

	// 2. Horizontal Tabs inside Inlay Meta Box.
	function initMetaTabs() {
		document.querySelectorAll( '.uf-inlay-metabox-wrap' ).forEach( function ( wrap ) {
			var buttons = wrap.querySelectorAll( '.uf-inlay-tab-btn' );
			var panes = wrap.querySelectorAll( '.uf-inlay-tab-pane' );
			buttons.forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					var target = btn.getAttribute( 'data-tab' );
					buttons.forEach( function ( b ) {
						b.classList.toggle( 'is-active', b === btn );
						b.setAttribute( 'aria-selected', b === btn ? 'true' : 'false' );
					} );
					panes.forEach( function ( p ) {
						p.classList.toggle( 'is-active', p.getAttribute( 'data-pane' ) === target );
					} );
				} );
			} );
		} );
	}

	// 3. Hook dropdown -> toggle Custom Hook Name field.
	function initCustomHookToggle() {
		var hookSel = document.getElementById( 'utilfoge_hook_name' );
		var customRow = document.getElementById( 'uf-custom-hook-row' );
		if ( ! hookSel || ! customRow ) {
			return;
		}
		function sync() {
			customRow.style.display = hookSel.value === 'custom' ? '' : 'none';
		}
		hookSel.addEventListener( 'change', sync );
		sync();
	}

	// 4. Display Rules dynamic row helpers.
	window.ufToggleIdsInput = function ( sel ) {
		var input = sel && sel.parentNode ? sel.parentNode.querySelector( 'input[type="text"]' ) : null;
		if ( input ) {
			input.style.display = sel.value === 'specific_ids' ? 'inline-block' : 'none';
		}
	};

	window.ufAddDrRow = function ( listId, ruleName, idsName ) {
		var list = document.getElementById( listId );
		var tpl = document.getElementById( 'uf-dr-options-tpl' );
		if ( ! list || ! tpl ) {
			return;
		}
		var row = document.createElement( 'div' );
		row.className = 'uf-dr-item';

		var sel = document.createElement( 'select' );
		sel.name = ruleName;
		sel.innerHTML = tpl.innerHTML;
		sel.addEventListener( 'change', function () {
			window.ufToggleIdsInput( sel );
		} );

		var input = document.createElement( 'input' );
		input.type = 'text';
		input.name = idsName;
		input.placeholder = 'IDs: 12, 45';
		input.style.display = 'none';

		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'button button-small';
		btn.textContent = 'Remove';
		btn.addEventListener( 'click', function () {
			row.remove();
		} );

		row.appendChild( sel );
		row.appendChild( input );
		row.appendChild( btn );
		list.appendChild( row );
	};

	// 5. Initialize CodeMirror on Hook code editor textarea when WP Code Editor is enqueued.
	function initCodeEditor() {
		var textarea = document.getElementById( 'utilfoge_inlay_code_editor' );
		if ( ! textarea || ! window.wp || ! window.wp.codeEditor || ! window.utilfogeCodeEditorSettings ) {
			return;
		}
		window.wp.codeEditor.initialize( textarea, window.utilfogeCodeEditorSettings );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initTypeModal();
		initMetaTabs();
		initCustomHookToggle();
		initCodeEditor();
	} );
} )();
