/******/ (function() { // webpackBootstrap
/*!****************************************!*\
  !*** ./admin/js/src/admin-settings.js ***!
  \****************************************/
/**
 * Beplus AI Image Alt Text Generator — Admin Settings script.
 *
 * @package BeplusAiImageAltTextGenerator
 */

( function ( $ ) {
	'use strict';

	var autoFetchTimers = {};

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
		initBackupActions();
		initBackupViewer();
		initModelDiscovery();
		initLogs();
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
	 * Model auto-discovery, reload buttons, and manual entry toggling.
	 */
	function initModelDiscovery() {
		// Auto-fetch on page load if API key exists.
		if ( $( '#gemini_api_key' ).val() ) {
			fetchModels( 'gemini' );
		}
		if ( $( '#openai_api_key' ).val() ) {
			fetchModels( 'openai' );
		}
		if ( $( '#anthropic_api_key' ).val() ) {
			fetchModels( 'anthropic' );
		}
		if ( $( '#commandcode_api_key' ).val() ) {
			fetchModels( 'commandcode' );
		}
		[ 'deepseek', 'grok', 'openrouter' ].forEach( function ( provider ) {
			if ( $( '#' + provider + '_api_key' ).val() || $( '#' + provider + '_base_url' ).val() ) {
				fetchModels( provider );
			}
		} );
		if ( $( '#custom_api_key' ).val() && $( '#custom_base_url' ).val() ) {
			fetchModels( 'custom' );
		}

		// Reload button click.
		$( document ).on( 'click', '.beplus-reload-models-btn', function ( e ) {
			e.preventDefault();
			var provider = $( this ).data( 'provider' );
			fetchModels( provider );
		} );

		// Auto-fetch when API key is typed or pasted (debounced).
		$( '#gemini_api_key, #openai_api_key, #anthropic_api_key, #commandcode_api_key, #deepseek_api_key, #grok_api_key, #openrouter_api_key, #custom_api_key, #custom_base_url, #deepseek_base_url, #grok_base_url, #openrouter_base_url' ).on( 'input change paste', function () {
			var $input = $( this );
			var provider = $input.attr( 'id' ).replace( '_api_key', '' ).replace( '_base_url', '' );

			if ( autoFetchTimers[ provider ] ) {
				clearTimeout( autoFetchTimers[ provider ] );
			}

			autoFetchTimers[ provider ] = setTimeout( function () {
				if ( $input.val().trim().length > 5 ) {
					fetchModels( provider );
				}
			}, 600 );
		} );

		// Dropdown change handler.
		$( document ).on( 'change', '.beplus-model-select', function () {
			var $select = $( this );
			var targetId = $select.data( 'target' );
			var $input = $( '#' + targetId );
			var val = $select.val();

			if ( val === '__custom__' ) {
				$select.hide();
				$input.show().focus();
			} else {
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
	 * Fetch models dynamically via REST API.
	 *
	 * @param {string} provider Provider identifier ('gemini', 'openai').
	 */
	function fetchModels( provider ) {
		var $select = $( '#' + provider + '_model_select' );
		var $input = $( '#' + provider + '_model' );
		var $hint = $( '#' + provider + '-model-hint' );
		var $btn = $( '.beplus-reload-models-btn[data-provider="' + provider + '"]' );
		var apiKey = $( '#' + provider + '_api_key' ).val() || '';
		var baseUrl = $( '#' + provider + '_base_url' ).val() || '';

		if ( 'custom' === provider && ! baseUrl ) {
			$hint.html( '<span style="color:#ef4444;">Enter the API base URL first.</span>' );
			return;
		}

		$btn.prop( 'disabled', true );
		$select.prop( 'disabled', true );
		$hint.html( '<span class="is-loading"><span class="spinner is-active" style="float:none;margin:0 4px;"></span> Discovering available models...</span>' );

		$.ajax( {
			url: beplusAltText.restUrl + 'models',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( {
				provider: provider,
				api_key: apiKey,
				base_url: baseUrl
			} ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				if ( response && response.ok && Array.isArray( response.models ) && response.models.length > 0 ) {
					$select.empty();

					var $recGroup = $( '<optgroup label="Recommended (Fast / Flash)"></optgroup>' );
					var $allGroup = $( '<optgroup label="All Models (' + response.models.length + ' available)"></optgroup>' );

					var currentVal = ( $input.val() || '' ).trim();
					var matchFound = false;
					var selectedDone = false;

					// If no model set yet, default to first recommended model or first model.
					if ( ! currentVal ) {
						var defaultModel = response.models.find( function ( m ) { return m.recommended; } );
						currentVal = defaultModel ? defaultModel.id : response.models[ 0 ].id;
						$input.val( currentVal );
					}

					response.models.forEach( function ( m ) {
						var label = m.name !== m.id ? ( m.name + ' (' + m.id + ')' ) : m.id;
						var isMatch = ( m.id === currentVal || m.id.endsWith( '/' + currentVal ) );

						if ( isMatch ) {
							matchFound = true;
						}

						if ( m.recommended ) {
							var $recOpt = $( '<option></option>' ).val( m.id ).text( label );
							if ( isMatch && ! selectedDone ) {
								$recOpt.prop( 'selected', true );
								selectedDone = true;
							}
							$recGroup.append( $recOpt );
						}

						var $opt = $( '<option></option>' ).val( m.id ).text( label );
						if ( isMatch && ! selectedDone ) {
							$opt.prop( 'selected', true );
							selectedDone = true;
						}
						$allGroup.append( $opt );
					} );

					if ( $recGroup.children().length > 0 ) {
						$select.append( $recGroup );
					}
					$select.append( $allGroup );
					$select.append( '<option value="__custom__">-- Enter custom model manually --</option>' );

					if ( ! matchFound && currentVal ) {
						// Custom model preserved.
						$input.show();
						$select.hide();
						$( '.beplus-toggle-manual[data-provider="' + provider + '"]' ).text( 'Switch back to model dropdown' );
					} else {
						$select.show();
						$input.hide();
						if ( $select.val() && $select.val() !== '__custom__' ) {
							$input.val( $select.val() );
						}
					}

					$hint.html( '<span class="is-success">✓ Discovered ' + response.count + ' models</span> from <strong>' + response.provider + '</strong>. Select a model below:' );
				} else {
					$hint.html( '<span style="color:#ef4444;">Could not discover models automatically. Please enter your model ID manually.</span>' );
					$select.hide();
					$input.show();
				}
			} )
			.fail( function () {
				$hint.html( '<span class="description">Select an AI model or enter a custom one.</span>' );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
				$select.prop( 'disabled', false );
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
						$status.html( '<span class="beplus-badge beplus-badge-success">' + response.message + '</span>' );
						$pill.removeClass( 'is-missing' ).addClass( 'is-ready' ).text( beplusAltText.i18n.connected );
					} else {
						var msg = ( response && response.message ) ? response.message : 'Connection failed.';
						$status.html( '<span class="beplus-badge beplus-badge-danger">' + msg + '</span>' );
					}
				} )
				.fail( function ( jqXHR ) {
					var err = ( jqXHR.responseJSON && jqXHR.responseJSON.message ) ? jqXHR.responseJSON.message : 'HTTP Error ' + jqXHR.status;
					$status.html( '<span class="beplus-badge beplus-badge-danger">' + err + '</span>' );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
	}

	/**
	 * Toggle custom prompt fields visibility based on preset selection.
	 */
	function initPresetToggle() {
		var $select = $( '#prompt_preset' );
		var $customRows = $( '.beplus-custom-prompt-row' );

		$select.on( 'change', function () {
			if ( 'custom' === $( this ).val() ) {
				$customRows.show();
			} else {
				$customRows.hide();
			}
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

} )( jQuery );

/******/ })()
;
//# sourceMappingURL=admin-settings.js.map