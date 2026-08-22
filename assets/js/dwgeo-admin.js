/**
 * DriveWeb GEO — admin behaviour.
 *
 * Handles the audit page and the editor metabox: fires AJAX requests,
 * renders the score gauge, the per-check list, and the schema preview.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.DWGEO || {};

	/**
	 * Escape a string for safe HTML insertion.
	 *
	 * @param {string} str Raw string.
	 * @return {string} Escaped string.
	 */
	function esc( str ) {
		return String( str == null ? '' : str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	/**
	 * Map a status to a CSS modifier.
	 *
	 * @param {string} status pass|warn|fail.
	 * @return {string} Modifier.
	 */
	function statusClass( status ) {
		if ( status === 'pass' ) {
			return 'is-pass';
		}
		if ( status === 'warn' ) {
			return 'is-warn';
		}
		return 'is-fail';
	}

	/**
	 * Render the audit result HTML.
	 *
	 * @param {Object} data Audit payload.
	 * @return {string} HTML.
	 */
	function renderAudit( data ) {
		var html = '';
		var scoreClass = data.score >= 75 ? 'is-good' : ( data.score >= 50 ? 'is-mid' : 'is-low' );

		html += '<div class="dwgeo-score ' + scoreClass + '">';
		html += '<div class="dwgeo-score__num">' + esc( data.score ) + '<span>/100</span></div>';
		html += '<div class="dwgeo-score__grade">' + esc( data.grade ) + '</div>';
		html += '</div>';

		if ( data.served === false ) {
			html += '<p class="dwgeo-note">' +
				esc( 'Live page could not be fetched — some checks used the rendered draft instead of the served HTML.' ) +
				'</p>';
		}

		html += '<ul class="dwgeo-checks">';
		$.each( data.checks, function ( key, check ) {
			html += '<li class="dwgeo-check ' + statusClass( check.status ) + '">';
			html += '<span class="dwgeo-check__dot"></span>';
			html += '<span class="dwgeo-check__label">' + esc( check.label ) + '</span>';
			if ( check.advice ) {
				html += '<span class="dwgeo-check__advice">' + esc( check.advice ) + '</span>';
			}
			html += '</li>';
		} );
		html += '</ul>';

		if ( data.recommendations && data.recommendations.length ) {
			html += '<h3 class="dwgeo-h3">' + esc( 'Priority fixes' ) + '</h3>';
			html += '<ol class="dwgeo-recs">';
			$.each( data.recommendations, function ( i, rec ) {
				html += '<li class="' + statusClass( rec.status ) + '"><strong>' + esc( rec.label ) + ':</strong> ' + esc( rec.advice ) + '</li>';
			} );
			html += '</ol>';
		}

		return html;
	}

	/**
	 * Fire the audit AJAX request.
	 *
	 * @param {number} postId Post ID.
	 * @param {jQuery} $target Container to render into.
	 * @param {jQuery} $button Button to disable while running.
	 */
	function runAudit( postId, $target, $button ) {
		if ( ! postId ) {
			$target.html( '<p class="dwgeo-note">' + esc( 'Select a post first.' ) + '</p>' );
			return;
		}
		var original = $button.text();
		$button.prop( 'disabled', true ).text( cfg.i18n.running );
		$target.html( '<p class="dwgeo-note">' + esc( cfg.i18n.running ) + '</p>' );

		$.post( cfg.ajaxUrl, {
			action: 'dwgeo_audit',
			nonce: cfg.nonce,
			post_id: postId
		} ).done( function ( resp ) {
			if ( resp && resp.success ) {
				$target.html( renderAudit( resp.data ) );
			} else {
				$target.html( '<p class="dwgeo-error">' + esc( ( resp && resp.data && resp.data.message ) || cfg.i18n.error ) + '</p>' );
			}
		} ).fail( function () {
			$target.html( '<p class="dwgeo-error">' + esc( cfg.i18n.error ) + '</p>' );
		} ).always( function () {
			$button.prop( 'disabled', false ).text( original );
		} );
	}

	/**
	 * Fire the schema-generation AJAX request and render preview + toggle.
	 *
	 * @param {number} postId Post ID.
	 * @param {jQuery} $target Container.
	 * @param {jQuery} $button Button.
	 */
	function generateSchema( postId, $target, $button ) {
		if ( ! postId ) {
			$target.html( '<p class="dwgeo-note">' + esc( 'Select a post first.' ) + '</p>' );
			return;
		}
		var original = $button.text();
		$button.prop( 'disabled', true );
		$target.html( '<p class="dwgeo-note">' + esc( cfg.i18n.running ) + '</p>' );

		$.post( cfg.ajaxUrl, {
			action: 'dwgeo_generate_schema',
			nonce: cfg.nonce,
			post_id: postId
		} ).done( function ( resp ) {
			if ( resp && resp.success ) {
				var d = resp.data;
				var html = '';
				html += '<p class="dwgeo-note">' + esc( d.has_faq ? 'Article + FAQPage generated.' : 'Article generated (no question headings found for a FAQPage).' ) + '</p>';
				html += '<textarea class="dwgeo-json" readonly rows="12">' + esc( d.json ) + '</textarea>';
				html += '<p><button type="button" class="button dwgeo-copy">' + esc( cfg.i18n.copyLabel ) + '</button> ';
				html += '<label class="dwgeo-toggle"><input type="checkbox" class="dwgeo-enable" ' + ( d.enabled ? 'checked' : '' ) + ' /> ' + esc( 'Inject this schema in <head>' ) + '</label></p>';
				html += '<p class="dwgeo-save-status" aria-live="polite"></p>';
				$target.html( html );
			} else {
				$target.html( '<p class="dwgeo-error">' + esc( ( resp && resp.data && resp.data.message ) || cfg.i18n.error ) + '</p>' );
			}
		} ).fail( function () {
			$target.html( '<p class="dwgeo-error">' + esc( cfg.i18n.error ) + '</p>' );
		} ).always( function () {
			$button.prop( 'disabled', false ).text( original );
		} );
	}

	/**
	 * Persist the schema-enabled toggle.
	 *
	 * @param {number} postId Post ID.
	 * @param {boolean} enabled Flag.
	 * @param {jQuery} $status Status paragraph.
	 */
	function saveSchemaFlag( postId, enabled, $status ) {
		$status.text( cfg.i18n.saving );
		$.post( cfg.ajaxUrl, {
			action: 'dwgeo_save_schema',
			nonce: cfg.nonce,
			post_id: postId,
			enabled: enabled ? '1' : '0'
		} ).done( function ( resp ) {
			if ( resp && resp.success ) {
				$status.text( resp.data.enabled ? cfg.i18n.saved : 'Schema injection disabled.' );
			} else {
				$status.text( cfg.i18n.error );
			}
		} ).fail( function () {
			$status.text( cfg.i18n.error );
		} );
	}

	$( function () {

		// ----- Stand-alone audit page -----
		$( '#dwgeo-run' ).on( 'click', function () {
			var postId = parseInt( $( '#dwgeo-post-select' ).val(), 10 );
			runAudit( postId, $( '#dwgeo-results' ), $( this ) );
		} );

		// ----- Metabox -----
		var $mb = $( '.dwgeo-metabox' );
		if ( $mb.length ) {
			var mbPostId = parseInt( $mb.data( 'post' ), 10 );
			var $mbResults = $mb.find( '.dwgeo-mb-results' );

			$mb.on( 'click', '.dwgeo-mb-audit', function () {
				runAudit( mbPostId, $mbResults, $( this ) );
			} );
			$mb.on( 'click', '.dwgeo-mb-schema', function () {
				generateSchema( mbPostId, $mbResults, $( this ) );
			} );
			$mb.on( 'change', '.dwgeo-enable', function () {
				saveSchemaFlag( mbPostId, $( this ).is( ':checked' ), $mb.find( '.dwgeo-save-status' ) );
			} );
		}

		// ----- Copy button (delegated, works on both surfaces) -----
		$( document ).on( 'click', '.dwgeo-copy', function () {
			var $ta = $( this ).closest( '.dwgeo-mb-results, .dwgeo-results' ).find( '.dwgeo-json' );
			if ( ! $ta.length ) {
				return;
			}
			$ta[ 0 ].select();
			try {
				document.execCommand( 'copy' );
				$( this ).text( cfg.i18n.copyOk );
			} catch ( e ) {
				// Clipboard blocked — leave text selected for manual copy.
			}
		} );
	} );

} )( jQuery );
