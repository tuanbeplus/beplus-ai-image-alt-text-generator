/**
 * Beplus AI Image Alt Text Generator — Bulk Generator orchestrator.
 *
 * @package BeplusAiImageAltTextGenerator
 */

( function ( $ ) {
	'use strict';

	var state = {
		running: false,
		cancelled: false,
		queue: [],
		total: 0,
		done: 0,
		startTime: 0,
		batchSize: 10,
		snapshotIds: [],
		singleRow: false,
		singleRowId: 0,
		scope: 'all_linked',
		missingOnly: true,
		postTypes: [],
		taxonomies: [],
		stats: { total_targeted: 0, missing_alt: 0, has_alt: 0 },
		statuses: {},
		allIds: []
	};

	var saveTimer = null;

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

	/**
	 * Escape a value for safe HTML attribute insertion.
	 *
	 * @param {*} value Raw value.
	 * @return {string} Escaped string.
	 */
	function escAttr( value ) {
		return esc( value );
	}

	$( document ).ready( function () {
		initScopeToggle();
		initSelectAllToggles();
		initScanner();
		initTableSelection();
		initGeneration();
		initQuickButtons();
		restoreScanState();
	} );

	/**
	 * Show/hide the advanced post-type/taxonomy panel.
	 */
	function initScopeToggle() {
		var $scope = $( '#scan_scope' );
		var $panel = $( '#advanced-panel' );

		function sync( animate ) {
			var open = 'advanced' === $scope.val();
			$panel.toggleClass( 'is-open', open );

			if ( animate ) {
				$panel.stop( true, true )[ open ? 'slideDown' : 'slideUp' ]( 120 );
			}
		}

		$scope.on( 'change', function () {
			sync( true );
		} );
		sync( false );
	}

	/**
	 * "Select all" links inside the advanced panel.
	 */
	function initSelectAllToggles() {
		$( document ).on( 'click', '.beplus-toggle-all', function ( e ) {
			e.preventDefault();

			var selector = $( this ).data( 'target' );
			var $boxes = $( selector );
			var allChecked = $boxes.length > 0 && $boxes.filter( ':checked' ).length === $boxes.length;

			$boxes.prop( 'checked', ! allChecked );
		} );
	}

	/**
	 * Collect the advanced panel selection.
	 *
	 * @return {{post_types: Array, taxonomies: Array}} Selection payload.
	 */
	function getAdvancedSelection() {
		return {
			post_types: $( '.beplus-cpt-check:checked' ).map( function () { return $( this ).val(); } ).get(),
			taxonomies: $( '.beplus-tax-check:checked' ).map( function () { return $( this ).val(); } ).get()
		};
	}

	/**
	 * Scan and render the results table.
	 */
	function initScanner() {
		$( '#btn-scan-media' ).on( 'click', function ( e ) {
			e.preventDefault();

			var $btn = $( this );
			var scope = $( '#scan_scope' ).val();
			var missingOnly = $( '#scan_missing_only' ).is( ':checked' );
			var advanced = getAdvancedSelection();

			if ( 'advanced' === scope && advanced.post_types.length === 0 && advanced.taxonomies.length === 0 ) {
				window.alert( beplusAltText.i18n.pickTarget );
				return;
			}

			$btn.prop( 'disabled', true ).addClass( 'is-loading' );

			$.ajax( {
				url: beplusAltText.restUrl + 'scan',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( {
					scope: scope,
					missing_only: missingOnly,
					post_types: advanced.post_types,
					taxonomies: advanced.taxonomies
				} ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						window.alert( beplusAltText.i18n.requestFailed );
						return;
					}

					state.batchSize = parseInt( beplusAltText.settings.batch_size, 10 ) || 10;
					state.scope = scope;
					state.missingOnly = missingOnly;
					state.postTypes = advanced.post_types;
					state.taxonomies = advanced.taxonomies;
					state.allIds = ( response.attachment_ids || [] ).map( function ( id ) {
						return parseInt( id, 10 );
					} );
					state.stats = {
						total_targeted: parseInt( response.total_targeted, 10 ) || 0,
						missing_alt: parseInt( response.missing_alt, 10 ) || 0,
						has_alt: parseInt( response.has_alt, 10 ) || 0
					};
					state.statuses = {};

					renderStats( state.stats );
					renderRows( response.items || [] );
					$( '#review-panel' ).slideDown();
					persistState( true );
				} )
				.fail( function () {
					window.alert( beplusAltText.i18n.requestFailed );
				} )
				.always( function () {
					$btn.prop( 'disabled', false ).removeClass( 'is-loading' );
				} );
		} );
	}

	/**
	 * Persist the current scan state so a reload does not require scanning again.
	 *
	 * @param {boolean} immediate Skip the debounce.
	 */
	function persistState( immediate ) {
		if ( ! immediate ) {
			if ( saveTimer ) {
				window.clearTimeout( saveTimer );
			}
			saveTimer = window.setTimeout( function () {
				sendState();
			}, 700 );
			return;
		}

		sendState();
	}

	/**
	 * POST the scan state to the server.
	 */
	function sendState() {
		saveTimer = null;

		$.ajax( {
			url: beplusAltText.restUrl + 'scan/state',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( {
				scope: state.scope,
				missing_only: state.missingOnly,
				post_types: state.postTypes,
				taxonomies: state.taxonomies,
				stats: state.stats,
				attachment_ids: state.allIds,
				statuses: state.statuses
			} ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} );
	}

	/**
	 * Restore a previously saved scan on page load.
	 */
	function restoreScanState() {
		$.ajax( {
			url: beplusAltText.restUrl + 'scan/state',
			method: 'GET',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			dataType: 'json'
		} )
			.done( function ( response ) {
				var saved = response && response.state ? response.state : null;

				if ( ! saved || ! Array.isArray( saved.attachment_ids ) || saved.attachment_ids.length === 0 ) {
					return;
				}

				applySavedScope( saved );

				state.scope = saved.scope || 'all_linked';
				state.missingOnly = !! saved.missing_only;
				state.postTypes = saved.post_types || [];
				state.taxonomies = saved.taxonomies || [];
				state.stats = saved.stats || { total_targeted: saved.attachment_ids.length, missing_alt: 0, has_alt: 0 };
				state.statuses = saved.statuses && typeof saved.statuses === 'object' ? saved.statuses : {};
				state.allIds = saved.attachment_ids.map( function ( id ) {
					return parseInt( id, 10 );
				} );

				renderStats( state.stats );
				loadRestoredRows();
			} );
	}

	/**
	 * Apply a saved scope/advanced selection to the form controls.
	 *
	 * @param {Object} saved Saved state.
	 */
	function applySavedScope( saved ) {
		if ( saved.scope ) {
			$( '#scan_scope' ).val( saved.scope ).trigger( 'change' );
		}

		$( '#scan_missing_only' ).prop( 'checked', !! saved.missing_only );

		$( '.beplus-cpt-check' ).prop( 'checked', false );
		( saved.post_types || [] ).forEach( function ( slug ) {
			$( '.beplus-cpt-check[value="' + slug + '"]' ).prop( 'checked', true );
		} );

		$( '.beplus-tax-check' ).prop( 'checked', false );
		( saved.taxonomies || [] ).forEach( function ( slug ) {
			$( '.beplus-tax-check[value="' + slug + '"]' ).prop( 'checked', true );
		} );
	}

	/**
	 * Rebuild the table rows for a restored scan, in chunks.
	 */
	function loadRestoredRows() {
		var ids = state.allIds.slice();
		var chunkSize = 200;
		var index = 0;

		$( '#review-table-body' ).empty();
		$( '#review-panel' ).slideDown();

		function next() {
			if ( index >= ids.length ) {
				$( '#check-all-images' ).prop( 'checked', false );
				applySavedStatuses();
				updateSelectionCount();
				return;
			}

			var chunk = ids.slice( index, index + chunkSize );

			$.ajax( {
				url: beplusAltText.restUrl + 'scan/rows',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( { attachment_ids: chunk } ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( response && response.success && Array.isArray( response.items ) ) {
						response.items.forEach( function ( item, i ) {
							renderRow( item, index + i );
						} );
					}
				} )
				.always( function () {
					index += chunk.length;
					next();
				} );
		}

		next();
	}

	/**
	 * Render the scan statistics.
	 *
	 * @param {Object} stats Stats payload.
	 */
	function renderStats( stats ) {
		$( '#stat-total' ).text( Number( stats.total_targeted || 0 ).toLocaleString() );
		$( '#stat-missing' ).text( Number( stats.missing_alt || 0 ).toLocaleString() );
		$( '#stat-has-alt' ).text( Number( stats.has_alt || 0 ).toLocaleString() );
		$( '#scan-stats-grid' ).slideDown();
	}

	/**
	 * Render scan results.
	 *
	 * @param {Array} items Row payloads.
	 */
	function renderRows( items ) {
		var $tbody = $( '#review-table-body' ).empty();

		if ( ! items.length ) {
			$tbody.append(
				'<tr><td colspan="8" class="beplus-empty-row">' + esc( beplusAltText.i18n.noImages ) + '</td></tr>'
			);
			updateSelectionCount();
			return;
		}

		items.forEach( function ( item, index ) {
			renderRow( item, index );
		} );

		$( '#check-all-images' ).prop( 'checked', false );
		applySavedStatuses();
		updateSelectionCount();
	}

	/**
	 * Build and append one row.
	 *
	 * @param {Object} item  Row payload.
	 * @param {number} index Zero-based position.
	 */
	function renderRow( item, index ) {
		var id = parseInt( item.attachment_id, 10 );
		var thumb = item.thumb_url
			? '<img src="' + esc( item.thumb_url ) + '" class="beplus-table-thumb" alt="">'
			: '<span class="beplus-table-thumb beplus-table-thumb--empty"></span>';

		var row = '<tr id="item-row-' + id + '" data-attachment-id="' + id + '">' +
			'<th scope="row" class="check-column"><input type="checkbox" class="beplus-row-check" value="' + id + '"></th>' +
			'<td class="beplus-col-no">' + ( index + 1 ) + '</td>' +
			'<td class="beplus-col-thumb">' + thumb + '</td>' +
			'<td><strong class="beplus-row-title">' + esc( item.title || '—' ) + '</strong>' +
				'<div class="beplus-row-meta">' + esc( item.role || '' ) + '</div></td>' +
			'<td class="beplus-col-current"><span class="beplus-current-alt">' +
				( item.old_alt ? esc( item.old_alt ) : '<em>' + esc( beplusAltText.i18n.empty ) + '</em>' ) +
				'</span></td>' +
			'<td class="beplus-col-gen">' +
				'<textarea class="beplus-gen-alt" rows="2" data-attachment-id="' + id + '" ' +
					'placeholder="' + escAttr( beplusAltText.i18n.genPlaceholder ) + '" disabled></textarea>' +
			'</td>' +
			'<td class="beplus-col-status"><span class="beplus-badge beplus-badge-idle">' + esc( beplusAltText.i18n.pending ) + '</span></td>' +
			'<td class="beplus-col-action">' +
				'<button type="button" class="button button-small beplus-row-gen-btn" data-attachment-id="' + id + '">' +
					esc( beplusAltText.i18n.generate ) +
				'</button>' +
				'<button type="button" class="button button-small button-primary beplus-row-save-btn" data-attachment-id="' + id + '" style="display:none;margin-top:4px;">' +
					esc( beplusAltText.i18n.save ) +
				'</button>' +
			'</td>' +
			'</tr>';

		$( '#review-table-body' ).append( row );
	}

	/**
	 * Re-apply persisted statuses (and generated text) after a render or restore.
	 */
	function applySavedStatuses() {
		Object.keys( state.statuses ).forEach( function ( key ) {
			var id = parseInt( key, 10 );
			var status = state.statuses[ key ];
			var $row = $( '#item-row-' + id );

			if ( ! $row.length ) {
				return;
			}

			if ( 'saved' === status ) {
				var alt = $row.find( '.beplus-current-alt' ).text();
				var $ta = $row.find( '.beplus-gen-alt' );

				if ( alt && alt.trim() && alt.trim() !== '' ) {
					$ta.val( alt ).prop( 'disabled', false ).data( 'saved', alt );
				}

				$row.find( '.beplus-col-status' ).html( '<span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.saved ) + '</span>' );
				$row.find( '.beplus-row-gen-btn' ).removeClass( 'button-primary' ).text( beplusAltText.i18n.regenerate );
			} else if ( 'error' === status ) {
				$row.find( '.beplus-col-status' ).html( '<span class="beplus-badge beplus-badge-danger">' + esc( beplusAltText.i18n.error ) + '</span>' );
			}
		} );
	}

	/**
	 * Row checkbox + select-all handling.
	 */
	function initTableSelection() {
		$( document ).on( 'change', '#check-all-images', function () {
			$( '.beplus-row-check' ).prop( 'checked', $( this ).is( ':checked' ) );
			updateSelectionCount();
		} );

		$( document ).on( 'change', '.beplus-row-check', function () {
			var total = $( '.beplus-row-check' ).length;
			var checked = $( '.beplus-row-check:checked' ).length;

			$( '#check-all-images' ).prop( 'checked', total > 0 && total === checked );
			updateSelectionCount();
		} );
	}

	/**
	 * Refresh the "Generate Selected" button state.
	 */
	function updateSelectionCount() {
		var count = $( '.beplus-row-check:checked' ).length;
		$( '#selected-count' ).text( count );
		$( '#btn-generate-selected' ).prop( 'disabled', count === 0 );
	}

	/**
	 * Get attachment IDs for selectable rows.
	 *
	 * @param {string} selector Row checkbox selector.
	 * @return {Array} Attachment IDs.
	 */
	function collectIds( selector ) {
		return $( selector ).map( function () {
			return parseInt( $( this ).val(), 10 );
		} ).get().filter( function ( id ) { return id > 0; } );
	}

	/**
	 * Wire the three generation entry points.
	 */
	function initGeneration() {
		$( document ).on( 'click', '.beplus-row-gen-btn', function ( e ) {
			e.preventDefault();
			var id = parseInt( $( this ).data( 'attachment-id' ), 10 );
			if ( id > 0 ) {
				startGeneration( [ id ], true );
			}
		} );

		$( '#btn-generate-selected' ).on( 'click', function ( e ) {
			e.preventDefault();
			startGeneration( collectIds( '.beplus-row-check:checked' ), false );
		} );

		$( '#btn-generate-all' ).on( 'click', function ( e ) {
			e.preventDefault();
			startGeneration( collectIds( '.beplus-row-check' ), false );
		} );

		$( '#btn-cancel-generating' ).on( 'click', function ( e ) {
			e.preventDefault();
			state.cancelled = true;
		} );

		// Enable "Save" only when the generated text differs from what was stored.
		$( document ).on( 'input', '.beplus-gen-alt', function () {
			var $ta = $( this );
			var saved = $ta.data( 'saved' ) || '';
			var $saveBtn = $ta.closest( 'tr' ).find( '.beplus-row-save-btn' );

			$saveBtn.toggle( $ta.val().trim() !== String( saved ).trim() );
		} );

		$( document ).on( 'click', '.beplus-row-save-btn', function ( e ) {
			e.preventDefault();

			var $btn = $( this );
			var id = parseInt( $btn.data( 'attachment-id' ), 10 );
			var $ta = $( '#item-row-' + id ).find( '.beplus-gen-alt' );
			var alt = $ta.val();

			if ( ! alt || ! alt.trim() ) {
				return;
			}

			$btn.prop( 'disabled', true ).text( beplusAltText.i18n.saving );

			$.ajax( {
				url: beplusAltText.restUrl + 'batch/apply-single',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( {
					attachment_id: id,
					alt_text: alt
				} ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( response && response.success ) {
						$ta.data( 'saved', alt );
						state.statuses[ id ] = 'saved';
						persistState( false );
						$( '#item-row-' + id ).find( '.beplus-col-status' ).html( '<span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.saved ) + '</span>' );
						$btn.hide();
					} else {
						window.alert( beplusAltText.i18n.requestFailed );
					}
				} )
				.fail( function () {
					window.alert( beplusAltText.i18n.requestFailed );
				} )
				.always( function () {
					$btn.prop( 'disabled', false ).text( beplusAltText.i18n.save );
				} );
		} );
	}

	/**
	 * Run generation for a set of attachments.
	 *
	 * @param {Array}   ids         Attachment IDs.
	 * @param {boolean} singleRow   Whether this run was started from a row button.
	 */
	function startGeneration( ids, singleRow ) {
		if ( state.running ) {
			return;
		}

		if ( ! ids || ids.length === 0 ) {
			window.alert( beplusAltText.i18n.pickImages );
			return;
		}

		state.running = true;
		state.cancelled = false;
		state.queue = ids.slice();
		state.total = ids.length;
		state.done = 0;
		state.startTime = Date.now();
		state.snapshotIds = ids.slice();
		state.singleRow = !! singleRow && ids.length === 1;
		state.singleRowId = state.singleRow ? ids[ 0 ] : 0;

		if ( state.singleRow ) {
			// Show a spinner over the row's textarea instead of the top progress bar.
			$( '#item-row-' + state.singleRowId ).find( '.beplus-col-gen' ).addClass( 'is-loading' );
			$( '#item-row-' + state.singleRowId ).find( '.beplus-row-gen-btn, .beplus-row-save-btn' ).prop( 'disabled', true );
		} else {
			$( '#progress-container' ).slideDown();
			$( '#btn-cancel-generating' ).show();
			$( '#btn-generate-all, #btn-generate-selected' ).prop( 'disabled', true );
			updateProgress();
		}

		runChunk( true );
	}

	/**
	 * Send the next chunk.
	 *
	 * @param {boolean} isFirst Whether this is the first chunk of the run.
	 */
	function runChunk( isFirst ) {
		if ( state.cancelled ) {
			finishGeneration( beplusAltText.i18n.cancelled );
			return;
		}

		if ( state.queue.length === 0 ) {
			finishGeneration( beplusAltText.i18n.completed );
			return;
		}

		var chunk = state.queue.splice( 0, state.batchSize );

		if ( ! state.singleRow ) {
			$( '#progress-current-info' ).html(
				'<span class="spinner is-active" style="float:none;margin:0 4px;"></span> ' +
				esc( beplusAltText.i18n.generating ) + ' (' + chunk.length + ')'
			);
		}

		$.ajax( {
			url: beplusAltText.restUrl + 'batch/generate',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( {
				attachment_ids: chunk,
				is_first_batch: isFirst,
				all_target_ids: isFirst ? state.snapshotIds : []
			} ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				if ( response && response.success && response.results ) {
					markRows( response.results );
					state.done += chunk.length;
					updateProgress();
				} else {
					markRowsFailed( chunk, ( response && response.error ) || beplusAltText.i18n.requestFailed );
					state.done += chunk.length;
					updateProgress();
				}
			} )
			.fail( function () {
				markRowsFailed( chunk, beplusAltText.i18n.requestFailed );
				state.done += chunk.length;
				updateProgress();
			} )
			.always( function () {
				persistState( false );
				runChunk( false );
			} );
	}

	/**
	 * Apply result rows to the table.
	 *
	 * @param {Array} results Batch results.
	 */
	function markRows( results ) {
		results.forEach( function ( item ) {
			var id = parseInt( item.attachment_id, 10 );
			var $row = $( '#item-row-' + id );
			if ( ! $row.length ) {
				return;
			}

			var $status = $row.find( '.beplus-col-status' );
			var $textarea = $row.find( '.beplus-gen-alt' );
			var $saveBtn = $row.find( '.beplus-row-save-btn' );

			if ( 'success' === item.status && item.new_alt ) {
				state.statuses[ id ] = 'saved';
				$textarea.val( item.new_alt ).prop( 'disabled', false ).data( 'saved', item.new_alt );
				$saveBtn.hide().prop( 'disabled', false );

				if ( item.flags && item.flags.length ) {
					$status.html( '<span class="beplus-badge beplus-badge-warning" title="' + esc( item.flags.join( ', ' ) ) + '">' + esc( beplusAltText.i18n.saved ) + ' *</span>' );
				} else {
					$status.html( '<span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.saved ) + '</span>' );
				}

				$row.find( '.beplus-row-gen-btn' )
					.removeClass( 'button-primary' )
					.text( beplusAltText.i18n.regenerate );
			} else {
				var errText = item.error ? String( item.error ) : '';
				$status.html(
					'<span class="beplus-badge beplus-badge-danger" title="' + esc( errText ) + '">' + esc( beplusAltText.i18n.error ) + '</span>' +
					( errText ? '<span class="beplus-row-error">' + esc( errText.slice( 0, 160 ) ) + '</span>' : '' )
				);
			}
		} );
	}

	/**
	 * Mark a chunk as failed.
	 *
	 * @param {Array}  ids   Attachment IDs.
	 * @param {string} error Error message.
	 */
	function markRowsFailed( ids, error ) {
		ids.forEach( function ( id ) {
			state.statuses[ parseInt( id, 10 ) ] = 'error';
			$( '#item-row-' + id )
				.find( '.beplus-col-status' )
				.html( '<span class="beplus-badge beplus-badge-danger" title="' + esc( error ) + '">' + esc( beplusAltText.i18n.error ) + '</span>' );
		} );
	}

	/**
	 * Update the progress bar.
	 */
	function updateProgress() {
		var pct = state.total > 0 ? Math.min( 100, Math.round( ( state.done / state.total ) * 100 ) ) : 0;

		$( '#progress-percent' ).text( pct + '%' );
		$( '#progress-counts' ).text( state.done.toLocaleString() + ' / ' + state.total.toLocaleString() );
		$( '#progress-fill' ).css( 'width', pct + '%' );

		if ( state.done > 0 && state.total > state.done ) {
			var elapsed = ( Date.now() - state.startTime ) / 1000;
			var speed = state.done / elapsed;
			var remaining = Math.round( ( state.total - state.done ) / ( speed || 1 ) );
			var mins = Math.floor( remaining / 60 );
			var secs = remaining % 60;
			$( '#progress-eta' ).text( 'ETA: ~' + mins + 'm ' + secs + 's' );
		} else if ( state.done >= state.total ) {
			$( '#progress-eta' ).text( '' );
		}
	}

	/**
	 * Reset UI after a run finishes.
	 *
	 * @param {string} message Final message.
	 */
	function finishGeneration( message ) {
		state.running = false;
		state.cancelled = false;
		state.queue = [];

		$( '.beplus-col-gen.is-loading' ).removeClass( 'is-loading' );
		$( '.beplus-row-gen-btn, .beplus-row-save-btn' ).prop( 'disabled', false );

		$( '#btn-cancel-generating' ).hide();
		$( '#btn-generate-all' ).prop( 'disabled', false );
		updateSelectionCount();

		if ( state.singleRow ) {
			state.singleRow = false;
			state.singleRowId = 0;
		} else {
			$( '#progress-current-info' ).html( '<strong class="beplus-progress-done">' + esc( message ) + '</strong>' );
		}
	}

	/**
	 * Quick generate buttons in the Media Library and product editor.
	 */
	function initQuickButtons() {
		$( document ).on( 'click', '.beplus-quick-gen-btn', function ( e ) {
			e.preventDefault();

			var $btn = $( this );
			var attachId = parseInt( $btn.data( 'attachment-id' ), 10 );
			var $col = $( '#beplus-col-' + attachId );

			$btn.prop( 'disabled', true ).text( beplusAltText.i18n.generating );

			$.ajax( {
				url: beplusAltText.restUrl + 'batch/generate',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( {
					attachment_ids: [ attachId ],
					is_first_batch: true,
					all_target_ids: [ attachId ]
				} ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( response && response.success && response.results && response.results[ 0 ] ) {
						var res = response.results[ 0 ];
						if ( 'success' === res.status ) {
							$col.html( '<span class="beplus-alt-preview">' + esc( res.new_alt ) + '</span><br><span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.updated ) + '</span>' );
						} else {
							window.alert( ( res.error || beplusAltText.i18n.requestFailed ) );
							$btn.prop( 'disabled', false ).text( beplusAltText.i18n.generateAiAlt );
						}
					}
				} )
				.fail( function () {
					window.alert( beplusAltText.i18n.requestFailed );
					$btn.prop( 'disabled', false ).text( beplusAltText.i18n.generateAiAlt );
				} );
		} );

		$( document ).on( 'click', '.beplus-btn-generate-product-images', function ( e ) {
			e.preventDefault();

			var $btn = $( this );
			var idsStr = $btn.data( 'attachment-ids' );
			var $status = $( '.beplus-product-gen-status' );

			if ( ! idsStr ) {
				return;
			}

			var ids = idsStr.toString().split( ',' ).map( function ( id ) {
				return parseInt( id.trim(), 10 );
			} ).filter( function ( id ) { return id > 0; } );

			if ( ids.length === 0 ) {
				return;
			}

			$btn.prop( 'disabled', true );
			$status.show().html( '<span class="spinner is-active" style="float:none;"></span> ' + esc( beplusAltText.i18n.generating ) );

			$.ajax( {
				url: beplusAltText.restUrl + 'batch/generate',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( {
					attachment_ids: ids,
					is_first_batch: true,
					all_target_ids: ids
				} ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( response && response.success ) {
						$status.html( '<span class="beplus-success-text">' + esc( beplusAltText.i18n.doneCount.replace( '%d', ids.length ) ) + '</span>' );
					} else {
						$status.html( '<span class="beplus-error-text">' + esc( beplusAltText.i18n.requestFailed ) + '</span>' );
					}
				} )
				.fail( function () {
					$status.html( '<span class="beplus-error-text">' + esc( beplusAltText.i18n.requestFailed ) + '</span>' );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
	}

} )( jQuery );
