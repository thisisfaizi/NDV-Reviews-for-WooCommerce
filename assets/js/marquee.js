/**
 * NDV Reviews — marquee pause/play button + speed normalization.
 * The scroll animation itself is pure CSS (hover and keyboard-focus pausing too);
 * this adds the visible pause/play button and normalizes px/s across instances
 * (see normalizeSpeed below). Vanilla JS, no jQuery.
 *
 * Marquees are set up on page load and again whenever Elementor renders one
 * (the editor inserts widgets after load and re-renders them on every change).
 * Sizes are re-measured on resize and when a marquee first becomes visible
 * (inside a tab, accordion or popup it measures 0 at load).
 */
( function () {
	'use strict';

	// ── Pause / play button (WCAG 2.2.2) ────────────────────────────
	// Hover/focus pausing is not enough: keyboard and touch users need a
	// persistent way to stop the motion. One button controls every track in
	// its wrapper (both rows of a rows=2 marquee). Delegated, so it also works
	// for marquees added later.
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.ndv-reviews-marquee-toggle' ) : null;
		if ( ! btn ) {
			return;
		}
		var wrap = btn.closest( '.ndv-reviews-marquee-wrap' );
		if ( ! wrap ) {
			return;
		}
		var paused = wrap.classList.toggle( 'is-paused' );
		var label = btn.getAttribute( paused ? 'data-label-play' : 'data-label-pause' ) || '';
		var text = btn.querySelector( '.ndv-reviews-marquee-toggle-text' );
		if ( text ) {
			text.textContent = label;
		}
	} );

	// ── Speed (px/s) normalization ──────────────────────────────────────
	// The `speed` setting is authored in seconds against a REFERENCE_SIZE-px
	// group. Without this step a review set with many cards (a much wider/taller
	// group) scrolls far faster than a sparse one at the same duration. Scaling
	// the duration by the group's real rendered size keeps perceived speed
	// constant across instances and review counts.
	var REFERENCE_SIZE = 1200;

	function normalizeSpeed( marquee ) {
		var group = marquee.querySelector( '.ndv-reviews-marquee-group' );
		if ( ! group ) {
			return;
		}
		var vertical = marquee.classList.contains( 'ndv-reviews-marquee-vertical' );
		var size     = vertical ? group.offsetHeight : group.offsetWidth;
		if ( ! size ) {
			return; // Hidden right now; the observer below retries when it shows.
		}
		if ( ! marquee.dataset.ndvReviewsBaseDuration ) {
			// Only capture the PHP-authored duration once — recomputing from an
			// already-normalized value would compound the scale.
			var authored = parseFloat( getComputedStyle( marquee ).getPropertyValue( '--ndv-reviews-duration' ) ) || 40;
			marquee.dataset.ndvReviewsBaseDuration = String( authored );
		}
		var base       = parseFloat( marquee.dataset.ndvReviewsBaseDuration );
		var normalized = base * ( size / REFERENCE_SIZE );
		marquee.style.setProperty( '--ndv-reviews-duration', Math.max( 5, normalized ).toFixed( 2 ) + 's' );
	}

	// One observer for every marquee: fires on first layout, when a hidden
	// marquee becomes visible, and on any size change (window resize included).
	var observer = window.ResizeObserver ? new window.ResizeObserver( function ( entries ) {
		entries.forEach( function ( entry ) {
			var marquee = entry.target.closest( '.ndv-reviews-marquee' );
			if ( marquee ) {
				normalizeSpeed( marquee );
			}
		} );
	} ) : null;

	function init( root ) {
		var scope    = root && root.querySelectorAll ? root : document;
		var marquees = scope.querySelectorAll( '.ndv-reviews-marquee' );
		Array.prototype.forEach.call( marquees, function ( marquee ) {
			if ( marquee.dataset.ndvReviewsInit ) {
				return;
			}
			marquee.dataset.ndvReviewsInit = '1';
			normalizeSpeed( marquee );
			var group = marquee.querySelector( '.ndv-reviews-marquee-group' );
			if ( observer && group ) {
				observer.observe( group );
			}
		} );
	}

	if ( ! observer ) {
		// Very old browsers: re-measure on resize instead.
		var resizeTimer;
		window.addEventListener( 'resize', function () {
			clearTimeout( resizeTimer );
			resizeTimer = setTimeout( function () {
				Array.prototype.forEach.call( document.querySelectorAll( '.ndv-reviews-marquee' ), normalizeSpeed );
			}, 200 );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () { init( document ); } );
	} else {
		init( document );
	}

	// Elementor: the editor preview and AJAX-loaded content render widgets
	// after page load, and re-render a widget on every setting change.
	var hooked = false;
	function hookElementor() {
		if ( hooked || ! window.elementorFrontend || ! window.elementorFrontend.hooks ) {
			return;
		}
		hooked = true;
		window.elementorFrontend.hooks.addAction( 'frontend/element_ready/ndv-reviews-marquee.default', function ( $scope ) {
			init( $scope && $scope[ 0 ] ? $scope[ 0 ] : document );
		} );
		// The classic "NDV Reviews: Marquee" widget placed through Elementor.
		window.elementorFrontend.hooks.addAction( 'frontend/element_ready/wp-widget-ndv_reviews_marquee.default', function ( $scope ) {
			init( $scope && $scope[ 0 ] ? $scope[ 0 ] : document );
		} );
	}
	if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
		hookElementor();
	} else {
		// Elementor 3.x+ dispatches a native event; older builds only trigger it through jQuery.
		window.addEventListener( 'elementor/frontend/init', hookElementor );
		if ( window.jQuery ) {
			window.jQuery( window ).on( 'elementor/frontend/init', hookElementor );
		}
	}
}() );
