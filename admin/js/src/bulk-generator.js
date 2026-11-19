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
		batchSize: 25,
		snapshotIds: [],
		singleRow: false,
		singleRowId: 0,
		scope: 'all_linked',
		missingOnly: true,
		postTypes: [],
		taxonomies: [],
		stats: { total_targeted: 0, missing_alt: 0, has_alt: 0 },
		statuses: {},
		allIds: [],
		idSet: {},
		crawledIds: [],
		restrictToRendered: false,
		unresolved: 0,
		discoveryStop: false,
		capped: 0,
		discovery: { active: false, phase: '', cursor: '', rendered: false, unresolved: 0, warning: '' }
	};

	var saveTimer = null;

	/**
	 * Sparkles markup shared by every generate button.
	 *
	 * @return {string} SVG markup, or an empty string.
	 */
	function rowIcon() {
		return ( beplusAltText.icons && beplusAltText.icons.sparkles ) ? beplusAltText.icons.sparkles : '';
	}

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
		initClearAlt();
		initMediaAltButtons();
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
			var frontend = 'frontend' === $scope.val();
			$panel.toggleClass( 'is-open', open );
			$( '#scan_rendered' ).prop( 'disabled', frontend );
			if ( frontend ) {
				$( '#scan_rendered' ).prop( 'checked', true );
			}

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
					rememberIds( state.allIds, true );
					state.stats = {
						total_targeted: parseInt( response.total_targeted, 10 ) || 0,
						missing_alt: parseInt( response.missing_alt, 10 ) || 0,
						has_alt: parseInt( response.has_alt, 10 ) || 0
					};
					state.statuses = {};
					state.unresolved = 0;
					state.crawledIds = [];
					state.discoveryStop = false;
					state.capped = response.truncated ? ( parseInt( response.max_scan_images, 10 ) || 0 ) : 0;
					state.restrictToRendered = 'all_media' === scope && $( '#scan_rendered' ).is( ':checked' );

					renderStats( state.stats );
					renderRows( response.items || [] );
					$( '#review-panel' ).slideDown();

					var phases = discoveryPhases();
					var shouldDiscover = ( phases.length && false !== response.discover ) || state.restrictToRendered;
					if ( shouldDiscover ) {
						runDiscovery( phases, 0, '' );
					} else {
						state.discovery = { active: false, phase: '', cursor: '', rendered: false, unresolved: 0, warning: '' };
						if ( state.capped ) {
							showDiscovery( beplusAltText.i18n.scanCapped.replace( '%d', state.capped.toLocaleString() ) );
						}
						persistState( true );
						$btn.prop( 'disabled', false ).removeClass( 'is-loading' );
					}
				} )
				.fail( function () {
					window.alert( beplusAltText.i18n.requestFailed );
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
				statuses: state.statuses,
				discovery: state.discovery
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

				var resume = saved && saved.discovery && saved.discovery.active;
				if ( ! saved || ! Array.isArray( saved.attachment_ids ) || ( saved.attachment_ids.length === 0 && ! resume ) ) {
					return;
				}

				applySavedScope( saved );

				state.scope = saved.scope || 'all_linked';
				state.missingOnly = !! saved.missing_only;
				state.postTypes = saved.post_types || [];
				state.taxonomies = saved.taxonomies || [];
				state.stats = saved.stats || { total_targeted: saved.attachment_ids.length, missing_alt: 0, has_alt: 0 };
				state.statuses = saved.statuses && typeof saved.statuses === 'object' ? saved.statuses : {};
				state.allIds = ( saved.attachment_ids || [] ).map( function ( id ) {
					return parseInt( id, 10 );
				} );
				rememberIds( state.allIds, true );
				state.discovery = saved.discovery || state.discovery;
				state.unresolved = state.discovery.unresolved || 0;
				if ( state.discovery.rendered ) {
					$( '#scan_rendered' ).prop( 'checked', true );
				}

				renderStats( state.stats );
				loadRestoredRows( function () {
					updateResumeButton();

					if ( state.discovery && state.discovery.active && state.discovery.phase ) {
						runDiscovery( [ state.discovery.phase ].concat( remainingPhases( state.discovery.phase ) ), 0, state.discovery.cursor || '' );
					}
				} );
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
	function loadRestoredRows( done ) {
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
				if ( done ) {
					done();
				}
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
					rowIcon() +
					'<span class="beplus-btn-label">' + esc( beplusAltText.i18n.generate ) + '</span>' +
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
				$row.find( '.beplus-row-gen-btn' ).removeClass( 'button-primary' ).find( '.beplus-btn-label' ).text( beplusAltText.i18n.regenerate );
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
	 * IDs in the current scan that were not saved yet.
	 *
	 * Only meaningful when a previous run left statuses behind; a fresh scan
	 * returns an empty list so the resume button stays hidden.
	 *
	 * @return {Array} Attachment IDs.
	 */
	function pendingIds() {
		if ( ! state.allIds.length || ! Object.keys( state.statuses ).length ) {
			return [];
		}

		return state.allIds.filter( function ( id ) {
			return 'saved' !== state.statuses[ id ];
		} );
	}

	/**
	 * Show "Continue generation" after an interrupted run.
	 */
	function updateResumeButton() {
		var $btn = $( '#btn-generate-resume' );
		var pending = state.running ? [] : pendingIds();

		if ( ! pending.length || state.singleRow ) {
			$btn.hide();
			return;
		}

		$( '#resume-label' ).text(
			beplusAltText.i18n.resumeGeneration + ' (' + pending.length.toLocaleString() + ')'
		);
		$btn.show();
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

		$( '#btn-generate-resume' ).on( 'click', function ( e ) {
			e.preventDefault();
			startGeneration( pendingIds(), false );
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

		updateResumeButton();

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
				all_target_ids: isFirst ? state.snapshotIds : [],
				time_budget: 15
			} ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				if ( ! response || ! response.success || ! Array.isArray( response.results ) ) {
					markRowsFailed( chunk, ( response && response.error ) || beplusAltText.i18n.requestFailed );
					state.done += chunk.length;
					updateProgress();
					return;
				}

				var results = response.results;
				var remaining = Array.isArray( response.remaining ) ? response.remaining : [];

				// The server time-boxes each request and hands back what it did
				// not reach; sending them again would loop forever.
				if ( ! results.length ) {
					markRowsFailed( chunk, beplusAltText.i18n.requestFailed );
					state.done += chunk.length;
					updateProgress();
					return;
				}

				markRows( results );
				state.done += results.length;

				if ( remaining.length ) {
					state.queue = remaining.concat( state.queue );
				}

				updateProgress();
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
					.find( '.beplus-btn-label' )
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

		updateResumeButton();
	}

	/**
	 * Quick generate button in the Media Library column.
	 */
	function initQuickButtons() {
		$( document ).on( 'click', '.beplus-quick-gen-btn', function ( e ) {
			e.preventDefault();

			var $btn = $( this );
			var attachId = parseInt( $btn.data( 'attachment-id' ), 10 );
			var $col = $( '#beplus-col-' + attachId );

			$btn.prop( 'disabled', true ).find( '.beplus-btn-label' ).text( beplusAltText.i18n.generating );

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
							$btn.prop( 'disabled', false ).find( '.beplus-btn-label' ).text( beplusAltText.i18n.generateAiAlt );
						}
					}
				} )
				.fail( function () {
					window.alert( beplusAltText.i18n.requestFailed );
					$btn.prop( 'disabled', false ).find( '.beplus-btn-label' ).text( beplusAltText.i18n.generateAiAlt );
				} );
		} );
	}

	/**
	 * Phases to run after the fast attachment scan.
	 *
	 * @return {Array} Phase names.
	 */
	function discoveryPhases() {
		var phases = [];
		if ( 'all_media' !== state.scope ) {
			phases.push( 'discover' );
		}
		if ( $( '#scan_rendered' ).is( ':checked' ) || 'frontend' === state.scope ) {
			phases.push( 'crawl' );
		}
		return phases;
	}

	/**
	 * Phases that still follow the one being resumed.
	 *
	 * @param {string} current Current phase.
	 * @return {Array} Later phases.
	 */
	function remainingPhases( current ) {
		var phases = discoveryPhases();
		var index = phases.indexOf( current );
		if ( index < 0 ) {
			return [];
		}
		return phases.slice( index + 1 );
	}

	/**
	 * Replace or extend the known-ID set.
	 *
	 * @param {Array}   ids   Attachment IDs.
	 * @param {boolean} reset Drop the previous set.
	 */
	function rememberIds( ids, reset ) {
		if ( reset ) {
			state.idSet = {};
		}
		ids.forEach( function ( id ) {
			state.idSet[ id ] = true;
		} );
	}

	/**
	 * Walk content, builder data and optional rendered HTML.
	 *
	 * @param {Array}  phases Phase list.
	 * @param {number} index  Current phase index.
	 * @param {string} cursor Opaque cursor.
	 */
	function runDiscovery( phases, index, cursor ) {
		if ( state.discoveryStop || index >= phases.length ) {
			finishDiscovery();
			return;
		}

		var phase = phases[ index ];
		state.discovery = {
			active: true,
			phase: phase,
			cursor: cursor || '',
			rendered: $( '#scan_rendered' ).is( ':checked' ) || 'frontend' === state.scope,
			unresolved: state.unresolved,
			warning: state.discovery && state.discovery.warning ? state.discovery.warning : ''
		};
		showDiscovery( beplusAltText.i18n.discovering );

		$.ajax( {
			url: beplusAltText.restUrl + 'scan/discover',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( {
				scope: state.scope,
				phase: phase,
				cursor: cursor || '',
				missing_only: state.missingOnly,
				post_types: state.postTypes,
				taxonomies: state.taxonomies
			} ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				if ( state.discoveryStop || ! response || ! response.success ) {
					finishDiscovery();
					return;
				}

				if ( response.warning ) {
					state.discovery.warning = response.warning;
				}
				state.unresolved += parseInt( response.unresolved, 10 ) || 0;

				var incoming = ( response.ids || [] ).map( function ( id ) {
					return parseInt( id, 10 );
				} ).filter( function ( id ) {
					return id > 0;
				} );

				if ( 'crawl' === phase ) {
					incoming.forEach( function ( id ) {
						if ( state.crawledIds.indexOf( id ) === -1 ) {
							state.crawledIds.push( id );
						}
					} );
				}

				var fresh = incoming.filter( function ( id ) {
					return ! state.idSet[ id ];
				} );

				appendDiscovered( fresh, function () {
					showDiscovery( response.label || beplusAltText.i18n.discovering );
					if ( response.done ) {
						runDiscovery( phases, index + 1, '' );
					} else {
						runDiscovery( phases, index, response.cursor || '' );
					}
				} );
			} )
			.fail( function () {
				finishDiscovery();
			} );
	}

	/**
	 * Fetch table rows for newly found IDs and append them.
	 *
	 * @param {Array}    ids Attachment IDs.
	 * @param {Function} done Callback.
	 */
	function appendDiscovered( ids, done ) {
		if ( ! ids.length ) {
			done();
			return;
		}

		rememberIds( ids, false );
		state.allIds = state.allIds.concat( ids );

		$.ajax( {
			url: beplusAltText.restUrl + 'scan/rows',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( { attachment_ids: ids.slice( 0, 200 ) } ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				var items = ( response && response.items ) ? response.items : [];
				appendRows( items );
				noteNewRows( items );
				if ( ids.length > 200 ) {
					appendDiscovered( ids.slice( 200 ), done );
					return;
				}
				done();
			} )
			.fail( function () {
				done();
			} );
	}

	/**
	 * Append rows without wiping the table.
	 *
	 * @param {Array} items Row payloads.
	 */
	function appendRows( items ) {
		if ( ! items.length ) {
			return;
		}

		var $tbody = $( '#review-table-body' );
		$tbody.find( '.beplus-empty-row' ).remove();
		var start = $tbody.find( 'tr' ).length;
		items.forEach( function ( item, i ) {
			renderRow( item, start + i );
		} );
		updateSelectionCount();
	}

	/**
	 * Adjust the stat cards for rows added after the fast scan.
	 *
	 * @param {Array} items New rows.
	 */
	function noteNewRows( items ) {
		if ( state.missingOnly ) {
			state.stats.total_targeted = state.allIds.length;
			state.stats.missing_alt = state.allIds.length;
		} else {
			items.forEach( function ( item ) {
				if ( item.old_alt ) {
					state.stats.has_alt += 1;
				} else {
					state.stats.missing_alt += 1;
				}
			} );
			state.stats.total_targeted = state.allIds.length;
		}
		renderStats( state.stats );
	}

	/**
	 * Stop the extra passes and persist what was found.
	 */
	function finishDiscovery() {
		var warning = state.discovery && state.discovery.warning ? state.discovery.warning : '';
		if ( state.restrictToRendered && state.crawledIds.length && ! warning ) {
			restrictToCrawled();
		}

		state.discovery.active = false;
		state.discovery.unresolved = state.unresolved;
		var message = warning || beplusAltText.i18n.discoveryDone;
		if ( state.unresolved ) {
			message += ' ' + state.unresolved + ' ' + beplusAltText.i18n.unresolvedUrls;
		}
		if ( state.capped ) {
			message += ' ' + beplusAltText.i18n.scanCapped.replace( '%d', state.capped.toLocaleString() );
		}
		showDiscovery( message );
		persistState( true );
		$( '#btn-scan-media' ).prop( 'disabled', false ).removeClass( 'is-loading' );
	}

	/**
	 * Keep only attachments that appeared in rendered HTML.
	 */
	function restrictToCrawled() {
		var keep = {};
		state.crawledIds.forEach( function ( id ) {
			keep[ id ] = true;
		} );
		state.allIds = state.allIds.filter( function ( id ) {
			return keep[ id ];
		} );
		rememberIds( state.allIds, true );
		$( '#review-table-body tr' ).each( function () {
			var id = parseInt( $( this ).data( 'attachment-id' ), 10 );
			if ( ! keep[ id ] ) {
				$( this ).remove();
			}
		} );
		state.stats.total_targeted = state.allIds.length;
		if ( state.missingOnly ) {
			state.stats.missing_alt = state.allIds.length;
		}
		renderStats( state.stats );
		updateSelectionCount();
	}

	/**
	 * Show the discovery / crawl status line.
	 *
	 * @param {string} text Status text.
	 */
	function showDiscovery( text ) {
		var stop = state.discovery && state.discovery.active
			? ' <button type="button" class="button-link" id="btn-stop-discovery">' + esc( beplusAltText.i18n.stopScan ) + '</button>'
			: '';
		$( '#scan-discovery-status' ).html( esc( text ) + stop ).show();
	}

	/**
	 * Clear attachment alt text. The button exists only off production.
	 */
	function initClearAlt() {
		$( document ).on( 'click', '#btn-stop-discovery', function ( e ) {
			e.preventDefault();
			state.discoveryStop = true;
		} );

		$( '#btn-clear-alt' ).on( 'click', function ( e ) {
			e.preventDefault();
			if ( state.discovery && state.discovery.active ) {
				window.alert( beplusAltText.i18n.waitForScan );
				return;
			}
			if ( ! window.confirm( beplusAltText.i18n.confirmClearAlt ) ) {
				return;
			}
			if ( ! window.confirm( beplusAltText.i18n.confirmClearAltAgain ) ) {
				return;
			}

			var $btn = $( this );
			$btn.prop( 'disabled', true );

			$.ajax( {
				url: beplusAltText.restUrl + 'scan/clear-alt',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( {
					scope: $( '#scan_scope' ).val(),
					post_types: getAdvancedSelection().post_types,
					taxonomies: getAdvancedSelection().taxonomies,
					attachment_ids: state.allIds
				} ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						window.alert( beplusAltText.i18n.requestFailed );
						return;
					}
					window.alert( beplusAltText.i18n.clearedAlt + ' (' + ( response.cleared || 0 ) + ')' );
					state.allIds = [];
					state.idSet = {};
					state.statuses = {};
					$( '#review-table-body' ).empty();
					$( '#review-panel' ).hide();
					$( '#scan-stats-grid' ).hide();
				} )
				.fail( function ( jqXHR ) {
					var err = ( jqXHR.responseJSON && jqXHR.responseJSON.message ) ? jqXHR.responseJSON.message : beplusAltText.i18n.requestFailed;
					window.alert( err );
				} )
				.always( function () {
					$btn.prop( 'disabled', false );
				} );
		} );
	}

	/**
	 * Add a "Generate alt text" button under the Alternative Text field.
	 *
	 * Covers the Media Library grid modal (`.setting.alt-text` inside the
	 * details sidebar) and the single attachment edit screen (`#attachment_alt`).
	 */
	function initMediaAltButtons() {
		injectEditPageButton();
		observeMediaModal();

		$( document ).on( 'click', '.beplus-media-gen-btn', function ( e ) {
			e.preventDefault();
			generateForMediaField( $( this ) );
		} );
	}

	/**
	 * Markup for the injected button + status line.
	 *
	 * @return {string} HTML.
	 */
	function mediaGenButton() {
		return '<div class="beplus-media-gen">' +
			'<button type="button" class="button beplus-media-gen-btn">' +
				rowIcon() +
				'<span class="beplus-btn-label">' + esc( beplusAltText.i18n.generateAlt ) + '</span>' +
			'</button>' +
			'<span class="beplus-media-gen__status" aria-live="polite"></span>' +
			'</div>';
	}

	/**
	 * Attachment edit screen: append the button right under the alt textarea.
	 */
	function injectEditPageButton() {
		var $alt = $( '#attachment_alt' );

		if ( ! $alt.length ) {
			return;
		}

		var $field = $alt.closest( '.attachment-alt-text' );
		var $target = $field.length ? $field : $alt;

		if ( $target.next( '.beplus-media-gen' ).length ) {
			return;
		}

		$target.after( mediaGenButton() );
	}

	/**
	 * Media modal: the details sidebar is re-rendered on every selection, so
	 * watch the DOM and re-inject when needed. No-op when no modal is open.
	 */
	function observeMediaModal() {
		if ( typeof window.MutationObserver !== 'function' ) {
			return;
		}

		var scheduled = false;

		function schedule() {
			if ( scheduled ) {
				return;
			}

			scheduled = true;
			window.setTimeout( function () {
				scheduled = false;
				injectModalButton();
			}, 30 );
		}

		var observer = new window.MutationObserver( schedule );
		observer.observe( document.body, { childList: true, subtree: true } );

		// Fallback for frames that render without a body mutation we can see.
		$( document ).on( 'click', '.media-modal', schedule );

		// Cover a modal that is already in the DOM when the page finishes loading.
		injectModalButton();
	}

	/**
	 * Insert the button under the modal's alt textarea, one per details view.
	 */
	function injectModalButton() {
		if ( ! document.querySelector( '.media-modal' ) ) {
			return;
		}

		// The two-column details view is rooted at `.attachment-media-view` and the
		// older one at `.attachment-details`, so match the field itself instead of
		// an ancestor.
		$( '.media-modal .setting.alt-text' ).each( function () {
			var $setting = $( this );

			if ( $setting.next( '.beplus-media-gen' ).length ) {
				return;
			}

			$setting.after( mediaGenButton() );
		} );
	}

	/**
	 * Resolve the attachment ID for an injected button.
	 *
	 * @param {jQuery} $wrap Button wrapper.
	 * @return {number} Attachment ID, or 0.
	 */
	function mediaAttachmentId( $wrap ) {
		var $holder = $wrap.closest( '[data-id]' );
		var id = $holder.length ? parseInt( $holder.attr( 'data-id' ), 10 ) : 0;

		if ( id > 0 ) {
			return id;
		}

		if ( $wrap.closest( '.media-modal' ).length ) {
			// The details sidebar has no data-id of its own: ask the media frame,
			// then the selected grid item. Never fall back to #post_ID here — that
			// is the post being edited, not the attachment in the modal.
			if ( window.wp && wp.media && wp.media.frame ) {
				var state = wp.media.frame.state && wp.media.frame.state();
				var selection = state && state.get ? state.get( 'selection' ) : null;
				var model = selection && selection.first ? selection.first() : null;

				if ( model && model.id ) {
					return parseInt( model.id, 10 );
				}
			}

			var $selected = $( '.media-modal li.attachment.selected' ).first();
			id = parseInt( $selected.attr( 'data-id' ), 10 );

			return id > 0 ? id : 0;
		}

		var postId = parseInt( $( '#post_ID' ).val(), 10 );

		if ( postId > 0 ) {
			return postId;
		}

		var match = /postid-(\d+)/.exec( document.body.className );

		return match ? parseInt( match[ 1 ], 10 ) : 0;
	}

	/**
	 * Generate alt text for one attachment and write it into the field.
	 *
	 * @param {jQuery} $btn Clicked button.
	 */
	function generateForMediaField( $btn ) {
		if ( $btn.prop( 'disabled' ) ) {
			return;
		}

		var $wrap = $btn.closest( '.beplus-media-gen' );
		var $status = $wrap.find( '.beplus-media-gen__status' );
		var id = mediaAttachmentId( $wrap );

		if ( ! id ) {
			$status.addClass( 'is-error' ).text( beplusAltText.i18n.altFailed );
			return;
		}

		$btn.prop( 'disabled', true );
		$status.removeClass( 'is-error' ).text( beplusAltText.i18n.generatingAlt );

		$.ajax( {
			url: beplusAltText.restUrl + 'batch/generate',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( {
				attachment_ids: [ id ],
				is_first_batch: true,
				all_target_ids: [ id ],
				time_budget: 15
			} ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				var item = response && response.results ? response.results[ 0 ] : null;

				if ( item && 'success' === item.status && item.new_alt ) {
					applyMediaAlt( $wrap, item.new_alt );
					$status.removeClass( 'is-error' ).text( beplusAltText.i18n.altGenerated );
				} else {
					$status
						.addClass( 'is-error' )
						.text( ( item && item.error ) ? String( item.error ).slice( 0, 160 ) : beplusAltText.i18n.altFailed );
				}
			} )
			.fail( function () {
				$status.addClass( 'is-error' ).text( beplusAltText.i18n.altFailed );
			} )
			.always( function () {
				$btn.prop( 'disabled', false );
			} );
	}

	/**
	 * Write the generated text into the alt field.
	 *
	 * The modal field is bound to the media model through `data-setting`, so
	 * `change` keeps "Save" from writing the old value back.
	 *
	 * @param {jQuery} $wrap Button wrapper.
	 * @param {string} alt   Generated alt text.
	 */
	function applyMediaAlt( $wrap, alt ) {
		var inModal = $wrap.closest( '.media-modal' ).length > 0;
		var $alt = inModal
			? $( '.media-modal .setting.alt-text textarea' ).first()
			: $( '#attachment_alt' );

		if ( ! $alt.length ) {
			return;
		}

		$alt.val( alt ).trigger( 'input' );

		if ( inModal ) {
			$alt.trigger( 'change' );
		}
	}

} )( jQuery );
