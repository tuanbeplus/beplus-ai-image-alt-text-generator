/**
 * Beplus AI Image Alt Text Generator — Bulk Generator orchestrator.
 *
 * The table is a paginated media browser: every page comes from
 * `POST /media/query` and nothing about the library is cached in the browser or
 * in user meta. Generation streams through `POST /media/ids` (ID cursor) so the
 * window stays stable while alt text is written.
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
			timeBudget: 15,
			snapshotDone: false,
			singleRow: false,
			singleRowId: 0,
			snapshotClaimed: false,
			snapshotIds: [],
			page: 1,
			perPage: 50,
			search: '',
			missingOnly: true,
			orderby: 'date',
			order: 'desc',
			totalPages: 0,
			libraryTotal: 0,
			statuses: {},
			successCount: 0,
			errorCount: 0,
			consecutiveErrors: 0,
			stopReason: '',
			allOut: false,
			cursor: null,
			cursorDone: false,
			loading: false,
			lastRowCount: 0,
			lastBodyHeight: 0,
			// Parallel requests. Each one is an independent, time-boxed
			// `batch/generate` call, so the pool raises throughput without
			// making any single request longer.
			concurrency: 5,
			inFlight: 0,
			cooldownUntil: 0,
			cooldownTimer: null
		};

	/**
	 * Stop a run after this many failures in a row.
	 *
	 * Repeated identical failures mean a broken configuration or an unusable
	 * provider, not bad luck on a few images.
	 */
	var MAX_CONSECUTIVE_ERRORS = 5;

	/**
	 * Hard cap on parallel requests.
	 *
	 * Browsers open ~6 connections per host on HTTP/1.1, and a vision API call
	 * costs several seconds, so more than 6 in flight only queues in the browser
	 * while multiplying the chance of a provider rate limit.
	 */
	var MAX_CONCURRENCY = 6;

	/**
	 * Concurrency from the settings, restored at the start of every run.
	 *
	 * A single-row run temporarily forces 1; without this copy the next bulk run
	 * would inherit that and silently stay sequential.
	 */
	var configuredConcurrency = 5;

	var searchTimer = null;

	/**
	 * URL parameter names for the table state.
	 *
	 * Everything is prefixed because `page` is WordPress' own admin screen slug
	 * on this URL; overwriting it replaced the plugin page and broke the screen.
	 */
	var URL_PARAM = {
		page: 'beplus_page',
		perPage: 'beplus_per_page',
		search: 'beplus_search',
		missing: 'beplus_missing_only',
		orderby: 'beplus_orderby',
		order: 'beplus_order'
	};

	/**
	 * Sparkles dashicon shared by every generate button.
	 *
	 * @return {string} Icon markup, or an empty string.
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
	 * Escape a value for an HTML attribute.
	 *
	 * @param {*} value Raw value.
	 * @return {string} Escaped string.
	 */
	function escAttr( value ) {
		return esc( value ).replace( /`/g, '&#096;' );
	}

	$( document ).ready( function () {
		readUrlState();

		// The server sends the saved chunk size; without this the queue always
		// used the hard-coded default and ignored the setting.
		state.batchSize = parseInt( beplusAltText.settings.batch_size, 10 ) || 10;

		// Server-side time budget per request. Bounded again on the server (5–45 s);
		// the browser value only decides how much work to ask for in one call.
		state.timeBudget = parseInt( beplusAltText.settings.time_budget, 10 ) || 15;

		// One row is pointless to parallelise, and the localized value lets the
		// setting be lowered without a rebuild.
		var requested = parseInt( beplusAltText.settings.concurrency, 10 );
		configuredConcurrency = requested > 0 ? Math.min( MAX_CONCURRENCY, requested ) : 5;
		state.concurrency = configuredConcurrency;
		initToolbar();
		initTableSelection();
		initGeneration();
		initQuickButtons();
		initClearAlt();
		initMediaAltButtons();
		initScrollTop();
		initSetupCard();

		loadPage( state.page, { pushUrl: false } );
	} );

	/**
	 * Read the filter set from the URL so a reload keeps the view.
	 */
	function readUrlState() {
		var params = new URLSearchParams( window.location.search );

		// `page` is WordPress' own admin page slug on this screen, so every
		// filter parameter carries a `beplus_` prefix to stay clear of core.
		var urlPage = parseInt( params.get( URL_PARAM.page ), 10 );
		state.page = urlPage > 0 ? urlPage : 1;

		// Page size and sort default to whatever the server rendered from the
		// saved settings; the URL only overrides them.
		state.perPage = parseInt( $( '#media_per_page' ).val(), 10 ) || 50;
		state.search = params.get( URL_PARAM.search ) || '';
		state.missingOnly = params.get( URL_PARAM.missing ) === null
			? 'missing' === $( '#media_missing_only' ).val()
			: params.get( URL_PARAM.missing ) === '1';

		var orderParts = String( $( '#media_orderby' ).val() || 'date|desc' ).split( '|' );
		state.orderby = orderParts[ 0 ] || 'date';
		state.order = orderParts[ 1 ] || 'desc';

		if ( params.get( URL_PARAM.perPage ) ) {
			var requested = parseInt( params.get( URL_PARAM.perPage ), 10 );
			if ( requested > 0 && $( '#media_per_page option[value="' + requested + '"]' ).length ) {
				state.perPage = requested;
			}
		}

		if ( params.get( URL_PARAM.orderby ) ) {
			var combo = params.get( URL_PARAM.orderby ) + '|' + ( params.get( URL_PARAM.order ) || 'desc' );
			if ( $( '#media_orderby option[value="' + combo + '"]' ).length ) {
				state.orderby = params.get( URL_PARAM.orderby );
				state.order = params.get( URL_PARAM.order ) || 'desc';
			}
		}

		$( '#media_search' ).val( state.search );
		$( '#media_missing_only' ).val( state.missingOnly ? 'missing' : 'all' );
		$( '#media_orderby' ).val( state.orderby + '|' + state.order );
		$( '#media_per_page' ).val( String( state.perPage ) );
	}

	/**
	 * Mirror the current filter set into the URL.
	 */
	function pushUrl() {
		if ( ! window.history || ! window.history.replaceState ) {
			return;
		}

		var params = new URLSearchParams( window.location.search );

		// Never touch WordPress' own `page`/`paged` parameters: overwriting
		// `page` replaced the admin screen slug and broke the page.
		params.set( URL_PARAM.page, String( state.page ) );
		params.set( URL_PARAM.perPage, String( state.perPage ) );
		params.set( URL_PARAM.orderby, state.orderby );
		params.set( URL_PARAM.order, state.order );
		params.set( URL_PARAM.missing, state.missingOnly ? '1' : '0' );

		if ( state.search ) {
			params.set( URL_PARAM.search, state.search );
		} else {
			params.delete( URL_PARAM.search );
		}

		window.history.replaceState( null, '', window.location.pathname + '?' + params.toString() );
	}

	/**
	 * Wire the toolbar controls.
	 */
	function initToolbar() {
		$( '#media_search' ).on( 'input', function () {
			var value = $( this ).val();

			if ( searchTimer ) {
				window.clearTimeout( searchTimer );
			}

			searchTimer = window.setTimeout( function () {
				state.search = $.trim( value );
				loadPage( 1 );
			}, 400 );
		} );

		$( '#media_search' ).on( 'keydown', function ( e ) {
			if ( 'Enter' !== e.key ) {
				return;
			}

			e.preventDefault();
			if ( searchTimer ) {
				window.clearTimeout( searchTimer );
			}
			state.search = $.trim( $( this ).val() );
			loadPage( 1 );
		} );

		$( '#media_missing_only' ).on( 'change', function () {
			state.missingOnly = 'missing' === $( this ).val();
			loadPage( 1 );
		} );

		$( '#media_orderby' ).on( 'change', function () {
			var parts = String( $( this ).val() ).split( '|' );
			state.orderby = parts[ 0 ] || 'date';
			state.order = parts[ 1 ] || 'desc';
			loadPage( 1 );
		} );

		$( '#media_per_page' ).on( 'change', function () {
			state.perPage = parseInt( $( this ).val(), 10 ) || 50;
			loadPage( 1 );
		} );

		$( '#btn-reload-media' ).on( 'click', function ( e ) {
			e.preventDefault();

			// Refuse while a run is writing: resetting the monitor would desync it.
			if ( ! resetRunMonitor() ) {
				return;
			}

			loadPage( state.page );
		} );

		$( document ).on( 'click', '.beplus-page-btn', function ( e ) {
			e.preventDefault();

			var target = parseInt( $( this ).data( 'page' ), 10 );
			if ( target > 0 ) {
				loadPage( target );
			}
		} );

		$( document ).on( 'keydown', '#pagination-jump', function ( e ) {
			if ( 'Enter' !== e.key ) {
				return;
			}

			e.preventDefault();
			var target = parseInt( $( this ).val(), 10 );
			if ( target > 0 ) {
				loadPage( target );
			}
		} );
	}

	/**
	 * Build the filter payload sent to the REST endpoints.
	 *
	 * @return {Object} Filter payload.
	 */
	function filterPayload() {
		return {
			search: state.search,
			missing_only: state.missingOnly,
			orderby: state.orderby,
			order: state.order
		};
	}

	/**
	 * Fetch and render one page of the media browser.
	 *
	 * @param {number} page      1-based page.
	 * @param {Object} options   `pushUrl` decides whether the URL is rewritten.
	 */
	function loadPage( page, options ) {
		options = options || {};
		state.page = Math.max( 1, page || 1 );

		if ( state.loading ) {
			return;
		}

		state.loading = true;
		renderSkeleton();

		$.ajax( {
			url: beplusAltText.restUrl + 'media/query',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( $.extend( filterPayload(), {
				page: state.page,
				per_page: state.perPage,
				with_stats: true
			} ) ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				state.loading = false;

				if ( ! response || ! response.success ) {
					renderEmpty( beplusAltText.i18n.requestFailed );
					return;
				}

				state.page = parseInt( response.page, 10 ) || 1;
				state.perPage = parseInt( response.per_page, 10 ) || state.perPage;
				state.totalPages = parseInt( response.total_pages, 10 ) || 0;
				state.libraryTotal = parseInt( response.total, 10 ) || 0;

				if ( response.stats ) {
					state.totals = response.stats;
				}

				$( '#total-count' ).text( state.libraryTotal.toLocaleString() );

				renderRows( response.items || [] );
				renderPagination( response );

				if ( options.pushUrl !== false ) {
					pushUrl();
				}

				updateSelectionCount();
				updateMissingOnlyHint();
			} )
			.fail( function ( jqXHR ) {
				state.loading = false;

				var message = ( jqXHR.responseJSON && jqXHR.responseJSON.message )
					? jqXHR.responseJSON.message
					: beplusAltText.i18n.requestFailed;

				renderEmpty( message );
			} );
	}

	/**
	 * Placeholder rows while the page loads.
	 */
	function renderSkeleton() {
		var rows = '';
		var $wrap = $( '.beplus-table-responsive' );
		var $body = $( '#review-table-body' );

		// Remember the exact height of what is on screen and reserve it while
		// loading. Measuring beats guessing: row height depends on the title,
		// the textarea and the thumbnail, so a computed estimate always drifts.
		var current = Math.round( $body[ 0 ] ? $body[ 0 ].getBoundingClientRect().height : 0 );
		if ( current > 0 ) {
			state.lastBodyHeight = current;
		}

		// +the header row, no extra slack: the wrapper must match exactly.
		if ( state.lastBodyHeight > 0 ) {
			$wrap.css( 'min-height', ( state.lastBodyHeight + 43 ) + 'px' );
		}

		var count = state.lastRowCount || state.perPage;
		count = Math.max( 1, Math.min( count, 500 ) );

		for ( var i = 0; i < count; i++ ) {
			rows += '<tr class="beplus-skeleton-row">' +
				'<th class="check-column"></th>' +
				'<td class="beplus-col-no"><span class="beplus-skeleton"></span></td>' +
				'<td class="beplus-col-thumb"><span class="beplus-skeleton beplus-skeleton--thumb"></span></td>' +
				'<td><span class="beplus-skeleton"></span></td>' +
				'<td><span class="beplus-skeleton"></span></td>' +
				'<td><span class="beplus-skeleton"></span></td>' +
				'<td><span class="beplus-skeleton"></span></td>' +
				'<td><span class="beplus-skeleton"></span></td>' +
				'</tr>';
		}

		$( '#review-table-body' ).html( rows );
		$( '#pagination-summary' ).text( beplusAltText.i18n.loading );
	}

	/**
	 * Render an empty / error state.
	 *
	 * @param {string} message Text.
	 */
	function renderEmpty( message ) {
		$( '#review-table-body' ).html(
			'<tr><td colspan="8" class="beplus-empty-row">' + esc( message ) + '</td></tr>'
		);
		$( '.beplus-table-responsive' ).css( 'min-height', '' );
		$( '#pagination-summary' ).text( '' );
		$( '#pagination-nav' ).empty();
	}

	/**
	 * Render the table rows.
	 *
	 * @param {Array} items Row payloads.
	 */
	function renderRows( items ) {
		$( '#review-table-body' ).empty();

		if ( ! items.length ) {
			renderEmpty( beplusAltText.i18n.noImages );
			return;
		}

		var offset = ( state.page - 1 ) * state.perPage;

		items.forEach( function ( item, index ) {
			renderRow( item, offset + index );
		} );

		state.lastRowCount = items.length;

		$( '#check-all-images' ).prop( 'checked', false );
		applySavedStatuses();

		// Real rows are in place: let the wrapper size itself again.
		$( '.beplus-table-responsive' ).css( 'min-height', '' );
	}

	/**
	 * Build and append one row.
	 *
	 * @param {Object} item  Row payload.
	 * @param {number} index Zero-based position in the whole result set.
	 */
	function renderRow( item, index ) {
		var id = parseInt( item.attachment_id, 10 );
		var thumb = item.thumb_url
			? '<img src="' + escAttr( item.thumb_url ) + '" class="beplus-table-thumb" alt="">'
			: '<span class="beplus-table-thumb beplus-table-thumb--empty"></span>';
		var meta = [];

		if ( item.role ) {
			meta.push( esc( item.role ) );
		}
		if ( item.filename ) {
			meta.push( esc( item.filename ) );
		}
		if ( item.date ) {
			meta.push( esc( item.date ) );
		}

		var row = '<tr id="item-row-' + id + '" data-attachment-id="' + id + '">' +
			'<th scope="row" class="check-column"><input type="checkbox" class="beplus-row-check" value="' + id + '"></th>' +
			'<td class="beplus-col-no">' + ( index + 1 ) + '</td>' +
			'<td class="beplus-col-thumb">' + thumb + '</td>' +
			'<td><strong class="beplus-row-title">' + esc( item.title || '—' ) + '</strong>' +
				'<div class="beplus-row-meta">' + meta.join( ' · ' ) + '</div></td>' +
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
	 * Render the pagination footer.
	 *
	 * @param {Object} response Page payload.
	 */
	function renderPagination( response ) {
		var total = parseInt( response.total, 10 ) || 0;
		var pages = parseInt( response.total_pages, 10 ) || 0;

		if ( ! total ) {
			$( '#pagination-summary' ).text( beplusAltText.i18n.noImages );
			$( '#pagination-nav' ).empty();
			return;
		}

		$( '#pagination-summary' ).text(
			beplusAltText.i18n.showing
				.replace( '%1$s', Number( response.from ).toLocaleString() )
				.replace( '%2$s', Number( response.to ).toLocaleString() )
				.replace( '%3$s', Number( total ).toLocaleString() )
		);

		var page = parseInt( response.page, 10 ) || 1;
		var buttons = [];

		function addButton( label, target, extraClass, disabled ) {
			buttons.push(
				'<button type="button" class="button beplus-page-btn ' + ( extraClass || '' ) + '" ' +
				'data-page="' + target + '"' + ( disabled ? ' disabled' : '' ) + '>' + label + '</button>'
			);
		}

		addButton( '&laquo;', 1, 'beplus-page-first', page <= 1 );
		addButton( '&lsaquo;', page - 1, 'beplus-page-prev', page <= 1 );

		pageWindow( page, pages ).forEach( function ( item ) {
			if ( '…' === item ) {
				buttons.push( '<span class="beplus-page-gap">…</span>' );
				return;
			}

			buttons.push(
				'<button type="button" class="button beplus-page-btn' + ( item === page ? ' is-current' : '' ) + '" ' +
				'data-page="' + item + '"' + ( item === page ? ' aria-current="page"' : '' ) + '>' + item + '</button>'
			);
		} );

		addButton( '&rsaquo;', page + 1, 'beplus-page-next', page >= pages );
		addButton( '&raquo;', pages, 'beplus-page-last', page >= pages );

		buttons.push(
			'<label class="beplus-page-jump">' + esc( beplusAltText.i18n.goToPage ) +
			' <input type="number" id="pagination-jump" min="1" max="' + pages + '" value="' + page + '"></label>'
		);

		$( '#pagination-nav' ).html( buttons.join( '' ) );
	}

	/**
	 * Compact page list: first, last, and a window around the current page.
	 *
	 * @param {number} page  Current page.
	 * @param {number} pages Total pages.
	 * @return {Array} Page numbers and gaps.
	 */
	function pageWindow( page, pages ) {
		var out = [];
		var start = Math.max( 1, page - 2 );
		var end = Math.min( pages, page + 2 );

		if ( start > 1 ) {
			out.push( 1 );
			if ( start > 2 ) {
				out.push( '…' );
			}
		}

		for ( var i = start; i <= end; i++ ) {
			out.push( i );
		}

		if ( end < pages ) {
			if ( end < pages - 1 ) {
				out.push( '…' );
			}
			out.push( pages );
		}

		return out;
	}

	/**
	 * Explain how a reload resumes a run.
	 */
	function updateMissingOnlyHint() {
		var $hint = $( '#pagination-summary' );

		if ( state.missingOnly ) {
			$hint.removeClass( 'is-warning' ).removeAttr( 'title' );
			return;
		}

		$hint.addClass( 'is-warning' ).attr(
			'title',
			beplusAltText.i18n.resumeHint
		);
	}

	/**
	 * Re-apply persisted statuses after a render.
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

				if ( alt && alt.trim() && alt.trim() !== beplusAltText.i18n.empty ) {
					$ta.val( alt ).prop( 'disabled', false ).data( 'saved', alt );
				}

				$row.find( '.beplus-col-status' ).html( '<span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.saved ) + '</span>' );
				$row.find( '.beplus-row-gen-btn' ).removeClass( 'button-primary' ).addClass( 'is-regenerate' ).find( '.beplus-btn-label' ).text( beplusAltText.i18n.regenerate );
			} else if ( 'error' === status ) {
				$row.find( '.beplus-col-status' ).html( '<span class="beplus-badge beplus-badge-danger">' + esc( beplusAltText.i18n.error ) + '</span>' );
			}
		} );
	}

	/**
	 * Row checkbox + select-all handling (current page only).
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
	 * Get attachment IDs for checked rows.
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
	 * Wire the generation entry points.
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
			startGenerationAll();
		} );

		$( '#btn-cancel-generating' ).on( 'click', function ( e ) {
			e.preventDefault();
			state.cancelled = true;
			$( this ).prop( 'disabled', true );

			// Nothing may be in flight (between chunks, or during a cooldown), so
			// the pool has to be poked or the run would never report.
			pump();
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
						$( '#item-row-' + id ).find( '.beplus-col-status' ).html( '<span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.saved ) + '</span>' );
						$btn.hide();
					} else {
						showError( beplusAltText.i18n.saveFailed || beplusAltText.i18n.requestFailed );
					}
				} )
				.fail( function () {
					showError( beplusAltText.i18n.saveFailed || beplusAltText.i18n.requestFailed );
				} )
				.always( function () {
					$btn.prop( 'disabled', false ).text( beplusAltText.i18n.save );
				} );
		} );
	}

	/**
	 * Refuse to start a run when the provider has no API key.
	 *
	 * The server also refuses, but stopping here means the user gets one clear
	 * message with a settings link instead of a page full of failed rows.
	 *
	 * @return {boolean} True when generation can proceed.
	 */
	function providerReady() {
		var info = beplusAltText.provider || {};

		if ( false !== info.configured ) {
			return true;
		}

		var message = ( beplusAltText.i18n.providerNotConfigured || 'The selected AI provider is not configured.' )
			.replace( '%s', info.name || info.id || '' );

		showError( message, beplusAltText.i18n.addApiKey || 'Add its API key in Settings → API Providers.' );

		return false;
	}

	/**
	 * Prepare the shared run state and the UI chrome.
	 *
	 * @param {number} total Number of images in this run.
	 * @param {boolean} singleRow Whether this run was started from a row button.
	 */
	function beginRun( total, singleRow ) {
		state.running = true;
		state.cancelled = false;
		state.queue = [];
		state.total = total;
		state.done = 0;
		state.startTime = Date.now();
		state.snapshotDone = false;
		state.singleRow = !! singleRow;
		state.singleRowId = 0;
		state.allOut = false;
		state.cursor = null;
		state.cursorDone = false;
		state.inFlight = 0;
		state.cooldownUntil = 0;
		state.snapshotClaimed = false;
		state.snapshotIds = [];
		state.successCount = 0;
		state.errorCount = 0;
		state.consecutiveErrors = 0;
		state.stopReason = '';

		// Restore the setting: a previous single-row run forces 1 and must not
		// leave the next bulk run sequential.
		state.concurrency = configuredConcurrency;

		if ( state.cooldownTimer ) {
			window.clearTimeout( state.cooldownTimer );
			state.cooldownTimer = null;
		}

		if ( ! state.singleRow ) {
			$( '#progress-container' ).slideDown();
			$( '#btn-cancel-generating' ).show().prop( 'disabled', false );
			$( '#btn-generate-all, #btn-generate-selected' ).prop( 'disabled', true );
			updateProgress();
		}
	}

	/**
	 * Run generation for an explicit list of attachments.
	 *
	 * @param {Array}   ids       Attachment IDs.
	 * @param {boolean} singleRow Whether this run was started from a row button.
	 */
	function startGeneration( ids, singleRow ) {
		if ( state.running ) {
			return;
		}

		if ( ! providerReady() ) {
			return;
		}

		if ( ! ids || ids.length === 0 ) {
			showError( beplusAltText.i18n.pickImages );
			return;
		}

		beginRun( ids.length, singleRow && ids.length === 1 );
		state.singleRowId = state.singleRow ? ids[ 0 ] : 0;
		state.queue = ids.slice();

		// The snapshot must cover the whole selection, not just the first chunk
		// that happens to send it.
		state.snapshotIds = ids.slice();

		// A single row never needs a pool; keep it to one request so the row
		// does not race itself into two writes.
		if ( state.singleRow ) {
			state.concurrency = 1;
			$( '#item-row-' + state.singleRowId ).find( '.beplus-col-gen' ).addClass( 'is-loading' );
			$( '#item-row-' + state.singleRowId ).find( '.beplus-row-gen-btn, .beplus-row-save-btn' ).prop( 'disabled', true );
		}

		pump();
	}

	/**
	 * Run the whole current filter through the ID cursor.
	 */
	function startGenerationAll() {
		if ( state.running ) {
			return;
		}

		if ( ! providerReady() ) {
			return;
		}

		if ( ! state.libraryTotal ) {
			showError( beplusAltText.i18n.noImages );
			return;
		}

		beginRun( state.libraryTotal, false );
		state.allOut = true;

		$( '#progress-current-info' ).html(
			'<span class="spinner is-active" style="float:none;margin:0 4px;"></span> ' +
			esc( beplusAltText.i18n.preparingSnapshot )
		);

		// One snapshot for the whole filtered set; the browser never has to hold
		// every ID, so a 10 000-image library still costs one request.
		$.ajax( {
			url: beplusAltText.restUrl + 'media/snapshot',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( filterPayload() ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				if ( ! response || ! response.success ) {
					finishGeneration( ( response && response.error ) || beplusAltText.i18n.requestFailed );
					return;
				}

				state.snapshotDone = true;
				state.cursor = null;
				state.cursorDone = false;
				loadCursorChunk();
			} )
			.fail( function () {
				finishGeneration( beplusAltText.i18n.requestFailed );
			} );
	}

	/**
	 * Fetch the next ID window for "Generate All" and queue it.
	 */
	function loadCursorChunk() {
		if ( state.cancelled || state.cursorDone ) {
			if ( state.cancelled ) {
				drainAndFinish( beplusAltText.i18n.cancelled );
			} else {
				maybeFinish();
			}
			return;
		}

		$( '#progress-current-info' ).html(
			'<span class="spinner is-active" style="float:none;margin:0 4px;"></span> ' +
			esc( beplusAltText.i18n.generating )
		);

		$.ajax( {
			url: beplusAltText.restUrl + 'media/ids',
			method: 'POST',
			beforeSend: function ( xhr ) {
				xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
			},
			data: JSON.stringify( $.extend( filterPayload(), {
				cursor: state.cursor || {},
				limit: 100
			} ) ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				if ( ! response || ! response.success ) {
					finishGeneration( beplusAltText.i18n.requestFailed );
					return;
				}

				if ( response.cursor && response.cursor.id ) {
					state.cursor = response.cursor;
				}

				state.cursorDone = !! response.done;

				var ids = ( response.ids || [] ).map( function ( id ) {
					return parseInt( id, 10 );
				} ).filter( function ( id ) {
					return id > 0;
				} );

				if ( ! ids.length ) {
					if ( state.cursorDone ) {
						maybeFinish();
					} else {
						loadCursorChunk();
					}
					return;
				}

				state.queue = ids;
				pump();
			} )
			.fail( function () {
				finishGeneration( beplusAltText.i18n.requestFailed );
			} );
	}

	/**
	 * Fill the request pool.
	 *
	 * Every worker is one independent `batch/generate` call. A worker is only
	 * started while a slot is free, so the run keeps `concurrency` requests in
	 * flight without ever making a single request longer than its time budget.
	 * No worker starts before the snapshot exists, because the server does not
	 * write alt text until it has one.
	 */
	function pump() {
		if ( state.cancelled ) {
			drainAndFinish( beplusAltText.i18n.cancelled );
			return;
		}

		if ( state.stopReason ) {
			state.unprocessed = state.queue.length;
			state.queue = [];
			drainAndFinish( state.stopReason, 'error' );
			return;
		}

		// The API asked us to slow down: hold every slot until the cooldown
		// expires instead of hammering it with the rest of the pool. When there
		// is nothing left to send, the wait would only delay the final report.
		if ( state.cooldownUntil > Date.now() && ( state.queue.length > 0 || state.inFlight > 0 ) ) {
			schedulePump();
			return;
		}

		while ( state.inFlight < state.concurrency ) {
			if ( state.queue.length === 0 ) {
				break;
			}

			// A snapshot request is already in flight: wait for it to confirm,
			// then this loop re-runs from that worker's callback.
			if ( ! state.snapshotDone && state.snapshotClaimed ) {
				break;
			}

			if ( ! launchChunk() ) {
				break;
			}
		}

		maybeFinish();
	}

	/**
	 * Re-enter the pool after a cooldown, unless the run ended meanwhile.
	 */
	function schedulePump() {
		if ( state.cooldownTimer ) {
			return;
		}

		var wait = Math.max( 0, state.cooldownUntil - Date.now() );

		$( '#progress-current-info' ).html(
			'<span class="spinner is-active" style="float:none;margin:0 4px;"></span> ' +
			esc( beplusAltText.i18n.rateLimited || beplusAltText.i18n.generating ) +
			' (' + Math.ceil( wait / 1000 ) + 's)'
		);

		state.cooldownTimer = window.setTimeout( function () {
			state.cooldownTimer = null;
			pump();
		}, wait + 50 );
	}

	/**
	 * Decide whether the run is over.
	 */
	function maybeFinish() {
		if ( state.cancelled ) {
			drainAndFinish( beplusAltText.i18n.cancelled );
			return;
		}

		if ( state.stopReason ) {
			state.unprocessed = state.queue.length;
			state.queue = [];
			drainAndFinish( state.stopReason, 'error' );
			return;
		}

		// Requests still running: they will call back into `pump()`.
		if ( state.inFlight > 0 ) {
			return;
		}

		if ( state.queue.length > 0 ) {
			pump();
			return;
		}

		// "Generate All" streams IDs: fetch the next window.
		if ( state.allOut && ! state.cursorDone ) {
			loadCursorChunk();
			return;
		}

		finishGeneration( beplusAltText.i18n.completed );
	}

	/**
	 * Stop launching and wait for the in-flight requests before reporting.
	 *
	 * @param {string} message Final message.
	 * @param {string} kind    Optional tone.
	 */
	function drainAndFinish( message, kind ) {
		if ( state.cooldownTimer ) {
			window.clearTimeout( state.cooldownTimer );
			state.cooldownTimer = null;
		}

		if ( state.inFlight > 0 ) {
			// A worker's `always` handler calls `pump()` again, which will see
			// the cancel/stop flag and come back here once the pool is empty.
			return;
		}

		finishGeneration( message, kind );
	}

	/**
	 * Send one chunk as its own request.
	 */
	function launchChunk() {
		var chunk = state.queue.splice( 0, state.batchSize );

		if ( ! chunk.length ) {
			return false;
		}

		// The snapshot is claimed by the first request of the run; parallel
		// workers must not each create one.
		var sendSnapshot = ! state.snapshotDone && ! state.snapshotClaimed;

		if ( sendSnapshot ) {
			state.snapshotClaimed = true;
		}

		state.inFlight++;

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
				is_first_batch: sendSnapshot,
				all_target_ids: ( sendSnapshot && ! state.allOut ) ? ( state.snapshotIds.length ? state.snapshotIds : chunk ) : [],
				time_budget: state.timeBudget || 15
			} ),
			contentType: 'application/json; charset=utf-8',
			dataType: 'json'
		} )
			.done( function ( response ) {
				// The server creates the snapshot inside the `is_first_batch` request,
				// before it writes anything. Only a success response proves it exists;
				// clearing the claim here is what lets another worker retry it.
				if ( sendSnapshot ) {
					if ( response && response.success ) {
						state.snapshotDone = true;
					} else {
						state.snapshotClaimed = false;
					}
				}

				if ( ! response || ! response.success || ! Array.isArray( response.results ) ) {
					var reason = ( response && response.error ) || beplusAltText.i18n.requestFailed;

					// A configuration error returns no results at all: stop the run
					// instead of burning one failed request per chunk.
					if ( response && 'config' === response.error_kind ) {
						state.stopReason = reason;
						state.unprocessed = chunk.length;
						return;
					}

					markRowsFailed( chunk, reason );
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

				// A rate limit is a run-level condition: hold the pool instead
				// of counting it as a broken image.
				var cooldown = parseInt( response.cooldown, 10 ) || 0;

				if ( cooldown > 0 ) {
					state.cooldownUntil = Math.max( state.cooldownUntil, Date.now() + ( cooldown * 1000 ) );
				}

				// The server stops a doomed run itself once failures pile up.
				if ( response.stopped && ! state.stopReason ) {
					state.stopReason = response.error || beplusAltText.i18n.configError;
				}

				// Judge the streak after the whole chunk: five failures followed by
				// successes inside the same chunk must not abort the run.
				if ( ! state.stopReason && state.consecutiveErrors >= MAX_CONSECUTIVE_ERRORS ) {
					state.stopReason = ( beplusAltText.i18n.tooManyErrors || 'Generation stopped after %s failed images in a row.' )
						.replace( '%s', String( MAX_CONSECUTIVE_ERRORS ) );
				}

				updateProgress();
			} )
			.fail( function () {
				// No success means no snapshot: release the claim so the next chunk
				// asks the server for one instead of writing without a backup.
				if ( sendSnapshot ) {
					state.snapshotClaimed = false;
				}

				markRowsFailed( chunk, beplusAltText.i18n.requestFailed );
				state.done += chunk.length;
				updateProgress();
			} )
			.always( function () {
				state.inFlight--;
				pump();
			} );

		return true;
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

			if ( 'success' === item.status ) {
				state.successCount++;
				state.consecutiveErrors = 0;
				state.statuses[ id ] = 'saved';
			} else if ( 'quota' === item.error_kind ) {
				// The bundled free allowance is spent for the day. Every further
				// request would fail identically, so stop the run instead of
				// painting the rest of the table red. `done` is advanced by the
				// caller, which counts the whole chunk.
				state.statuses[ id ] = 'error';

				if ( ! state.stopReason ) {
					state.stopReason = item.error || beplusAltText.i18n.quotaExhausted;
				}
			} else if ( 'no_vision' === item.error_kind ) {
				// The chosen model cannot read images. Every remaining image would
				// produce another guess, so stop before the table fills with them.
				state.statuses[ id ] = 'error';

				if ( ! state.stopReason ) {
					state.stopReason = item.error || beplusAltText.i18n.modelNoVision;
				}
			} else if ( 'remaining' !== item.status ) {
				state.errorCount++;
				state.consecutiveErrors++;
				state.statuses[ id ] = 'error';

				// A configuration error means every remaining image would fail
				// the same way; remember it so the run can stop.
				if ( 'config' === item.error_kind && ! state.stopReason ) {
					state.stopReason = item.error || beplusAltText.i18n.configError;
				}


			}

			if ( ! $row.length ) {
				return;
			}

			var $status = $row.find( '.beplus-col-status' );
			var $textarea = $row.find( '.beplus-gen-alt' );
			var $saveBtn = $row.find( '.beplus-row-save-btn' );

			if ( 'success' === item.status && item.new_alt ) {
				$textarea.val( item.new_alt ).prop( 'disabled', false ).data( 'saved', item.new_alt );
				$saveBtn.hide().prop( 'disabled', false );

				if ( item.flags && item.flags.length ) {
					$status.html( '<span class="beplus-badge beplus-badge-warning" title="' + escAttr( item.flags.join( ', ' ) ) + '">' + esc( beplusAltText.i18n.saved ) + ' *</span>' );
				} else {
					$status.html( '<span class="beplus-badge beplus-badge-success">' + esc( beplusAltText.i18n.saved ) + '</span>' );
				}

				$row.find( '.beplus-row-gen-btn' )
					.removeClass( 'button-primary' )
					.addClass( 'is-regenerate' )
					.find( '.beplus-btn-label' )
					.text( beplusAltText.i18n.regenerate );
			} else {
				var errText = item.error ? String( item.error ) : '';
				$status.html(
					'<span class="beplus-badge beplus-badge-danger" title="' + escAttr( errText ) + '">' + esc( beplusAltText.i18n.error ) + '</span>' +
					( errText ? '<span class="beplus-row-error">' + esc( errText.slice( 0, 160 ) ) + '</span>' : '' )
				);
				showError( beplusAltText.i18n.altFailed, item.title ? item.title + ' — ' + errText : errText );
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
		if ( error ) {
			showError( beplusAltText.i18n.requestFailed, error );
		}

		ids.forEach( function ( id ) {
			state.statuses[ parseInt( id, 10 ) ] = 'error';
			state.errorCount++;
			state.consecutiveErrors++;

			if ( ! state.stopReason && state.consecutiveErrors >= MAX_CONSECUTIVE_ERRORS ) {
				state.stopReason = ( beplusAltText.i18n.tooManyErrors || 'Generation stopped after %s failed images in a row.' )
					.replace( '%s', String( MAX_CONSECUTIVE_ERRORS ) );
			}
			$( '#item-row-' + id )
				.find( '.beplus-col-status' )
				.html( '<span class="beplus-badge beplus-badge-danger" title="' + escAttr( error ) + '">' + esc( beplusAltText.i18n.error ) + '</span>' );
		} );
	}

	/**
	 * Update the run monitor: percentage, bar, counters, speed and ETA.
	 */
	/**
	 * Reset the run monitor back to its idle state.
	 *
	 * The Reload button re-fetches the table, so the previous run's counters
	 * ("All images generated.", 100%, Succeeded/Errors) would otherwise stay on
	 * screen and describe a run that is no longer the current view.
	 *
	 * @return {boolean} True when the monitor was reset.
	 */
	function resetRunMonitor() {
		// A reload mid-run would leave the pool writing into rows that are no
		// longer on screen; refuse instead of silently desyncing the run.
		if ( state.running ) {
			showError( beplusAltText.i18n.waitForScan || beplusAltText.i18n.requestFailed );
			return false;
		}

		state.done = 0;
		state.total = 0;
		state.startTime = 0;
		state.successCount = 0;
		state.errorCount = 0;
		state.consecutiveErrors = 0;
		state.stopReason = '';
		state.statuses = {};
		state.snapshotDone = false;
		state.snapshotClaimed = false;
		state.snapshotIds = [];
		state.cursor = null;
		state.cursorDone = false;

		$( '#progress-container' ).hide();
		$( '#progress-current-info' ).empty();
		$( '#btn-cancel-generating' ).hide().prop( 'disabled', false );

		$( '#progress-percent' ).text( '0%' );
		$( '#progress-counts' ).text( '0 / 0' );
		$( '#progress-fill' ).css( 'width', '0%' );
		$( '#progress-bar' )
			.attr( 'aria-valuenow', 0 )
			.removeClass( 'is-all-failed is-partial-failed' );

		$( '#progress-done-count' ).text( '0' );
		$( '#progress-success-count' ).text( '0' );
		$( '#progress-error-count' ).text( '0' );
		$( '#progress-remaining-count' ).text( '0' );
		$( '#progress-speed' ).text( '—' );
		$( '#progress-eta' ).text( '—' );

		$( '#progress-success-count, #progress-error-count' )
			.closest( '.beplus-progress-stat' )
			.removeClass( 'is-active' );

		return true;
	}

	function updateProgress() {
		var pct = state.total > 0 ? Math.min( 100, Math.round( ( state.done / state.total ) * 100 ) ) : 0;
		var remaining = Math.max( 0, state.total - state.done );
		var errors = 0;

		Object.keys( state.statuses ).forEach( function ( key ) {
			if ( 'error' === state.statuses[ key ] ) {
				errors++;
			}
		} );

		$( '#progress-percent' ).text( pct + '%' );
		$( '#progress-counts' ).text( state.done.toLocaleString() + ' / ' + state.total.toLocaleString() );
		$( '#progress-fill' ).css( 'width', pct + '%' );
		$( '#progress-bar' ).attr( 'aria-valuenow', pct );
		$( '#progress-done-count' ).text( state.done.toLocaleString() );
		$( '#progress-success-count' ).text( state.successCount.toLocaleString() );
		$( '#progress-remaining-count' ).text( remaining.toLocaleString() );
		$( '#progress-error-count' ).text( errors.toLocaleString() );
		$( '#progress-error-count' ).closest( '.beplus-progress-stat' ).toggleClass( 'is-active', errors > 0 );
		$( '#progress-success-count' ).closest( '.beplus-progress-stat' ).toggleClass( 'is-active', state.successCount > 0 );

		// The bar must not look "done and healthy" when nothing succeeded.
		var $bar = $( '#progress-bar' );
		var allFailed = errors > 0 && state.successCount === 0 && state.done > 0;
		var someFailed = errors > 0 && ! allFailed;

		$bar.toggleClass( 'is-all-failed', allFailed ).toggleClass( 'is-partial-failed', someFailed );

		if ( state.done > 0 && remaining > 0 ) {
			var elapsed = ( Date.now() - state.startTime ) / 1000;
			var speed = state.done / elapsed;
			var seconds = Math.round( remaining / ( speed || 1 ) );

			$( '#progress-speed' ).text( speed.toFixed( 1 ) + '/s' );
			$( '#progress-eta' ).text( formatDuration( seconds ) );
		} else if ( remaining === 0 ) {
			$( '#progress-eta' ).text( formatDuration( 0 ) );
		}
	}

	/**
	 * Human-readable duration.
	 *
	 * @param {number} seconds Seconds.
	 * @return {string} e.g. "1m 05s".
	 */
	function formatDuration( seconds ) {
		seconds = Math.max( 0, Math.round( seconds ) );

		if ( seconds < 60 ) {
			return seconds + 's';
		}

		var mins = Math.floor( seconds / 60 );
		var secs = seconds % 60;

		if ( mins < 60 ) {
			return mins + 'm ' + ( secs < 10 ? '0' : '' ) + secs + 's';
		}

		var hours = Math.floor( mins / 60 );
		return hours + 'h ' + ( mins % 60 ) + 'm';
	}

	/**
	 * Floating error notifications, top-right.
	 *
	 * Errors persist until the user dismisses them — an alert() that steals
	 * focus and blocks the run is worse than a panel that stays visible.
	 *
	 * @param {string} message   Message to show.
	 * @param {string} detail    Optional technical detail (shown smaller).
	 */
	function showError( message, detail ) {
		var $stack = $( '#beplus-toast-stack' );

		if ( ! $stack.length ) {
			$stack = $( '<div id="beplus-toast-stack" class="beplus-toast-stack" role="log" aria-live="assertive" aria-atomic="false"></div>' );
			$( 'body' ).append( $stack );
		}

		// Collapse repeats of the same message into a counter.
		var key = String( message );
		var $existing = $stack.find( '.beplus-toast' ).filter( function () {
			return $( this ).data( 'key' ) === key;
		} ).first();

		if ( $existing.length ) {
			var count = ( parseInt( $existing.data( 'count' ), 10 ) || 1 ) + 1;
			$existing.data( 'count', count );
			$existing.find( '.beplus-toast__count' ).text( '×' + count ).show();
			return;
		}

		var $toast = $( '<div class="beplus-toast beplus-toast--error" role="alert"></div>' );
		$toast.data( { key: key, count: 1 } );

		var $head = $( '<div class="beplus-toast__head"></div>' );
		$head.append( $( '<span class="beplus-toast__icon" aria-hidden="true">!</span>' ) );
		$head.append( $( '<span class="beplus-toast__title"></span>' ).text( message ) );
		$head.append( $( '<span class="beplus-toast__count" style="display:none"></span>' ) );

		var $close = $( '<button type="button" class="beplus-toast__close" aria-label="' + escAttr( beplusAltText.i18n.dismiss || 'Dismiss' ) + '">&times;</button>' );
		$close.on( 'click', function () {
			$toast.addClass( 'is-leaving' );
			window.setTimeout( function () {
				$toast.remove();
			}, 160 );
		} );
		$head.append( $close );

		$toast.append( $head );

		if ( detail ) {
			$toast.append( $( '<div class="beplus-toast__detail"></div>' ).text( String( detail ).slice( 0, 400 ) ) );
		}

		$stack.append( $toast );
	}

	/**
	 * Reset UI after a run finishes.
	 *
	 * @param {string} message Final message.
	 */
	function finishGeneration( message, kind ) {
		state.running = false;
		state.cancelled = false;
		state.queue = [];
		state.allOut = false;

		$( '.beplus-col-gen.is-loading' ).removeClass( 'is-loading' );
		$( '.beplus-row-gen-btn, .beplus-row-save-btn' ).prop( 'disabled', false );

		$( '#btn-cancel-generating' ).hide();
		$( '#btn-cancel-generating' ).prop( 'disabled', false );
		$( '#btn-generate-all' ).prop( 'disabled', false );
		updateSelectionCount();

		if ( state.singleRow ) {
			state.singleRow = false;
			state.singleRowId = 0;
			updateProgress();
			return;
		}

		// Summarise what actually happened instead of echoing the caller's label.
		var failed = state.errorCount;
		var ok = state.successCount;
		var skipped = Math.max( 0, state.total - state.done );
		var label;
		var tone;

		if ( 'error' === kind || state.stopReason ) {
			label = state.stopReason || message;
			tone = 'error';
		} else if ( failed > 0 && ok > 0 ) {
			label = ( beplusAltText.i18n.finishedMixed || 'Finished: %1$s succeeded, %2$s failed.' )
				.replace( '%1$s', ok.toLocaleString() )
				.replace( '%2$s', failed.toLocaleString() );
			tone = 'warning';
		} else if ( failed > 0 && 0 === ok ) {
			label = ( beplusAltText.i18n.finishedFailed || 'Nothing was generated: %s images failed.' )
				.replace( '%s', failed.toLocaleString() );
			tone = 'error';
		} else {
			label = ( beplusAltText.i18n.finishedOk || 'All images generated.' )
				.replace( '%s', ok.toLocaleString() );
			tone = 'success';
		}

		if ( skipped > 0 && 'error' !== tone ) {
			label += ' ' + ( beplusAltText.i18n.skipped || '%s images were not processed.' ).replace( '%s', skipped.toLocaleString() );
		}

		if ( state.stopReason && skipped > 0 ) {
			label += ' ' + ( beplusAltText.i18n.notProcessed || '%s images were not processed.' ).replace( '%s', skipped.toLocaleString() );
		}

		$( '#progress-current-info' )
			.html( '<strong class="beplus-progress-done is-' + tone + '">' + esc( label ) + '</strong>' );

		updateProgress();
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
							showError( beplusAltText.i18n.altFailed, res.error );
							$btn.prop( 'disabled', false ).find( '.beplus-btn-label' ).text( beplusAltText.i18n.generateAiAlt );
						}
					}
				} )
				.fail( function () {
					showError( beplusAltText.i18n.altFailed );
					$btn.prop( 'disabled', false ).find( '.beplus-btn-label' ).text( beplusAltText.i18n.generateAiAlt );
				} );
		} );
	}

	/**
	 * Clear attachment alt text matching the current filter. Off production only.
	 */
	function initClearAlt() {
		$( '#btn-clear-alt' ).on( 'click', function ( e ) {
			e.preventDefault();

			if ( state.running ) {
				showError( beplusAltText.i18n.waitForScan );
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
				url: beplusAltText.restUrl + 'media/clear-alt',
				method: 'POST',
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				data: JSON.stringify( filterPayload() ),
				contentType: 'application/json; charset=utf-8',
				dataType: 'json'
			} )
				.done( function ( response ) {
					if ( ! response || ! response.success ) {
						showError( beplusAltText.i18n.requestFailed );
						return;
					}

					showError( beplusAltText.i18n.clearedAlt + ' (' + ( response.cleared || 0 ) + ')' );
					state.statuses = {};
					loadPage( 1, { pushUrl: false } );
				} )
				.fail( function ( jqXHR ) {
					var err = ( jqXHR.responseJSON && jqXHR.responseJSON.message ) ? jqXHR.responseJSON.message : beplusAltText.i18n.requestFailed;
					showError( err );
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
			id = modalAttachmentId();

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
	 * Ask the open media frame which attachment it is showing.
	 *
	 * Three sources, most reliable first:
	 *
	 *  1. The frame's single model. The Edit Attachment modal
	 *     (`frame: 'edit-attachments'`) is built with `model:` and exposes that
	 *     attachment directly — it has no selection to read.
	 *  2. A selection. `wp.media.frame` is only assigned by `wp.media.editor`
	 *     (the "Add Media" button), so it is empty in the Media Library grid
	 *     modal, which uses `wp.media.frames.browse` instead.
	 *  3. The highlighted grid item, for a frame whose details pane is open.
	 *
	 * @return {number} Attachment ID, or 0.
	 */
	function modalAttachmentId() {
		if ( ! window.wp || ! wp.media ) {
			return 0;
		}

		// Every open frame, so a modal opened from anywhere is covered.
		var frames = [];

		if ( wp.media.frames ) {
			Object.keys( wp.media.frames ).forEach( function ( key ) {
				if ( wp.media.frames[ key ] ) {
					frames.push( wp.media.frames[ key ] );
				}
			} );
		}

		if ( wp.media.frame ) {
			frames.push( wp.media.frame );
		}

		for ( var i = 0; i < frames.length; i++ ) {
			var frame = frames[ i ];

			// 1. A single-model frame (Edit Attachment).
			var own = frame.model && frame.model.get ? frame.model.get( 'id' ) : 0;

			if ( own ) {
				return parseInt( own, 10 );
			}

			// 2. A frame's current selection.
			try {
				var state = typeof frame.state === 'function' ? frame.state() : null;
				var selection = state && typeof state.get === 'function' ? state.get( 'selection' ) : null;
				var first = selection && typeof selection.first === 'function' ? selection.first() : null;
				var selected = first && first.get ? first.get( 'id' ) : 0;

				if ( selected ) {
					return parseInt( selected, 10 );
				}
			} catch ( e ) {
				// A frame that has not finished opening can throw here.
			}
		}

		// 3. The highlighted grid item.
		var $selected = $( '.media-modal li.attachment.selected' ).first();
		var gridId = parseInt( $selected.attr( 'data-id' ), 10 );

		return gridId > 0 ? gridId : 0;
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
				time_budget: state.timeBudget || 15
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

	/**
	 * Floating "back to top" button.
	 *
	 * The table can be 500 rows tall, so getting back to the toolbar meant a very
	 * long scroll. The button tracks the table: it appears once the top of the
	 * table has scrolled past the viewport top and sits bottom-right.
	 */
	/**
	 * First-run walkthrough: dismiss it for this user.
	 *
	 * The overlay is rendered server-side only when the install is incomplete, so the
	 * only client job is remembering the dismissal. "Remind me later" hides it for the
	 * rest of this page view without writing anything.
	 */
	/**
	 * Setup card: three inline selects (provider, preset, max length) that
	 * save to the database via POST /site/save-setup without navigating away.
	 *
	 * - On change: debounce 400 ms then POST the single changed field.
	 * - Provider pill and warning update immediately on change (before the save
	 *   returns), so the UI feels responsive, then confirms from the response.
	 * - If a provider is not configured, the warning shows a "Go to Settings"
	 *   link that opens in a new tab.
	 */
	function initSetupCard() {
		var $card = $( '#beplus-setup-card' );

		if ( ! $card.length ) {
			return;
		}

		var $status   = $( '#beplus-setup-status' );
		var saveTimer = null;
		var SAVE_DELAY = 400;

		/** Map of preset id → description string, built from data-desc attributes. */
		var presetDescs = {};
		$( '#setup_prompt_preset option' ).each( function () {
			var id   = $( this ).val();
			var desc = $( this ).data( 'desc' );
			if ( id && desc ) {
				presetDescs[ id ] = desc;
			}
		} );

		/**
		 * Show a brief status message in the card footer.
		 *
		 * @param {string}  msg     Message text.
		 * @param {boolean} isError Whether to style as an error.
		 */
		function showStatus( msg, isError ) {
			$status
				.text( msg )
				.removeClass( 'is-error is-ok' )
				.addClass( isError ? 'is-error' : 'is-ok' );

			clearTimeout( showStatus._timer );
			showStatus._timer = setTimeout( function () {
				$status.text( '' ).removeClass( 'is-error is-ok' );
			}, 3000 );
		}

		/**
		 * Update the provider pill, free-tier notice and missing-key warning
		 * based on the currently selected option's data attributes.
		 */
		function syncProviderUI() {
			var $sel    = $( '#setup_active_provider' );
			var $opt    = $sel.find( 'option:selected' );
			var ready   = $opt.data( 'configured' ) === 1 || $opt.data( 'configured' ) === '1';
			var isFree  = $opt.data( 'is-free' ) === 1 || $opt.data( 'is-free' ) === '1';
			var name    = $opt.data( 'name' ) || $opt.text();

			var $pill        = $( '#setup-provider-pill' );
			var $freeNotice  = $( '#setup-provider-free-notice' );
			var $warning     = $( '#setup-provider-warning' );
			var providersUrl = $sel.data( 'providers-url' ) || '';

			// Pill: free tier is always "Ready" (it has a bundled key).
			$pill
				.text( ready ? 'Ready' : 'Missing key' )
				.removeClass( 'is-ready is-missing' )
				.addClass( ready ? 'is-ready' : 'is-missing' );

			// Free-tier notice — only shown when beplus_free is selected.
			$freeNotice.toggleClass( 'is-hidden', ! isFree );

			// Missing-key warning — only for non-free unconfigured providers.
			if ( ! ready && ! isFree ) {
				$warning
					.html(
						'<strong>' + esc( name ) + '</strong> needs an API key.' +
						( providersUrl
							? ' <a href="' + esc( providersUrl ) + '" target="_blank" rel="noopener">Go to Settings \u2192</a>'
							: '' )
					)
					.removeClass( 'is-hidden' );
			} else {
				$warning.addClass( 'is-hidden' );
			}
		}

		/**
		 * Update the preset description and any action warning (site_brand needs
		 * analysis, custom needs a prompt) for the currently selected preset.
		 */
		function syncPresetUI() {
			var $sel  = $( '#setup_prompt_preset' );
			var $opt  = $sel.find( 'option:selected' );
			var value = $opt.val();

			// Update description.
			var desc = presetDescs[ value ] || '';
			$( '#setup-preset-desc' ).text( desc );

			// Show/hide per-preset warnings.
			$( '#setup-preset-warning-site-brand' ).toggleClass( 'is-hidden', value !== 'site_brand' || $opt.data( 'needs-action' ) !== 'site_brand' );
			$( '#setup-preset-warning-custom' ).toggleClass( 'is-hidden', value !== 'custom' || $opt.data( 'needs-action' ) !== 'custom' );
		}

		/**
		 * Save a single field to the database.
		 *
		 * @param {string} field  Setting key (active_provider | prompt_preset | max_length).
		 * @param {*}      value  New value.
		 */
		function saveField( field, value ) {
			var payload = {};
			payload[ field ] = value;

			$card.addClass( 'is-saving' );

			$.ajax( {
				url: beplusAltText.restUrl + 'site/save-setup',
				method: 'POST',
				contentType: 'application/json',
				data: JSON.stringify( payload ),
				beforeSend: function ( xhr ) {
					xhr.setRequestHeader( 'X-WP-Nonce', beplusAltText.nonce );
				},
				dataType: 'json'
			} )
				.done( function ( resp ) {
					if ( resp && resp.success ) {
						showStatus( 'Saved.', false );

						// Confirm provider state from server response.
						if ( resp.provider && field === 'active_provider' ) {
							var $opt = $( '#setup_active_provider option[value="' + esc( resp.provider.id ) + '"]' );
							$opt.attr( 'data-configured', resp.provider.configured ? '1' : '0' );
							syncProviderUI();

							// Also update the global localized provider object so the
							// generation guard stays in sync without a page reload.
							if ( beplusAltText.provider ) {
								beplusAltText.provider.id         = resp.provider.id;
								beplusAltText.provider.name       = resp.provider.name;
								beplusAltText.provider.configured = resp.provider.configured;
							}
						}
					} else {
						showStatus( 'Save failed.', true );
					}
				} )
				.fail( function () {
					showStatus( 'Save failed.', true );
				} )
				.always( function () {
					$card.removeClass( 'is-saving' );
				} );
		}

		// Run sync on page load to reflect the server-rendered selection state.
		syncProviderUI();
		syncPresetUI();

		// On change: update UI immediately, then debounce the save.
		$( '.beplus-setup-select' ).on( 'change', function () {
			var field = $( this ).data( 'setup-field' );
			var value = $( this ).val();

			// Instant UI feedback before the round-trip.
			if ( field === 'active_provider' ) {
				syncProviderUI();
			}

			if ( field === 'prompt_preset' ) {
				syncPresetUI();
			}

			clearTimeout( saveTimer );
			saveTimer = setTimeout( function () {
				saveField( field, value );
			}, SAVE_DELAY );
		} );
	}

	function initScrollTop() {
		var $btn = $( '#beplus-scroll-top' );

		if ( ! $btn.length ) {
			return;
		}

		var $anchor = $btn.closest( '.beplus-alt-text-wrap' ).find( '.beplus-table-responsive' );
		var $toolbar = $btn.closest( '.beplus-alt-text-wrap' ).find( '.beplus-media-toolbar' );
		var ticking = false;

		// The button ships with `hidden` so a no-JS page never shows a dead
		// control; from here on the `is-visible` class owns visibility.
		$btn.removeAttr( 'hidden' );

		function sync() {
			var anchorTop = $anchor.length ? $anchor[ 0 ].getBoundingClientRect().top : 0;

			$btn.toggleClass( 'is-visible', anchorTop < 0 );
		}

		function onScroll() {
			if ( ticking ) {
				return;
			}

			ticking = true;

			window.requestAnimationFrame( function () {
				ticking = false;
				sync();
			} );
		}

		$btn.on( 'click', function ( e ) {
			e.preventDefault();

			var target = ( $toolbar[ 0 ] || $anchor[ 0 ] );

			if ( target && target.scrollIntoView ) {
				target.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			} else {
				window.scrollTo( 0, 0 );
			}
		} );

		$( window ).on( 'scroll resize', onScroll );
		sync();
	}

} )( jQuery );
