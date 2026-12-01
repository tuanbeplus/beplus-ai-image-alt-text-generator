/**
 * Beplus AI Image Alt Text Generator — Admin Settings script.
 *
 * @package BeplusAiImageAltTextGenerator
 */

( function ( $ ) {
	'use strict';

	/**
	 * Escape a value for safe HTML insertion.
	 *
	 * @param {*} value Raw value.
	 * @return {string} Escaped string.
	 */
	function esc( value ) {
		if ( value === null || value === undefined ) {
			return '';
		}
		return String( value )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	$( document ).ready( function () {
		initFormSubmitSync();
		initTestConnection();
		initPresetToggle();
		initSiteAnalyser();
		initBackupActions();
		initBackupViewer();
		initModelPicker();
		initLogs();
		initProviderTabs();
		initRemoveKey();
	} );

	/**
	 * Guarantee that dropdown model value is synchronized to hidden input on form submit.
	 */
	function initFormSubmitSync() {
		$( '#beplus-settings-form' ).on( 'submit', function () {
			$( '.beplus-model-select' ).each( function () {
				var $sel = $( this );
				var targetId = $sel.data( 'target' );
				var $inp = $( '#' + targetId );
				if ( $sel.is( ':visible' ) ) {
					var val = $sel.val();
					if ( val && val !== '__custom__' ) {
						$inp.val( val );
					}
				}
			} );
		} );
	}

	/**
	 * Model picker: dropdown <-> manual entry, and keeping the hidden input in
	 * sync.
	 *
	 * The options themselves are rendered by PHP from the bundled model catalogue
	 * (`Providers\ModelCatalog`). There is no discovery request here: the list is
	 * the same on every install and changes only with a plugin update (D-038).
	 */
	function initModelPicker() {
		// Dropdown change handler: mirror the chosen id into the submitted input.
		$( document ).on( 'change', '.beplus-model-select', function () {
			var $select = $( this );
			var targetId = $select.data( 'target' );
			var $input = $( '#' + targetId );
			var val = $select.val();

			if ( val ) {
				$input.val( val );
			}
		} );

		// Toggle manual input link.
		$( document ).on( 'click', '.beplus-toggle-manual', function ( e ) {
			e.preventDefault();
			var provider = $( this ).data( 'provider' );
			var $select = $( '#' + provider + '_model_select' );
			var $input = $( '#' + provider + '_model' );

			if ( $input.is( ':visible' ) ) {
				$input.hide();
				$select.show();
				if ( $select.val() && $select.val() !== '__custom__' ) {
					$input.val( $select.val() );
				}
				$( this ).text( 'Switch to manual model entry' );
			} else {
				$select.hide();
				$input.show().focus();
				$( this ).text( 'Switch back to model dropdown' );
			}
		} );
	}

	/**
	 * Error log: refresh and clear.
	 */
	function initLogs() {
		var $output = $( '#beplus-log-output' );
		var $status = $( '#beplus-logs-status' );

		if ( ! $output.length ) {
			return;
		}

		$( '#beplus-refresh-logs' ).on( 'click', function ( e ) {
			e.preventDefault();

			$.ajax( {
				url: beplusAltText.restUrl + 'logs',
				method: 'GET',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				dataType: 'json'
			} )
				.done( function ( response ) {
					var lines = response && Array.isArray( response.lines ) ? response.lines : [];
					$output.val( lines.join( '\n' ) );
					$status.html( '<span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.logsRefreshed ) + '</span>' );
				} )
				.fail( function () {
					$status.html( '<span class="beplus-badge beplus-badge-danger">' + esc( beplusAltText.i18n.requestFailed ) + '</span>' );
				} );
		} );

		$( '#beplus-clear-logs' ).on( 'click', function ( e ) {
			e.preventDefault();

			if ( ! window.confirm( beplusAltText.i18n.confirmClearLogs ) ) {
				return;
			}

			$.ajax( {
				url: beplusAltText.restUrl + 'logs/clear',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				dataType: 'json'
			} )
				.done( function () {
					$output.val( '' );
					$status.html( '<span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.logsCleared ) + '</span>' );
				} )
				.fail( function () {
					$status.html( '<span class="beplus-badge beplus-badge-danger">' + esc( beplusAltText.i18n.requestFailed ) + '</span>' );
				} );
		} );
	}

	/**
	 * Test API connection button handler.
	 */
	function initTestConnection() {
		$( '.beplus-test-btn' ).on( 'click', function ( e ) {
			e.preventDefault();

			var $btn = $( this );
			var provider = $btn.data( 'provider' );
			var $status = $( '#' + provider + '-status' );
			var $keyInput = $( '#' + provider + '_api_key' );
			var apiKey = $keyInput.val();
			var $modelInput = $( '#' + provider + '_model' );
			var model = $modelInput.val();
			var baseUrl = $( '#' + provider + '_base_url' ).val() || '';

			$btn.prop( 'disabled', true );
			$status.html( '<span class="spinner is-active" style="float:none;margin:0 6px;"></span> ' + beplusAltText.i18n.testing );

			$.ajax( {
				url: beplusAltText.restUrl + 'test-connection',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( {
					provider: provider,
					api_key: apiKey,
					model: model,
					base_url: baseUrl
				} ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					var $pill = $btn.closest( '.beplus-alt-settings__card' ).find( '.beplus-provider-pill' );

					if ( response && response.success ) {
						$status.html( '<span class="beplus-badge beplus-badge-success">' + esc( response.message ) + '</span>' );
						$pill.removeClass( 'is-missing' ).addClass( 'is-ready' ).text( beplusAltText.i18n.connected );
					} else {
						var msg = ( response && response.message ) ? response.message : 'Connection failed.';
						$status.html( '<span class="beplus-badge beplus-badge-danger">' + esc( msg ) + '</span>' );
					}
				} )
				.fail( function ( jqXHR ) {
					var err = ( jqXHR.responseJSON && jqXHR.responseJSON.message ) ? jqXHR.responseJSON.message : 'HTTP Error ' + jqXHR.status;
					$status.html( '<span class="beplus-badge beplus-badge-danger">' + esc( err ) + '</span>' );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
	}

	/**
	 * Show the card that belongs to the selected preset.
	 *
	 * General and E-commerce have no extra fields, so both extra cards stay hidden.
	 * "Current Site Brand" reveals the analysis card, "Custom" reveals the prompt
	 * editors.
	 */
	function initPresetToggle() {
		var $select = $( '#prompt_preset' );

		if ( ! $select.length ) {
			return;
		}

		function sync() {
			var value = String( $select.val() );

			$( '#beplus-site-profile-card' ).toggleClass( 'is-hidden', 'site_brand' !== value );
			$( '#beplus-custom-prompt-card' ).toggleClass( 'is-hidden', 'custom' !== value );

			var $option = $select.find( 'option:selected' );
			var desc = $option.data( 'description' );

			if ( desc ) {
				$( '#beplus-preset-desc' ).text( desc );
			}
		}

		$select.on( 'change', sync );
		sync();
	}

	/**
	 * "Analyse this site": read the install and preview the generated preset.
	 *
	 * The endpoint stores nothing. The preview fills the two textareas so the user
	 * can edit them, and saving the form is what persists it.
	 */
	function initSiteAnalyser() {
		var $btn = $( '#beplus-analyse-site' );
		var $status = $( '#beplus-analyse-status' );
		var $pill = $( '#beplus-site-profile-pill' );
		var $summary = $( '#beplus-site-summary' );

		if ( ! $btn.length ) {
			return;
		}

		$btn.on( 'click', function ( e ) {
			e.preventDefault();

			$btn.prop( 'disabled', true );
			$status.removeClass( 'is-error' ).html(
				'<span class="spinner is-active" style="float:none;margin:0 6px;"></span> ' +
				esc( beplusAltText.i18n.analysingSite || 'Reading this site…' )
			);

			$.ajax( {
				url: beplusAltText.restUrl + 'site/analyze',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( { refresh: true } ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						$status.addClass( 'is-error' ).text( beplusAltText.i18n.requestFailed );
						return;
					}

					$( '#site_system_prompt' ).val( response.system || '' );
					$( '#site_instruction' ).val( response.instruction || '' );

					// The profile must travel with the form, or saving keeps the prompt
					// and loses the analysis (D-043).
					$( '#site_profile' ).val( JSON.stringify( response.profile || {} ) );

					$pill.removeClass( 'is-missing' ).addClass( 'is-ready' ).text( beplusAltText.i18n.siteAnalysed || 'Analysed' );
					$summary.text( response.summary || '' );
					$status.removeClass( 'is-error' ).text( beplusAltText.i18n.siteAnalysedHint || 'Review the prompt below, then save.' );

					// Select the preset the analysis belongs to, so saving stores it.
					$( '#prompt_preset' ).val( 'site_brand' ).trigger( 'change' );
				} )
				.fail( function ( jqXHR ) {
					var err = ( jqXHR.responseJSON && jqXHR.responseJSON.message )
						? jqXHR.responseJSON.message
						: beplusAltText.i18n.requestFailed;

					$status.addClass( 'is-error' ).text( err );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
	}

	/**
	 * "View file": show a snapshot's JSON contents in a modal.
	 */
	function initBackupViewer() {
		var $modal = $( '#beplus-backup-viewer' );

		if ( ! $modal.length ) {
			return;
		}

		function close() {
			$modal.hide();
			$( 'body' ).removeClass( 'beplus-modal-open' );
		}

		$( document ).on( 'click', '.beplus-view-backup-btn', function ( e ) {
			e.preventDefault();

			var $btn = $( this );
			var backupId = $btn.data( 'backup-id' );

			$btn.prop( 'disabled', true );
			$( '#beplus-backup-viewer-file' ).text( backupId );
			$( '#beplus-backup-viewer-body' ).text( '…' );
			$modal.show();
			$( 'body' ).addClass( 'beplus-modal-open' );

			$.ajax( {
				url: beplusAltText.restUrl + 'backups/read',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( { backup_id: backupId } ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( response && response.success && response.payload ) {
						$( '#beplus-backup-viewer-file' ).text( response.file || backupId );
						$( '#beplus-backup-viewer-body' ).text( JSON.stringify( response.payload, null, 2 ) );
					} else {
						$( '#beplus-backup-viewer-body' ).text( ( response && response.error ) || beplusAltText.i18n.backupLoadFail );
					}
				} )
				.fail( function () {
					$( '#beplus-backup-viewer-body' ).text( beplusAltText.i18n.backupLoadFail );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );

		$modal.on( 'click', '.beplus-backup-viewer__close', close );

		$modal.on( 'click', function ( e ) {
			if ( e.target === this ) {
				close();
			}
		} );

		$( document ).on( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && $modal.is( ':visible' ) ) {
				close();
			}
		} );
	}

	/**
	 * Backup rollback and delete actions.
	 */
	function initBackupActions() {
		// Rollback button.
		$( document ).on( 'click', '.beplus-rollback-btn', function ( e ) {
			e.preventDefault();

			var backupId = $( this ).data( 'backup-id' );
			if ( ! window.confirm( beplusAltText.i18n.confirmRollback ) ) {
				return;
			}

			var $btn = $( this );
			$btn.prop( 'disabled', true ).text( 'Restoring...' );

			$.ajax( {
				url: beplusAltText.restUrl + 'backups/rollback',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( { backup_id: backupId } ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( response && response.success ) {
						alert( 'Successfully restored ' + response.restored + ' image alt texts!' );
						window.location.reload();
					} else {
						alert( 'Rollback error: ' + ( ( response && response.error ) ? response.error : 'Unknown error' ) );
					}
				} )
				.fail( function () {
					alert( 'Network request failed.' );
				} )
				.always( function () {
					$btn.prop( 'disabled', false ).text( 'Rollback / Restore' );
				} );
		} );

		// Delete backup button.
		$( document ).on( 'click', '.beplus-delete-backup-btn', function ( e ) {
			e.preventDefault();

			var backupId = $( this ).data( 'backup-id' );
			if ( ! window.confirm( beplusAltText.i18n.confirmDelete ) ) {
				return;
			}

			var $row = $( '#backup-row-' + backupId );

			$.ajax( {
				url: beplusAltText.restUrl + 'backups/delete',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( { backup_id: backupId } ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( response && response.success ) {
						$row.fadeOut( 300, function () { $( this ).remove(); } );
					} else {
						alert( 'Delete failed.' );
					}
				} );
		} );
	}

	/**
	 * "Remove key" button: confirm then mark the hidden clear field so the
	 * server wipes the stored secret on save.
	 */
	function initRemoveKey() {
		$( document ).on( 'click', '.beplus-remove-key-btn', function () {
			var $btn      = $( this );
			var msg       = $btn.data( 'confirm' ) || 'Remove this API key?';
			var fieldId   = $btn.data( 'field' );
			var clearId   = $btn.data( 'clear' );

			if ( ! window.confirm( msg ) ) {
				return;
			}

			// Mark the clear flag so sanitize_settings() wipes the key on save.
			$( '#' + clearId ).val( '1' );

			// Visual: replace the saved-key placeholder with empty state and
			// hide the remove button + hint so it is obvious the key is queued
			// for removal.
			$( '#' + fieldId )
				.val( '' )
				.attr( 'placeholder', 'Key will be removed on save' )
				.addClass( 'beplus-key-pending-remove' );

			$btn.prop( 'disabled', true ).text( 'Key queued for removal' );
			$( '#' + fieldId + '-hint' ).hide();
		} );
	}

	/**
	 * Provider tabs: horizontal tab bar that shows/hides panels without a page
	 * reload. The active tab id is kept in sessionStorage so a save-and-redirect
	 * returns to the same provider.
	 */
	function initProviderTabs() {
		var $wrap = $( '.beplus-provider-tabs' );

		if ( ! $wrap.length ) {
			return;
		}

		var STORAGE_KEY = 'beplus_provider_tab';

		/**
		 * Activate a tab by its data-tab value.
		 *
		 * @param {string} tabId
		 */
		function activate( tabId ) {
			var $tabs   = $wrap.find( '.beplus-provider-tabs__tab' );
			var $panels = $wrap.find( '.beplus-provider-tabs__panel' );

			$tabs.each( function () {
				var isThis = $( this ).data( 'tab' ) === tabId;
				$( this )
					.toggleClass( 'is-active', isThis )
					.attr( 'aria-selected', isThis ? 'true' : 'false' );
			} );

			$panels.each( function () {
				$( this ).toggleClass( 'is-active', $( this ).attr( 'id' ) === 'beplus-provider-panel-' + tabId );
			} );

			try {
				sessionStorage.setItem( STORAGE_KEY, tabId );
			} catch ( e ) { /* storage blocked */ }
		}

		// Restore previously open tab (survives the save redirect).
		var stored  = '';
		try { stored = sessionStorage.getItem( STORAGE_KEY ) || ''; } catch ( e ) { /* blocked */ }

		var defaultTab = $wrap.data( 'default-tab' ) || 'active_provider';
		var openTab    = stored && $wrap.find( '[data-tab="' + stored + '"]' ).length ? stored : defaultTab;

		activate( openTab );

		// Click handler.
		$wrap.on( 'click', '.beplus-provider-tabs__tab', function () {
			activate( $( this ).data( 'tab' ) );
		} );
	}

} )( jQuery );
